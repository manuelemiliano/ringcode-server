<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Timestamp;

use App\Contracts\FirmaElectronica\TimestampAuthority;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Exceptions\FirmaElectronica\SelloTiempoException;
use App\Services\FirmaElectronica\Data\SelloTiempoData;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\Support\FirmaElectronicaHttpClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

class Rfc3161HttpTimestampAuthority implements TimestampAuthority
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
    ) {}

    public function solicitarSello(
        string $hashDocumentoHex,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): SelloTiempoData {
        $tsaUrl = $this->config->tsaUrl();
        if ($tsaUrl === null || $tsaUrl === '') {
            throw new SelloTiempoException(
                'No se ha configurado la URL del servidor de sellado de tiempo (TSA).',
                'tsa_url_no_configurada',
            );
        }

        $tsq = $this->buildTimeStampReq($hashDocumentoHex, $algoritmo);
        $timeout = $this->config->timestampTimeoutSeconds();
        $username = $this->config->tsaUsername();
        $password = $this->config->tsaPassword();

        try {
            $response = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeout,
                static function (PendingRequest $request) use ($tsq, $username, $password, $tsaUrl): Response {
                    $request = $request->withHeaders([
                        'Accept' => 'application/timestamp-reply',
                    ]);

                    if ($username !== null && $username !== '') {
                        $request = $request->withBasicAuth($username, $password ?? '');
                    }

                    return $request->withBody($tsq, 'application/timestamp-query')->post($tsaUrl);
                },
            )['response'];

            if (! $response->successful()) {
                throw new SelloTiempoException(
                    "El servidor TSA respondió con código HTTP {$response->status()}.",
                    'tsa_http_error',
                    ['http_status' => $response->status(), 'endpoint' => $tsaUrl],
                );
            }

            $body = $response->body();
            if ($body === '') {
                throw new SelloTiempoException(
                    'El servidor TSA devolvió una respuesta vacía.',
                    'tsa_respuesta_vacia',
                    ['endpoint' => $tsaUrl],
                );
            }

            return new SelloTiempoData(
                tokenBase64: base64_encode($body),
                selladoEn: CarbonImmutable::now(),
                autoridad: $tsaUrl,
                numeroSerieSello: strtoupper(substr(hash('sha256', $body), 0, 24)),
                metadatos: [
                    'algoritmo' => $algoritmo->value,
                    'protocolo' => 'RFC 3161',
                ],
            );
        } catch (SelloTiempoException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new SelloTiempoException(
                'Error al solicitar constancia de tiempo al servidor TSA: '.$e->getMessage(),
                'tsa_conexion_error',
                ['endpoint' => $tsaUrl],
                previous: $e,
            );
        }
    }

    /**
     * Construye una petición binaria ASN.1 DER RFC 3161 (TimeStampReq).
     */
    public function buildTimeStampReq(string $hashDocumentoHex, AlgoritmoFirma $algoritmo): string
    {
        $digest = @hex2bin(trim($hashDocumentoHex));
        if (! is_string($digest) || $digest === '') {
            throw new SelloTiempoException(
                'El hash hexadecimal del documento para sellado de tiempo es inválido.',
                'tsa_hash_invalido',
            );
        }

        // OIDs DER codificados para SHA-256, SHA-384, SHA-512
        $oidDer = match ($algoritmo) {
            AlgoritmoFirma::SHA256 => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01",
            AlgoritmoFirma::SHA384 => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x02",
            AlgoritmoFirma::SHA512 => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x03",
        };

        $algIdentifier = $this->derSequence($oidDer."\x05\x00");
        $messageImprint = $this->derSequence($algIdentifier.$this->derOctetString($digest));
        $version = "\x02\x01\x01"; // INTEGER 1
        $certReq = "\x01\x01\xff"; // BOOLEAN TRUE

        return $this->derSequence($version.$messageImprint.$certReq);
    }

    private function derSequence(string $content): string
    {
        return "\x30".$this->derLength(strlen($content)).$content;
    }

    private function derOctetString(string $content): string
    {
        return "\x04".$this->derLength(strlen($content)).$content;
    }

    /**
     * @param  int<0, max>  $length
     */
    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $packed = ltrim(pack('N', $length), "\x00");

        return chr((0x80 | strlen($packed)) & 0xff).$packed;
    }
}
