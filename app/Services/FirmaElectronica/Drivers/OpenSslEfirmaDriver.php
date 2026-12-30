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
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use SensitiveParameter;

class OpenSslEfirmaDriver implements FirmaDriver
{
    public function __construct(
        private readonly X509CertificateParser $parser,
    ) {}

    public function nombre(): string
    {
        return 'openssl_efirma';
    }

    public function parsearCertificado(string $contenidoCer): CertificadoInfoData
    {
        return $this->parser->parse($contenidoCer);
    }

    public function verificarCorrespondenciaLlave(
        string $certificadoContenido,
        #[SensitiveParameter] string $llaveContenido,
        #[SensitiveParameter] string $passphrase,
    ): bool {
        $pemCert = $this->parser->normalizarAPem($certificadoContenido);
        $certResource = @openssl_x509_read($pemCert);
        if (! $certResource instanceof OpenSSLCertificate) {
            throw new CertificadoInvalidoException(
                'El certificado X.509 no pudo ser cargado por OpenSSL.',
                'certificado_openssl_error',
            );
        }

        $rawKey = $llaveContenido;
        $secretPass = $passphrase;

        try {
            $privateKey = $this->loadPrivateKey($rawKey, $secretPass);

            return @openssl_x509_check_private_key($certResource, $privateKey);
        } finally {
            $this->wipeString($rawKey);
            $this->wipeString($secretPass);
        }
    }

    public function firmar(
        string $cadenaOriginal,
        CredencialesFirmaData $credenciales,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): FirmaResultadoData {
        $certContenido = $credenciales->certificadoContenido;
        if ($certContenido === null || trim($certContenido) === '') {
            throw new CertificadoInvalidoException(
                'Se requiere el contenido del certificado público (.cer) para ejecutar la firma.',
                'certificado_requerido',
            );
        }

        $certInfo = $this->parser->parse($certContenido);
        if (! $certInfo->estadoVigencia->esVigente()) {
            throw new CertificadoInvalidoException(
                'El certificado X.509 no está vigente (estado: '.$certInfo->estadoVigencia->label().').',
                'certificado_no_vigente',
                ['estado_vigencia' => $certInfo->estadoVigencia->value, 'numero_serie' => $certInfo->numeroSerie],
            );
        }

        $hashDocumento = hash($algoritmo->hashAlgorithm(), $cadenaOriginal);

        if ($credenciales->modo === ModoFirmaElectronica::CLIENTE) {
            $firmaCliente = $credenciales->firmaClienteBase64;
            if ($firmaCliente === null || trim($firmaCliente) === '') {
                throw new FirmaInvalidaException(
                    'No se recibió la firma digital calculada en el cliente.',
                    'firma_cliente_requerida',
                );
            }

            if (! $this->verificarFirma($cadenaOriginal, $firmaCliente, $certInfo->certificadoPem, $algoritmo)) {
                throw new FirmaInvalidaException(
                    'La firma digital generada en el cliente no es válida para la cadena original.',
                    'firma_invalida',
                    ['numero_serie' => $certInfo->numeroSerie],
                );
            }

            return new FirmaResultadoData(
                firmaBase64: trim($firmaCliente),
                hashDocumento: $hashDocumento,
                cadenaOriginal: $cadenaOriginal,
                algoritmo: $algoritmo,
                modo: ModoFirmaElectronica::CLIENTE,
                driver: $this->nombre(),
                certificado: $certInfo,
                firmadoEn: CarbonImmutable::now(),
            );
        }

        $rawKey = $credenciales->llavePrivadaContenido();
        $passphrase = $credenciales->passphrase() ?? '';

        if ($rawKey === null || $rawKey === '') {
            throw new LlavePrivadaInvalidaException(
                'Se requiere la llave privada (.key) para firmar en modo servidor.',
                'llave_requerida',
            );
        }

        if ($credenciales->llaveEsBase64) {
            $decoded = base64_decode($rawKey, true);
            if (! is_string($decoded) || $decoded === '') {
                throw new LlavePrivadaInvalidaException(
                    'La llave privada codificada en Base64 es inválida.',
                    'llave_formato_invalido',
                );
            }
            $rawKey = $decoded;
        }

        $certResource = @openssl_x509_read($certInfo->certificadoPem);
        if (! $certResource instanceof OpenSSLCertificate) {
            throw new CertificadoInvalidoException(
                'No fue posible cargar el certificado X.509 en OpenSSL.',
                'certificado_openssl_error',
            );
        }

        try {
            $privateKey = $this->loadPrivateKey($rawKey, $passphrase);

            if (! @openssl_x509_check_private_key($certResource, $privateKey)) {
                throw new LlavePrivadaInvalidaException(
                    'La llave privada no corresponde al certificado X.509 proporcionado.',
                    'llave_no_corresponde',
                    ['numero_serie' => $certInfo->numeroSerie],
                );
            }

            $rawSignature = '';
            $signed = @openssl_sign($cadenaOriginal, $rawSignature, $privateKey, $algoritmo->openSslAlgorithm());
            if (! $signed || $rawSignature === '') {
                throw new FirmaInvalidaException(
                    'OpenSSL no pudo generar la firma digital.',
                    'firma_openssl_error',
                );
            }

            return new FirmaResultadoData(
                firmaBase64: base64_encode($rawSignature),
                hashDocumento: $hashDocumento,
                cadenaOriginal: $cadenaOriginal,
                algoritmo: $algoritmo,
                modo: ModoFirmaElectronica::SERVIDOR,
                driver: $this->nombre(),
                certificado: $certInfo,
                firmadoEn: CarbonImmutable::now(),
            );
        } finally {
            $this->wipeString($rawKey);
            $this->wipeString($passphrase);
        }
    }

