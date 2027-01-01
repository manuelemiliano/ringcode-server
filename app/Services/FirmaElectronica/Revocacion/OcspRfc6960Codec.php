<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Revocacion;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Codificador/decodificador ASN.1 DER mínimo para peticiones y respuestas OCSP (RFC 6960).
 */
class OcspRfc6960Codec
{
    private const OID_SHA1_ALGO_ID_DER = "\x30\x09\x06\x05\x2b\x0e\x03\x02\x1a\x05\x00";

    private const OID_OCSP_BASIC_RESPONSE = "\x2b\x06\x01\x05\x05\x07\x30\x01\x01";

    /**
     * Construye una petición OCSPRequest en formato binario DER (RFC 6960) usando SHA-1 para CertID.
     */
    public function buildOcspRequest(string $subjectCertPemOrDer, string $issuerCertPemOrDer): string
    {
        $subjectDer = $this->normalizeToDer($subjectCertPemOrDer);
        $issuerDer = $this->normalizeToDer($issuerCertPemOrDer);

        $subjectFields = $this->extractCertificateFields($subjectDer);
        $issuerFields = $this->extractCertificateFields($issuerDer);

        $issuerNameHash = sha1($issuerFields['subject_raw'], true);
        $issuerKeyHash = sha1($issuerFields['public_key_bytes'], true);

        $certIdContent = self::OID_SHA1_ALGO_ID_DER
            .$this->derWrap(0x04, $issuerNameHash)
            .$this->derWrap(0x04, $issuerKeyHash)
            .$subjectFields['serial_tlv'];

        $certId = $this->derWrap(0x30, $certIdContent);
        $request = $this->derWrap(0x30, $certId);
        $requestList = $this->derWrap(0x30, $request);
        $tbsRequest = $this->derWrap(0x30, $requestList);

        return $this->derWrap(0x30, $tbsRequest);
    }

    /**
     * Construye una petición OCSPRequest mínima sintácticamente válida para sondas de conectividad.
     */
    public function buildProbeRequest(): string
    {
        $zeroHash = str_repeat("\x00", 20);
        $certIdContent = self::OID_SHA1_ALGO_ID_DER
            .$this->derWrap(0x04, $zeroHash)
            .$this->derWrap(0x04, $zeroHash)
            .$this->derWrap(0x02, "\x01");

        $certId = $this->derWrap(0x30, $certIdContent);
        $request = $this->derWrap(0x30, $certId);
        $requestList = $this->derWrap(0x30, $request);
        $tbsRequest = $this->derWrap(0x30, $requestList);

        return $this->derWrap(0x30, $tbsRequest);
    }

