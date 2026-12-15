<?php

declare(strict_types=1);

namespace Tests\Support;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

final class OpenSslTestCertificateFactory
{
    /**
     * Genera en memoria un par de llaves RSA o ECDSA y su certificado X.509 autofirmado.
     *
     * @return array{
     *     cert_pem: string,
     *     cert_der: string,
     *     key_pem_encrypted: string,
     *     key_der_pkcs8_encrypted: string,
     *     key_pem_plain: string,
     *     passphrase: string,
     *     serial_hex: string,
     * }
     */
    public static function createSelfSigned(
        string $commonName = 'JUAN PEREZ LOPEZ',
        ?string $rfc = 'PELJ850101ABC',
        ?string $curp = 'PELJ850101HDFRRL01',
        int $days = 365,
        string $passphrase = 'SecretoSAT2026!',
        string $keyType = 'rsa',
        ?int $serial = null,
    ): array {
        $keyConfig = match ($keyType) {
            'ecdsa' => [
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ],
            default => [
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ],
        };

        $privateKey = openssl_pkey_new($keyConfig);
        if (! $privateKey instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo generar la llave privada de prueba con OpenSSL.');
        }

        $dn = ['commonName' => $commonName];
        if ($rfc !== null) {
            $dn['x500UniqueIdentifier'] = $rfc;
        }
        if ($curp !== null) {
            $dn['serialNumber'] = $curp;
        }

        $csr = openssl_csr_new($dn, $privateKey, ['digest_alg' => 'sha256']);
        if ($csr === false) {
            throw new RuntimeException('No se pudo generar el CSR de prueba.');
        }

        $serialNumber = $serial ?? random_int(100000, 999999999);
        $validDays = max(0, $days);
        $cert = openssl_csr_sign($csr, null, $privateKey, $validDays, ['digest_alg' => 'sha256'], $serialNumber);
        if (! $cert instanceof OpenSSLCertificate) {
            throw new RuntimeException('No se pudo firmar el certificado X.509 de prueba.');
        }

        $certPem = '';
        openssl_x509_export($cert, $certPem);

        $keyPemEncrypted = '';
        openssl_pkey_export($privateKey, $keyPemEncrypted, $passphrase);

        $keyPemPlain = '';
        openssl_pkey_export($privateKey, $keyPemPlain);

        $hexSerial = strtoupper(dechex($serialNumber));
        if (strlen($hexSerial) % 2 !== 0) {
            $hexSerial = '0'.$hexSerial;
        }

        return [
            'cert_pem' => $certPem,
            'cert_der' => self::pemToDer($certPem),
            'key_pem_encrypted' => $keyPemEncrypted,
            'key_der_pkcs8_encrypted' => self::pemToDer($keyPemEncrypted),
            'key_pem_plain' => $keyPemPlain,
            'passphrase' => $passphrase,
            'serial_hex' => $hexSerial,
        ];
    }

    /**
     * Genera una Autoridad Certificadora (CA) raíz y un certificado hoja firmado por dicha CA.
     *
     * @return array{
     *     ca_cert_pem: string,
     *     leaf: array{
     *         cert_pem: string,
     *         cert_der: string,
     *         key_pem_encrypted: string,
     *         key_der_pkcs8_encrypted: string,
     *         key_pem_plain: string,
     *         passphrase: string,
     *         serial_hex: string,
     *     }
     * }
     */
    public static function createCaAndLeaf(
        string $rfc = 'PELJ850101ABC',
        string $curp = 'PELJ850101HDFRRL01',
        string $passphrase = 'ClaveLeaf2026!',
    ): array {
        $caKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if (! $caKey instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo generar llave CA.');
        }

        $caCsr = openssl_csr_new(['commonName' => 'AC SAT PRUEBAS CA'], $caKey, ['digest_alg' => 'sha256']);
        if ($caCsr === false) {
            throw new RuntimeException('No se pudo generar CSR de CA.');
        }

        $caCert = openssl_csr_sign($caCsr, null, $caKey, 3650, ['digest_alg' => 'sha256'], 1);
        if (! $caCert instanceof OpenSSLCertificate) {
            throw new RuntimeException('No se pudo firmar certificado CA.');
        }

        $caCertPem = '';
        openssl_x509_export($caCert, $caCertPem);

        $leafKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if (! $leafKey instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo generar llave hoja.');
        }

        $leafCsr = openssl_csr_new([
            'commonName' => 'MARIA GOMEZ RUIZ',
            'x500UniqueIdentifier' => $rfc,
            'serialNumber' => $curp,
        ], $leafKey, ['digest_alg' => 'sha256']);
        if ($leafCsr === false) {
            throw new RuntimeException('No se pudo generar CSR hoja.');
        }

        $serial = random_int(100000, 999999999);
        $leafCert = openssl_csr_sign($leafCsr, $caCert, $caKey, 365, ['digest_alg' => 'sha256'], $serial);
        if (! $leafCert instanceof OpenSSLCertificate) {
            throw new RuntimeException('No se pudo firmar certificado hoja con CA.');
        }

        $leafCertPem = '';
        openssl_x509_export($leafCert, $leafCertPem);

        $leafKeyEncrypted = '';
        openssl_pkey_export($leafKey, $leafKeyEncrypted, $passphrase);

        $leafKeyPlain = '';
        openssl_pkey_export($leafKey, $leafKeyPlain);

        return [
            'ca_cert_pem' => $caCertPem,
            'leaf' => [
                'cert_pem' => $leafCertPem,
                'cert_der' => self::pemToDer($leafCertPem),
                'key_pem_encrypted' => $leafKeyEncrypted,
                'key_der_pkcs8_encrypted' => self::pemToDer($leafKeyEncrypted),
                'key_pem_plain' => $leafKeyPlain,
                'passphrase' => $passphrase,
                'serial_hex' => strtoupper(dechex($serial)),
            ],
        ];
    }

    private static function pemToDer(string $pem): string
    {
        $stripped = preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $pem);
        $der = base64_decode((string) $stripped, true);
        if (! is_string($der) || $der === '') {
            throw new RuntimeException('No se pudo convertir PEM a DER.');
        }

        return $der;
    }
}
