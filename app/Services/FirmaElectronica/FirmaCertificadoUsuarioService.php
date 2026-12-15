<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\IdentidadFirmanteNoCoincideException;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Usuario;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\RevocacionResultadoData;
use App\Services\FirmaElectronica\Drivers\OpenSslEfirmaDriver;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

class FirmaCertificadoUsuarioService
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly FirmaElectronicaStorageService $storage,
        private readonly X509CertificateParser $parser,
        private readonly FirmaElectronicaManager $manager,
        private readonly OpenSslEfirmaDriver $openSslDriver,
    ) {}

    public function registrarCertificado(
        Usuario $usuario,
        string $contenidoCer,
        ?string $alias = null,
        bool $predeterminado = true,
    ): FirmaElectronicaCertificadoUsuario {
        $certInfo = $this->parser->parse($contenidoCer);

        if ($certInfo->estadoVigencia === EstadoVigenciaCertificado::VENCIDO) {
            throw new CertificadoInvalidoException(
                'El certificado X.509 ya se encuentra vencido y no puede registrarse.',
                'certificado_expirado',
                ['numero_serie' => $certInfo->numeroSerie],
            );
        }

        if ($certInfo->estadoVigencia === EstadoVigenciaCertificado::AUN_NO_VIGENTE) {
            throw new CertificadoInvalidoException(
                'El certificado X.509 aún no inicia su periodo de vigencia.',
                'certificado_aun_no_vigente',
                ['numero_serie' => $certInfo->numeroSerie],
            );
        }

        $this->validarIdentidadActor($usuario, $certInfo);
        $this->validarCadenaCaSiAplica($certInfo);

        $existingActive = FirmaElectronicaCertificadoUsuario::query()
            ->where('usuario_id', $usuario->id)
            ->where('certificado_serie', $certInfo->numeroSerie)
            ->first();

        if ($existingActive instanceof FirmaElectronicaCertificadoUsuario) {
            throw new CertificadoInvalidoException(
                'Este certificado ya se encuentra registrado en tu bóveda personal.',
                'certificado_duplicado',
                ['numero_serie' => $certInfo->numeroSerie],
            );
        }

        $uuid = Str::uuid()->toString();
        $stored = $this->storage->guardarCertificadoUsuario(
            usuarioId: (int) $usuario->id,
            uuid: $uuid,
            contenidoPemODer: $certInfo->certificadoPem,
        );

        try {
            return DB::transaction(function () use ($usuario, $certInfo, $alias, $predeterminado, $uuid, $stored): FirmaElectronicaCertificadoUsuario {
                if ($predeterminado) {
                    FirmaElectronicaCertificadoUsuario::query()
                        ->where('usuario_id', $usuario->id)
                        ->update(['es_predeterminado' => false]);
                }

                $trashed = FirmaElectronicaCertificadoUsuario::withTrashed()
                    ->where('usuario_id', $usuario->id)
                    ->where('certificado_serie', $certInfo->numeroSerie)
                    ->first();

                if ($trashed instanceof FirmaElectronicaCertificadoUsuario) {
                    $trashed->forceDelete();
                }

                return FirmaElectronicaCertificadoUsuario::query()->create([
                    'uuid' => $uuid,
                    'usuario_id' => (int) $usuario->id,
                    'alias' => $alias !== null && trim($alias) !== '' ? trim($alias) : null,
                    'storage_disk' => $stored['disk'],
                    'storage_path' => $stored['path'],
                    'archivo_sha256' => $stored['sha256'],
                    'archivo_tamano_bytes' => $stored['size'],
                    'certificado_serie' => $certInfo->numeroSerie,
                    'certificado_huella_sha256' => $certInfo->huellaSha256,
                    'certificado_emisor' => $certInfo->emisorDn,
                    'certificado_sujeto_nombre' => $certInfo->nombreComun,
                    'certificado_sujeto_rfc' => $certInfo->rfc,
                    'certificado_sujeto_curp' => $certInfo->curp,
                    'algoritmo_llave_publica' => $certInfo->algoritmoLlavePublica,
                    'vigente_desde' => $certInfo->vigenteDesde,
                    'vigente_hasta' => $certInfo->vigenteHasta,
                    'estado_revocacion' => EstadoRevocacionCertificado::NO_VERIFICADO,
                    'es_predeterminado' => $predeterminado,
                    'activo' => true,
                ]);
            });
        } catch (Throwable $e) {
            $this->storage->eliminarCertificadoUsuario($stored['disk'], $stored['path']);

            throw $e;
        }
    }

    /**
     * @return array{
     *     vigente: bool,
     *     estado_vigencia: EstadoVigenciaCertificado,
     *     dias_restantes: int,
     *     cadena_ca_valida: bool|null,
     *     revocacion: RevocacionResultadoData,
     *     certificado: FirmaElectronicaCertificadoUsuario
     * }
     */
    public function verificarVigenciaYRevocacion(FirmaElectronicaCertificadoUsuario $certificado): array
    {
        $contenidoPem = $this->leerContenidoCertificado($certificado);
        $certInfo = $this->parser->parse($contenidoPem);

        $caBundle = null;
        $cadenaCaValida = null;

        if ($this->config->verifyCaChain()) {
            $caBundle = $this->storage->leerCaBundleActivo();
            $cadenaCaValida = $caBundle !== null && $this->parser->verificarCadenaCa($certInfo->certificadoPem, $caBundle);
        }

        $revocacion = $this->manager->revocacionVerifier()->verificar($certInfo);

        $certificado->forceFill([
            'estado_revocacion' => $revocacion->estado,
            'ultima_verificacion_en' => CarbonImmutable::now(),
            'detalle_ultima_verificacion' => $revocacion->detalle ?? $revocacion->estado->label(),
        ])->save();

        return [
            'vigente' => $certInfo->estadoVigencia->esVigente()
                && ($cadenaCaValida ?? true)
                && $revocacion->estado !== EstadoRevocacionCertificado::REVOCADO,
            'estado_vigencia' => $certInfo->estadoVigencia,
            'dias_restantes' => $certInfo->diasRestantes,
            'cadena_ca_valida' => $cadenaCaValida,
            'revocacion' => $revocacion,
            'certificado' => $certificado,
        ];
    }

    public function probarCorrespondenciaLlave(
        FirmaElectronicaCertificadoUsuario $certificado,
        #[SensitiveParameter] string $llaveContenido,
        #[SensitiveParameter] string $passphrase,
    ): bool {
        try {
            $contenidoPem = $this->leerContenidoCertificado($certificado);

            return $this->openSslDriver->verificarCorrespondenciaLlave(
                certificadoContenido: $contenidoPem,
                llaveContenido: $llaveContenido,
                passphrase: $passphrase,
            );
        } finally {
            if (function_exists('sodium_memzero')) {
                if ($llaveContenido !== '') {
                    $bufKey = $llaveContenido;
                    sodium_memzero($bufKey);
                }
                if ($passphrase !== '') {
                    $bufPass = $passphrase;
                    sodium_memzero($bufPass);
                }
            }
            $llaveContenido = '';
            $passphrase = '';
        }
    }

    public function leerContenidoCertificado(FirmaElectronicaCertificadoUsuario $certificado): string
    {
        return $this->storage->leerCertificadoUsuario(
            disk: $certificado->storage_disk,
            path: $certificado->storage_path,
            expectedSha256: $certificado->archivo_sha256,
        );
    }

    public function marcarComoPredeterminado(FirmaElectronicaCertificadoUsuario $certificado): FirmaElectronicaCertificadoUsuario
    {
        return DB::transaction(static function () use ($certificado): FirmaElectronicaCertificadoUsuario {
            FirmaElectronicaCertificadoUsuario::query()
                ->where('usuario_id', $certificado->usuario_id)
                ->update(['es_predeterminado' => false]);

            $certificado->forceFill(['es_predeterminado' => true])->save();

            return $certificado;
        });
    }

    public function eliminarCertificado(FirmaElectronicaCertificadoUsuario $certificado): void
    {
        $this->storage->eliminarCertificadoUsuario(
            disk: $certificado->storage_disk,
            path: $certificado->storage_path,
        );

        $certificado->forceFill([
            'activo' => false,
            'es_predeterminado' => false,
        ])->save();

        $certificado->delete();
    }

    private function validarIdentidadActor(Usuario $usuario, CertificadoInfoData $certInfo): void
    {
        if ($this->config->requireRfcMatch()) {
            $actorRfc = $usuario->firmaActorRfc();
            $certRfc = $certInfo->rfc !== null ? strtoupper(trim($certInfo->rfc)) : null;

            if ($actorRfc === null || $certRfc === null || ! hash_equals($actorRfc, $certRfc)) {
                throw new IdentidadFirmanteNoCoincideException(
                    'El RFC del certificado no coincide con el RFC registrado para el usuario.',
                    'rfc_no_coincide',
                    ['certificado_rfc' => $certRfc],
                );
            }
        }

        if ($this->config->requireCurpMatch()) {
            $actorCurp = $usuario->firmaActorCurp();
            $certCurp = $certInfo->curp !== null ? strtoupper(trim($certInfo->curp)) : null;

            if ($actorCurp === null || $certCurp === null || ! hash_equals($actorCurp, $certCurp)) {
                throw new IdentidadFirmanteNoCoincideException(
                    'La CURP del certificado no coincide con la CURP registrada para el usuario.',
                    'curp_no_coincide',
                    ['certificado_curp' => $certCurp],
                );
            }
        }
    }

    private function validarCadenaCaSiAplica(CertificadoInfoData $certInfo): void
    {
        if (! $this->config->verifyCaChain()) {
            return;
        }

        $caBundle = $this->storage->leerCaBundleActivo();
        if ($caBundle === null || ! $this->parser->verificarCadenaCa($certInfo->certificadoPem, $caBundle)) {
            throw new CertificadoInvalidoException(
                'El certificado no pertenece a la cadena de confianza de la Autoridad Certificadora configurada.',
                'ca_cadena_invalida',
                ['numero_serie' => $certInfo->numeroSerie],
            );
        }
    }
}