    /**
     * Decodifica una respuesta binaria OCSPResponse (RFC 6960).
     *
     * @return array{
     *     response_status: int,
     *     response_status_label: string,
     *     cert_status: 'good'|'revoked'|'unknown'|null,
     *     revoked_at: ?CarbonImmutable,
     *     serial_hex: ?string,
     * }
     */
    public function parseOcspResponse(string $der, ?string $expectedSerialHex = null): array
    {
        $root = $this->readTlv($der, 0);
        if ($root['tag'] !== 0x30) {
            throw new RuntimeException('La respuesta OCSP no inicia con una secuencia ASN.1 válida.');
        }

        $children = $this->readChildren($root['value']);
        if ($children === [] || $children[0]['tag'] !== 0x0A || $children[0]['value'] === '') {
            throw new RuntimeException('La respuesta OCSP no contiene responseStatus.');
        }

        $responseStatus = ord($children[0]['value'][0]);
        $statusLabel = match ($responseStatus) {
            0 => 'successful',
            1 => 'malformedRequest',
            2 => 'internalError',
            3 => 'tryLater',
            5 => 'sigRequired',
            6 => 'unauthorized',
            default => "unknown({$responseStatus})",
        };

        if ($responseStatus !== 0) {
            return [
                'response_status' => $responseStatus,
                'response_status_label' => $statusLabel,
                'cert_status' => null,
                'revoked_at' => null,
                'serial_hex' => null,
            ];
        }

        if (! isset($children[1]) || $children[1]['tag'] !== 0xA0) {
            throw new RuntimeException('La respuesta OCSP exitosa no incluye responseBytes.');
        }

        $responseBytesChildren = $this->readChildren($children[1]['value']);
        if ($responseBytesChildren === [] || $responseBytesChildren[0]['tag'] !== 0x30) {
            throw new RuntimeException('Estructura responseBytes inválida.');
        }

        $rbSeq = $this->readChildren($responseBytesChildren[0]['value']);
        if (count($rbSeq) < 2 || $rbSeq[0]['tag'] !== 0x06 || $rbSeq[1]['tag'] !== 0x04) {
            throw new RuntimeException('Campos responseType/response faltantes en responseBytes.');
        }

        if ($rbSeq[0]['value'] !== self::OID_OCSP_BASIC_RESPONSE) {
            throw new RuntimeException('Tipo de respuesta OCSP no soportado (se esperaba id-pkix-ocsp-basic).');
        }

        $basicResp = $this->readTlv($rbSeq[1]['value'], 0);
        if ($basicResp['tag'] !== 0x30) {
            throw new RuntimeException('BasicOCSPResponse inválido.');
        }

        $basicChildren = $this->readChildren($basicResp['value']);
        if ($basicChildren === [] || $basicChildren[0]['tag'] !== 0x30) {
            throw new RuntimeException('tbsResponseData inválido en BasicOCSPResponse.');
        }

        $tbsChildren = $this->readChildren($basicChildren[0]['value']);
        $idx = 0;
        if (isset($tbsChildren[$idx]) && $tbsChildren[$idx]['tag'] === 0xA0) {
            $idx++; // version [0] EXPLICIT
        }
        $idx++; // responderID
        $idx++; // producedAt

        if (! isset($tbsChildren[$idx]) || $tbsChildren[$idx]['tag'] !== 0x30) {
            throw new RuntimeException('No se encontró la lista responses en tbsResponseData.');
        }

        $singleResponses = $this->readChildren($tbsChildren[$idx]['value']);
        if ($singleResponses === []) {
            throw new RuntimeException('La respuesta OCSP no contiene SingleResponse.');
        }

        $normalizedExpected = $expectedSerialHex !== null
            ? $this->normalizeSerialHex($expectedSerialHex)
            : null;

        foreach ($singleResponses as $single) {
            if ($single['tag'] !== 0x30) {
                continue;
            }

            $srChildren = $this->readChildren($single['value']);
            if (count($srChildren) < 2 || $srChildren[0]['tag'] !== 0x30) {
                continue;
            }

            $certIdChildren = $this->readChildren($srChildren[0]['value']);
            $serialHex = null;
            if (isset($certIdChildren[3]) && $certIdChildren[3]['tag'] === 0x02) {
                $serialHex = $this->normalizeSerialHex(bin2hex($certIdChildren[3]['value']));
            }

            if ($normalizedExpected !== null && $serialHex !== null && $serialHex !== $normalizedExpected) {
                continue;
            }

            $certStatusNode = $srChildren[1];
            if ($certStatusNode['tag'] === 0x80) {
                return [
                    'response_status' => 0,
                    'response_status_label' => 'successful',
                    'cert_status' => 'good',
                    'revoked_at' => null,
                    'serial_hex' => $serialHex,
                ];
            }

            if ($certStatusNode['tag'] === 0xA1) {
                $revokedAt = $this->parseRevocationTime($certStatusNode['value']);

                return [
                    'response_status' => 0,
                    'response_status_label' => 'successful',
                    'cert_status' => 'revoked',
                    'revoked_at' => $revokedAt,
                    'serial_hex' => $serialHex,
                ];
            }

            if ($certStatusNode['tag'] === 0x82) {
                return [
                    'response_status' => 0,
                    'response_status_label' => 'successful',
                    'cert_status' => 'unknown',
                    'revoked_at' => null,
                    'serial_hex' => $serialHex,
                ];
            }
        }

        throw new RuntimeException('No se encontró un SingleResponse coincidente en la respuesta OCSP.');
    }

    /**
     * Extrae el bloque DER de certificados PEM contenidos en un bundle.
     *
     * @return list<string>
     */
    public function splitPemCertificates(string $pemBundle): array
    {
        if (preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pemBundle, $matches) === false) {
            return [];
        }

