<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Drivers;

use App\Contracts\FirmaElectronica\FirmaDriver;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\FirmaInvalidaException;
use App\Exceptions\FirmaElectronica\LlavePrivadaInvalidaException;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Carbon\CarbonImmutable;
use SensitiveParameter;

class LocalMockFirmaDriver implements FirmaDriver
{
    public function __construct(
        private readonly X509CertificateParser $parser,
    ) {}

    public function nombre(): string
    {
        return 'local_mock';
    }

    public function parsearCertificado(string $contenidoCer): CertificadoInfoData
    {
        $this->assertNotProduction();

        return $this->parser->parse($contenidoCer);
    }

    public function verificarCorrespondenciaLlave(
        string $certificadoContenido,
        #[SensitiveParameter] string $llaveContenido,
        #[SensitiveParameter] string $passphrase,
    ): bool {
        $this->assertNotProduction();

        if ($llaveContenido === '' || $passphrase === 'invalid') {
            return false;
        }

        $this->parser->parse($certificadoContenido);

        return true;
    }

    public function firmar(
        string $cadenaOriginal,
        CredencialesFirmaData $credenciales,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): FirmaResultadoData {
        $this->assertNotProduction();

        $certContenido = $credenciales->certificadoContenido;
        if ($certContenido === null || trim($certContenido) === '') {
            throw new CertificadoInvalidoException(
                'Se requiere un certificado para firmar con el driver local_mock.',
                'certificado_requerido',
            );
        }

        $certInfo = $this->parser->parse($certContenido);
        if (! $certInfo->estadoVigencia->esVigente()) {
            throw new CertificadoInvalidoException(
                'El certificado de pruebas no está vigente.',
                'certificado_no_vigente',
            );
        }

        $hashDocumento = hash($algoritmo->hashAlgorithm(), $cadenaOriginal);

        if ($credenciales->modo === ModoFirmaElectronica::CLIENTE) {
            $firmaCliente = $credenciales->firmaClienteBase64 ?? '';
            if (! $this->verificarFirma($cadenaOriginal, $firmaCliente, $certInfo->certificadoPem, $algoritmo)) {
                throw new FirmaInvalidaException(
                    'La firma mock de cliente no es válida.',
                    'firma_invalida',
                );
            }

            return new FirmaResultadoData(
                firmaBase64: $firmaCliente,
                hashDocumento: $hashDocumento,
                cadenaOriginal: $cadenaOriginal,
                algoritmo: $algoritmo,
                modo: ModoFirmaElectronica::CLIENTE,
                driver: $this->nombre(),
                certificado: $certInfo,
                firmadoEn: CarbonImmutable::now(),
                metadatos: ['mock' => true],
            );
        }

        if ($credenciales->passphrase() === 'invalid') {
            throw new LlavePrivadaInvalidaException(
                'Contraseña mock rechazada intencionalmente.',
                'llave_incorrecta',
            );
        }

        $hmac = hash_hmac($algoritmo->hashAlgorithm(), $cadenaOriginal, $this->hmacSecret($certInfo->certificadoPem), true);

        return new FirmaResultadoData(
            firmaBase64: base64_encode($hmac),
            hashDocumento: $hashDocumento,
            cadenaOriginal: $cadenaOriginal,
            algoritmo: $algoritmo,
            modo: ModoFirmaElectronica::SERVIDOR,
            driver: $this->nombre(),
            certificado: $certInfo,
            firmadoEn: CarbonImmutable::now(),
            metadatos: ['mock' => true],
        );
    }

    public function verificarFirma(
        string $cadenaOriginal,
        string $firmaBase64,
        string $certificadoPem,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): bool {
        $this->assertNotProduction();

        $rawSignature = base64_decode(trim($firmaBase64), true);
        if (! is_string($rawSignature) || $rawSignature === '') {
            return false;
        }

        $normalizedPem = $this->parser->normalizarAPem($certificadoPem);
        $expected = hash_hmac($algoritmo->hashAlgorithm(), $cadenaOriginal, $this->hmacSecret($normalizedPem), true);

        return hash_equals($expected, $rawSignature);
    }

    private function assertNotProduction(): void
    {
        if (app()->isProduction()) {
            throw new CertificadoInvalidoException(
                'El driver local_mock está estrictamente prohibido en entorno de producción.',
                'driver_mock_prohibido_produccion',
            );
        }
    }

    private function hmacSecret(string $certificadoPem): string
    {
        $appKey = config('app.key', 'local-mock-firma-key');
        $keyString = is_string($appKey) ? $appKey : 'local-mock-firma-key';

        return hash('sha256', $keyString.'|'.$certificadoPem, true);
    }
}
