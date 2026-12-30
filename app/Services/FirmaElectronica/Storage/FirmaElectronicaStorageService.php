<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Storage;

use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\LlavePrivadaInvalidaException;
use App\Services\FirmaElectronica\Data\DiagnosticoConexionData;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FirmaElectronicaStorageService
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
    ) {}

    /**
     * Almacena el certificado público (.cer) de un usuario en MinIO/S3 con visibilidad privada.
     *
     * @return array{disk: string, path: string, sha256: string, size: int}
     */
    public function guardarCertificadoUsuario(int $usuarioId, string $uuid, string $contenidoPemODer): array
    {
        $this->assertNoPrivateKeyMaterial($contenidoPemODer);
        $this->assertWithinMaxSize($contenidoPemODer, $this->config->maxCertSizeKb(), 'certificado público');

        $disk = $this->config->storageDisk();
        $baseDir = $this->config->storageBaseDir();
        $path = sprintf('%s/usuarios/%d/certificados/%s.cer', $baseDir, $usuarioId, $uuid);

        $stored = $this->disk($disk)->put($path, $contenidoPemODer, ['visibility' => 'private']);
        if (! $stored) {
            throw new CertificadoInvalidoException(
                'No fue posible almacenar el certificado público en el almacenamiento privado.',
                'storage_error',
            );
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'sha256' => hash('sha256', $contenidoPemODer),
            'size' => strlen($contenidoPemODer),
        ];
    }

    /**
     * Lee el certificado público de un usuario desde MinIO/S3 y verifica su integridad SHA-256.
     */
    public function leerCertificadoUsuario(string $disk, string $path, ?string $expectedSha256 = null): string
    {
        $filesystem = $this->disk($disk);
        if (! $filesystem->exists($path)) {
            throw new CertificadoInvalidoException(
                'El certificado público solicitado no existe en el almacenamiento.',
                'certificado_no_encontrado',
            );
        }

        $content = $filesystem->get($path);
        if (! is_string($content) || $content === '') {
            throw new CertificadoInvalidoException(
                'El certificado público almacenado está vacío o ilegible.',
                'certificado_ilegible',
            );
        }

        $this->assertNoPrivateKeyMaterial($content);

        if ($expectedSha256 !== null && $expectedSha256 !== '') {
            $actualSha256 = hash('sha256', $content);
            if (! hash_equals(strtolower($expectedSha256), strtolower($actualSha256))) {
                throw new CertificadoInvalidoException(
                    'La integridad SHA-256 del certificado almacenado no coincide con el registro.',
                    'certificado_integridad_comprometida',
                );
            }
        }

        return $content;
    }

    /**
     * Elimina el certificado público de un usuario del almacenamiento privado.
     */
    public function eliminarCertificadoUsuario(string $disk, string $path): void
    {
        $filesystem = $this->disk($disk);
        if ($filesystem->exists($path)) {
            $filesystem->delete($path);
        }
    }

    /**
     * Almacena un bundle PEM de Autoridad Certificadora (CA raíz/intermedios) en MinIO/S3.
     *
     * @return array{disk: string, path: string, sha256: string, size: int}
     */
    public function guardarCaBundle(string $uuid, string $contenidoPem): array
    {
        $this->assertNoPrivateKeyMaterial($contenidoPem);
        $this->assertWithinMaxSize($contenidoPem, $this->config->maxCaBundleSizeKb(), 'bundle CA');

        if (! str_contains($contenidoPem, '-----BEGIN CERTIFICATE-----')) {
            throw new CertificadoInvalidoException(
                'El bundle CA debe contener al menos un certificado X.509 en formato PEM.',
                'ca_bundle_invalido',
            );
        }

        $disk = $this->config->storageDisk();
        $baseDir = $this->config->storageBaseDir();
        $path = sprintf('%s/ca-bundles/%s.pem', $baseDir, $uuid);

        $stored = $this->disk($disk)->put($path, $contenidoPem, ['visibility' => 'private']);
        if (! $stored) {
            throw new CertificadoInvalidoException(
                'No fue posible almacenar el bundle CA en el almacenamiento privado.',
                'storage_error',
            );
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'sha256' => hash('sha256', $contenidoPem),
            'size' => strlen($contenidoPem),
        ];
    }

    /**
     * Lee el bundle CA activo configurado en ConfiguracionSistema o config/firma_electronica.php.
     */
    public function leerCaBundleActivo(): ?string
    {
        $path = $this->config->caBundlePath();
        if ($path === null || $path === '') {
            return null;
        }

        $disk = $this->config->storageDisk();
        $filesystem = $this->disk($disk);

        if ($filesystem->exists($path)) {
            $content = $filesystem->get($path);
            if (is_string($content) && $content !== '') {
                $this->assertNoPrivateKeyMaterial($content);

                return $content;
            }
        }

        if (is_file($path) && is_readable($path)) {
            $localContent = file_get_contents($path);
            if (is_string($localContent) && $localContent !== '') {
                $this->assertNoPrivateKeyMaterial($localContent);

                return $localContent;
            }
        }

        return null;
    }

    /**
     * Elimina un bundle CA del almacenamiento privado.
     */
    public function eliminarCaBundle(string $path, ?string $disk = null): void
    {
        $targetDisk = $disk ?? $this->config->storageDisk();
        $filesystem = $this->disk($targetDisk);

        if ($filesystem->exists($path)) {
            $filesystem->delete($path);
        }
    }

    /**
     * Respalda una constancia de sellado de tiempo (.tst) en MinIO/S3.
     *
     * @return array{disk: string, path: string, sha256: string, size: int}
     */
    public function guardarConstanciaTiempo(
        string $firmaUuid,
        string $contenidoBinarioOTst,
        ?CarbonInterface $fecha = null,
    ): array {
        $this->assertNoPrivateKeyMaterial($contenidoBinarioOTst);

        $moment = $fecha !== null ? CarbonImmutable::instance($fecha) : CarbonImmutable::now();
        $disk = $this->config->storageDisk();
        $baseDir = $this->config->storageBaseDir();
        $path = sprintf(
            '%s/constancias/%s/%s/%s.tst',
            $baseDir,
            $moment->format('Y'),
            $moment->format('m'),
            $firmaUuid,
        );

        $stored = $this->disk($disk)->put($path, $contenidoBinarioOTst, ['visibility' => 'private']);
        if (! $stored) {
            throw new CertificadoInvalidoException(
                'No fue posible almacenar la constancia de sellado de tiempo en el almacenamiento privado.',
                'storage_error',
            );
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'sha256' => hash('sha256', $contenidoBinarioOTst),
            'size' => strlen($contenidoBinarioOTst),
        ];
    }

    /**
     * Prueba la conectividad de lectura/escritura/borrado sobre el disco MinIO/S3 configurado.
     */
    public function verificarConectividadMinio(): DiagnosticoConexionData
    {
        $disk = $this->config->storageDisk();
        $baseDir = $this->config->storageBaseDir();
        $probePath = sprintf('%s/.healthcheck-%s.tmp', $baseDir, bin2hex(random_bytes(8)));
        $endpointRaw = config("filesystems.disks.{$disk}.endpoint") ?: config("filesystems.disks.{$disk}.bucket") ?: $disk;
        $endpoint = is_string($endpointRaw) ? $endpointRaw : $disk;

        $start = microtime(true);

        try {
            $filesystem = $this->disk($disk);
            $written = $filesystem->put($probePath, 'ok', ['visibility' => 'private']);
            if (! $written) {
                return new DiagnosticoConexionData(
                    exitoso: false,
                    servicio: 'minio',
                    endpoint: $endpoint,
                    latenciaMs: round((microtime(true) - $start) * 1000, 2),
                    mensaje: "No fue posible escribir archivo de prueba en el disco '{$disk}'.",
                    detalles: ['disk' => $disk, 'base_dir' => $baseDir],
                );
            }

            $readBack = $filesystem->get($probePath);
            $filesystem->delete($probePath);

            if ($readBack !== 'ok') {
                return new DiagnosticoConexionData(
                    exitoso: false,
                    servicio: 'minio',
                    endpoint: $endpoint,
                    latenciaMs: round((microtime(true) - $start) * 1000, 2),
                    mensaje: "El disco '{$disk}' escribió el objeto de prueba pero la lectura retornó contenido distinto.",
                    detalles: ['disk' => $disk, 'base_dir' => $baseDir],
                );
            }

            return new DiagnosticoConexionData(
                exitoso: true,
                servicio: 'minio',
                endpoint: $endpoint,
                latenciaMs: round((microtime(true) - $start) * 1000, 2),
                mensaje: "Conexión exitosa con el almacenamiento privado '{$disk}'.",
                detalles: ['disk' => $disk, 'base_dir' => $baseDir],
            );
        } catch (Throwable $e) {
            return new DiagnosticoConexionData(
                exitoso: false,
                servicio: 'minio',
                endpoint: $endpoint,
                latenciaMs: round((microtime(true) - $start) * 1000, 2),
                mensaje: 'Error al conectar con MinIO/S3: '.$e->getMessage(),
                detalles: ['disk' => $disk, 'base_dir' => $baseDir],
            );
        }
    }

    /**
     * Rechaza de forma estricta cualquier intento de almacenar material de llave privada.
     */
    private function assertNoPrivateKeyMaterial(string $content): void
    {
        $forbiddenPatterns = [
            '/-----BEGIN\s+(?:RSA\s+|EC\s+|DSA\s+|ENCRYPTED\s+|OPENSSH\s+)?PRIVATE\s+KEY-----/i',
            '/-----BEGIN\s+PGP\s+PRIVATE\s+KEY\s+BLOCK-----/i',
            '/Proc-Type:\s*4,ENCRYPTED/i',
        ];

        foreach ($forbiddenPatterns as $pattern) {
            if (preg_match($pattern, $content) === 1) {
                throw new LlavePrivadaInvalidaException(
                    'Prohibido almacenar llaves privadas o material secreto en el almacenamiento persistente.',
                    'almacenamiento_llave_privada_prohibido',
                );
            }
        }
    }

    private function assertWithinMaxSize(string $content, int $maxKb, string $label): void
    {
        $bytes = strlen($content);
        if ($bytes === 0) {
            throw new CertificadoInvalidoException(
                "El {$label} no puede estar vacío.",
                'archivo_vacio',
            );
        }

        if ($bytes > ($maxKb * 1024)) {
            throw new CertificadoInvalidoException(
                "El {$label} excede el tamaño máximo permitido de {$maxKb} KB.",
                'archivo_excede_tamano',
            );
        }
    }

    private function disk(string $name): Filesystem
    {
        return Storage::disk($name);
    }
}