        return array_values(array_filter(
            $matches[0],
            static fn (string $pem): bool => trim($pem) !== '',
        ));
    }

    /**
     * Verifica si un certificado candidato (PEM) es el emisor del certificado sujeto (PEM).
     */
    public function isIssuerCertificate(string $subjectPem, string $candidateIssuerPem): bool
    {
        try {
            $subjectFields = $this->extractCertificateFields($this->normalizeToDer($subjectPem));
            $issuerFields = $this->extractCertificateFields($this->normalizeToDer($candidateIssuerPem));
        } catch (RuntimeException) {
            return false;
        }

        if ($subjectFields['issuer_raw'] !== $issuerFields['subject_raw']) {
            return false;
        }

        $pubKey = @openssl_pkey_get_public($candidateIssuerPem);
        if ($pubKey === false) {
            return true;
        }

        return @openssl_x509_verify($subjectPem, $pubKey) === 1;
    }

    /**
     * Normaliza un certificado PEM o DER a binario DER.
     */
    public function normalizeToDer(string $pemOrDer): string
    {
        if (str_contains($pemOrDer, '-----BEGIN CERTIFICATE-----')) {
            if (preg_match('/-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----/s', $pemOrDer, $m) === 1) {
                $decoded = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
                if (is_string($decoded) && $decoded !== '') {
                    return $decoded;
                }
            }

            throw new RuntimeException('No fue posible decodificar el certificado PEM.');
        }

        if ($pemOrDer === '' || ord($pemOrDer[0]) !== 0x30) {
            throw new RuntimeException('El certificado no tiene un formato PEM o DER válido.');
        }

        return $pemOrDer;
    }

    /**
     * @return array{
     *     serial_tlv: string,
     *     issuer_raw: string,
     *     subject_raw: string,
     *     public_key_bytes: string,
     * }
     */
    private function extractCertificateFields(string $certDer): array
    {
        $certNode = $this->readTlv($certDer, 0);
        if ($certNode['tag'] !== 0x30) {
            throw new RuntimeException('Certificado X.509 inválido (no es SEQUENCE).');
        }

        $certChildren = $this->readChildren($certNode['value']);
        if ($certChildren === [] || $certChildren[0]['tag'] !== 0x30) {
            throw new RuntimeException('TBSCertificate faltante en certificado X.509.');
        }

        $tbsChildren = $this->readChildren($certChildren[0]['value']);
        $offset = (isset($tbsChildren[0]) && $tbsChildren[0]['tag'] === 0xA0) ? 1 : 0;

        if (count($tbsChildren) < $offset + 6) {
            throw new RuntimeException('TBSCertificate incompleto.');
        }

        $serialNode = $tbsChildren[$offset];
        $issuerNode = $tbsChildren[$offset + 2];
        $subjectNode = $tbsChildren[$offset + 4];
        $spkiNode = $tbsChildren[$offset + 5];

        $spkiChildren = $this->readChildren($spkiNode['value']);
        if (count($spkiChildren) < 2 || $spkiChildren[1]['tag'] !== 0x03 || strlen($spkiChildren[1]['value']) < 2) {
            throw new RuntimeException('SubjectPublicKeyInfo inválido en certificado X.509.');
        }

        // BIT STRING: primer byte es unusedBits (0x00), el resto es la llave pública en octetos
        $publicKeyBytes = substr($spkiChildren[1]['value'], 1);

        return [
            'serial_tlv' => $serialNode['raw'],
            'issuer_raw' => $issuerNode['raw'],
            'subject_raw' => $subjectNode['raw'],
            'public_key_bytes' => $publicKeyBytes,
        ];
    }

    private function parseRevocationTime(string $revokedInfoBytes): ?CarbonImmutable
    {
        $children = $this->readChildren($revokedInfoBytes);
        if ($children === [] || $children[0]['tag'] !== 0x18) {
            return null;
        }

        $raw = $children[0]['value'];
        if (preg_match('/^(\d{14})(?:\.\d+)?Z$/', $raw, $m) === 1) {
            return CarbonImmutable::createFromFormat('YmdHis', $m[1], 'UTC') ?: null;
        }

        return null;
    }

    private function normalizeSerialHex(string $hex): string
    {
        $clean = strtoupper(ltrim(trim($hex), '0'));

        return $clean === '' ? '0' : $clean;
    }

    /**
     * @param  int<0, 255>  $tag
     */
    private function derWrap(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 0x80) {
            $lenBytes = chr($len);
        } else {
            $lenBin = ltrim(pack('N', $len), "\x00");
            $lenBytes = chr((0x80 | strlen($lenBin)) & 0xff).$lenBin;
        }

        return chr($tag).$lenBytes.$content;
    }

    /**
     * @return list<array{tag: int, value: string, raw: string, next_offset: int}>
     */
    private function readChildren(string $bytes): array
    {
        $children = [];
        $offset = 0;
        $total = strlen($bytes);

        while ($offset < $total) {
            $node = $this->readTlv($bytes, $offset);
            $children[] = $node;
            $offset = $node['next_offset'];
        }

        return $children;
    }

    /**
     * @return array{tag: int, value: string, raw: string, next_offset: int}
     */
    private function readTlv(string $bytes, int $offset): array
    {
        $total = strlen($bytes);
        if ($offset + 2 > $total) {
            throw new RuntimeException('Estructura ASN.1 DER truncada.');
        }

        $tag = ord($bytes[$offset]);
        $lenByte = ord($bytes[$offset + 1]);
        $pos = $offset + 2;

        if (($lenByte & 0x80) === 0) {
            $length = $lenByte;
        } else {
            $numOctets = $lenByte & 0x7F;
            if ($numOctets === 0 || $numOctets > 4 || $pos + $numOctets > $total) {
                throw new RuntimeException('Longitud ASN.1 DER inválida o indefinida.');
            }
            $length = 0;
            for ($i = 0; $i < $numOctets; $i++) {
                $length = ($length << 8) | ord($bytes[$pos + $i]);
            }
            $pos += $numOctets;
        }

        if ($pos + $length > $total) {
            throw new RuntimeException('Contenido ASN.1 DER excede el tamaño del búfer.');
        }

        $value = substr($bytes, $pos, $length);
        $nextOffset = $pos + $length;
        $raw = substr($bytes, $offset, $nextOffset - $offset);

        return [
            'tag' => $tag,
            'value' => $value,
            'raw' => $raw,
            'next_offset' => $nextOffset,
        ];
    }
}
