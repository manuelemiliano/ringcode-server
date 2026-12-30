<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Support;

use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Carbon\CarbonImmutable;
use OpenSSLCertificate;

class X509CertificateParser
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
    ) {}

    /**
     * Normaliza un certificado X.509 desde PEM o DER binario a formato PEM estándar.
     */
    public function normalizarAPem(string $contenidoCer): string
    {
        $trimmed = trim($contenidoCer);
        if ($trimmed === '') {
            throw new CertificadoInvalidoException(
                'El contenido del certificado X.509 está vacío.',
                'certificado_vacio',
            );
        }

        $candidates = [];

        if (str_contains($trimmed, '-----BEGIN CERTIFICATE-----')) {
            $candidates[] = $trimmed;
        } else {
            $candidates[] = $this->wrapDerAsPem($contenidoCer);

            $decoded = base64_decode(preg_replace('/\s+/', '', $trimmed) ?? '', true);
            if (is_string($decoded) && $decoded !== '') {
                $candidates[] = $this->wrapDerAsPem($decoded);
            }
        }

        foreach ($candidates as $candidate) {
            $resource = @openssl_x509_read($candidate);
            if ($resource instanceof OpenSSLCertificate) {
                $exported = '';
                if (@openssl_x509_export($resource, $exported) && $exported !== '') {
                    return $exported;
                }
            }
        }

        throw new CertificadoInvalidoException(
            'No fue posible leer el certificado X.509 (formato PEM/DER inválido o corrupto).',
            'certificado_formato_invalido',
        );
    }

    /**
     * Parsea un certificado X.509 (PEM o DER) y extrae sus metadatos, RFC, CURP y vigencia.
     */
    public function parse(string $contenidoCer, ?int $diasAlertaVencimiento = null): CertificadoInfoData
    {
        $pem = $this->normalizarAPem($contenidoCer);
        $parsed = @openssl_x509_parse($pem, true);

        if (! is_array($parsed)) {
            throw new CertificadoInvalidoException(
                'No fue posible parsear los atributos del certificado X.509.',
                'certificado_parse_error',
            );
        }

        $validFrom = isset($parsed['validFrom_time_t']) && is_int($parsed['validFrom_time_t'])
            ? $parsed['validFrom_time_t']
            : null;
        $validTo = isset($parsed['validTo_time_t']) && is_int($parsed['validTo_time_t'])
            ? $parsed['validTo_time_t']
            : null;

        if ($validFrom === null || $validTo === null) {
            throw new CertificadoInvalidoException(
                'El certificado X.509 no contiene fechas de vigencia válidas.',
                'certificado_sin_vigencia',
            );
        }

        $vigenteDesde = CarbonImmutable::createFromTimestamp($validFrom);
        $vigenteHasta = CarbonImmutable::createFromTimestamp($validTo);
        $diasAlerta = $diasAlertaVencimiento ?? $this->config->certificadoAlertaVencimientoDias();

        $evaluacion = EstadoVigenciaCertificado::evaluar($vigenteDesde, $vigenteHasta, $diasAlerta);

        $subject = is_array($parsed['subject'] ?? null) ? $parsed['subject'] : [];
        $issuer = is_array($parsed['issuer'] ?? null) ? $parsed['issuer'] : [];
        $extensions = is_array($parsed['extensions'] ?? null) ? $parsed['extensions'] : [];

        $fingerprint = @openssl_x509_fingerprint($pem, 'sha256');
        $huellaSha256 = is_string($fingerprint) ? strtoupper($fingerprint) : strtoupper(hash('sha256', $pem));

        return new CertificadoInfoData(
            numeroSerie: $this->extractSerialHex($parsed),
            emisorDn: $this->formatDn($issuer),
            sujetoDn: $this->formatDn($subject),
            nombreComun: $this->extractScalar($subject, ['CN', 'commonName']),
            rfc: $this->extractRfc($subject),
            curp: $this->extractCurp($subject),
            vigenteDesde: $vigenteDesde,
            vigenteHasta: $vigenteHasta,
            estadoVigencia: $evaluacion['estado'],
            diasRestantes: $evaluacion['dias_restantes'],
            certificadoPem: $pem,
            huellaSha256: $huellaSha256,
            algoritmoLlavePublica: $this->extractPublicKeyAlgorithm($pem),
            extensiones: $this->normalizeExtensions($extensions),
        );
    }

    /**
     * Verifica la cadena de confianza del certificado contra un bundle PEM de CA raíz/intermedios.
     */
    public function verificarCadenaCa(string $certificadoPem, string $caBundlePem): bool
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'fea_ca_');
        if ($tmpFile === false) {
            return false;
        }

        try {
            if (file_put_contents($tmpFile, $caBundlePem) === false) {
                return false;
            }

            $result = @openssl_x509_checkpurpose($certificadoPem, X509_PURPOSE_ANY, [$tmpFile]);

            return $result === true;
        } finally {
            if (is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }
    }

    private function wrapDerAsPem(string $der): string
    {
        return "-----BEGIN CERTIFICATE-----\n"
            .chunk_split(base64_encode($der), 64, "\n")
            ."-----END CERTIFICATE-----\n";
    }

    /**
     * @param array<string, mixed> $parsed
     */
    private function extractSerialHex(array $parsed): string
    {
        $hex = $parsed['serialNumberHex'] ?? null;
        if (is_string($hex) && trim($hex) !== '') {
            return strtoupper((string) preg_replace('/[^a-f0-9]/i', '', $hex));
        }

        $serial = $parsed['serialNumber'] ?? null;
        if (is_string($serial) && trim($serial) !== '') {
            $serial = trim($serial);
            if (str_starts_with(strtolower($serial), '0x')) {
                return strtoupper(substr($serial, 2));
            }
            if (ctype_digit($serial)) {
                return $this->decToHex($serial);
            }

            return strtoupper((string) preg_replace('/[^a-f0-9]/i', '', $serial));
        }

        if (is_int($serial)) {
            return strtoupper(dechex($serial));
        }

        return '';
    }

    private function decToHex(string $dec): string
    {
        if (function_exists('gmp_init')) {
            return strtoupper(gmp_strval(gmp_init($dec, 10), 16));
        }

        $hex = '';
        $number = ltrim($dec, '0');
        if ($number === '') {
            return '0';
        }

        while ($number !== '0') {
            $remainder = 0;
            $quotient = '';
            $len = strlen($number);
            for ($i = 0; $i < $len; $i++) {
                $digit = (int) $number[$i];
                $current = ($remainder * 10) + $digit;
                $q = intdiv($current, 16);
                $remainder = $current % 16;
                if ($quotient !== '' || $q > 0) {
                    $quotient .= (string) $q;
                }
            }
            $hex = dechex($remainder).$hex;
            $number = $quotient === '' ? '0' : $quotient;
        }

        return strtoupper($hex !== '' ? $hex : '0');
    }

    /**
     * @param array<mixed, mixed> $dn
     */
    private function formatDn(array $dn): string
    {
        $parts = [];
        foreach ($dn as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            if (is_array($value)) {
                $flat = array_filter($value, static fn (mixed $v): bool => is_string($v) && $v !== '');
                if ($flat !== []) {
                    $parts[] = $key.'='.implode(', ', $flat);
                }
            } elseif (is_string($value) && trim($value) !== '') {
                $parts[] = $key.'='.trim($value);
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @param array<mixed, mixed> $subject
     * @param list<string> $keys
     */
    private function extractScalar(array $subject, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $subject)) {
                continue;
            }
            $val = $subject[$key];
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
            if (is_array($val) && isset($val[0]) && is_string($val[0]) && trim($val[0]) !== '') {
                return trim($val[0]);
            }
        }

        return null;
    }

    /**
     * Extrae el RFC desde OID 2.5.4.45 (x500UniqueIdentifier), estándar de la e.firma SAT.
     *
     * @param array<mixed, mixed> $subject
     */
    private function extractRfc(array $subject): ?string
    {
        $raw = $this->extractScalar($subject, ['x500UniqueIdentifier', '2.5.4.45', 'UID']);
        if ($raw === null) {
            return null;
        }

        if (preg_match('/\b([A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3})\b/iu', $raw, $matches) === 1) {
            return mb_strtoupper($matches[1], 'UTF-8');
        }

        return null;
    }

    /**
     * Extrae la CURP desde OID 2.5.4.5 (serialNumber), estándar de la e.firma SAT.
     *
     * @param array<mixed, mixed> $subject
     */
    private function extractCurp(array $subject): ?string
    {
        $raw = $this->extractScalar($subject, ['serialNumber', '2.5.4.5']);
        if ($raw === null) {
            return null;
        }

        if (preg_match('/\b([A-Z]{4}\d{6}[HM][A-Z]{5}[A-Z0-9]\d)\b/iu', $raw, $matches) === 1) {
            return mb_strtoupper($matches[1], 'UTF-8');
        }

        return null;
    }

    private function extractPublicKeyAlgorithm(string $pem): ?string
    {
        $pubKey = @openssl_pkey_get_public($pem);
        if ($pubKey === false) {
            return null;
        }

        $details = @openssl_pkey_get_details($pubKey);
        if (! is_array($details)) {
            return null;
        }

        $bits = isset($details['bits']) && is_int($details['bits']) ? $details['bits'] : null;
        $type = isset($details['type']) && is_int($details['type']) ? $details['type'] : null;

        $label = match ($type) {
            OPENSSL_KEYTYPE_RSA => 'RSA',
            OPENSSL_KEYTYPE_EC => 'ECDSA',
            OPENSSL_KEYTYPE_DSA => 'DSA',
            OPENSSL_KEYTYPE_DH => 'DH',
            default => 'UNKNOWN',
        };

        return $bits !== null ? "{$label} {$bits}" : $label;
    }

    /**
     * @param array<mixed, mixed> $extensions
     * @return array<string, mixed>
     */
    private function normalizeExtensions(array $extensions): array
    {
        $normalized = [];
        foreach ($extensions as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }
}