    public function verificarFirma(
        string $cadenaOriginal,
        string $firmaBase64,
        string $certificadoPem,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): bool {
        $rawSignature = base64_decode(trim($firmaBase64), true);
        if (! is_string($rawSignature) || $rawSignature === '') {
            return false;
        }

        $normalizedPem = $this->parser->normalizarAPem($certificadoPem);
        $publicKey = @openssl_pkey_get_public($normalizedPem);
        if ($publicKey === false) {
            return false;
        }

        return @openssl_verify($cadenaOriginal, $rawSignature, $publicKey, $algoritmo->openSslAlgorithm()) === 1;
    }

    /**
     * Carga una llave privada PEM o DER PKCS#8 (estándar e.firma SAT) exclusivamente en memoria.
     */
    private function loadPrivateKey(
        #[SensitiveParameter] string $llaveContenido,
        #[SensitiveParameter] string $passphrase,
    ): OpenSSLAsymmetricKey {
        $candidates = [];
        $trimmed = trim($llaveContenido);

        if (str_contains($trimmed, '-----BEGIN')) {
            $candidates[] = $trimmed;
        } else {
            // DER binario PKCS#8 encriptado (e.firma SAT) o PKCS#8 sin cifrar
            $b64 = chunk_split(base64_encode($llaveContenido), 64, "\n");
            $candidates[] = "-----BEGIN ENCRYPTED PRIVATE KEY-----\n{$b64}-----END ENCRYPTED PRIVATE KEY-----\n";
            $candidates[] = "-----BEGIN PRIVATE KEY-----\n{$b64}-----END PRIVATE KEY-----\n";
            $candidates[] = "-----BEGIN RSA PRIVATE KEY-----\n{$b64}-----END RSA PRIVATE KEY-----\n";
        }

        foreach ($candidates as $candidate) {
            $key = @openssl_pkey_get_private($candidate, $passphrase);
            if ($key instanceof OpenSSLAsymmetricKey) {
                $this->wipeString($candidate);

                return $key;
            }
            $this->wipeString($candidate);
        }

        throw new LlavePrivadaInvalidaException(
            'No fue posible abrir la llave privada. Verifique que el archivo .key y la contraseña sean correctos.',
            'llave_incorrecta',
        );
    }

    private function wipeString(#[SensitiveParameter] string &$value): void
    {
        if ($value !== '' && function_exists('sodium_memzero')) {
            $buffer = $value;
            sodium_memzero($buffer);
        }
        $value = '';
    }
}
