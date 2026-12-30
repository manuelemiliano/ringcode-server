<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final class FirmaElectronicaHttpClient
{
    public const LEGACY_TLS_CIPHER_LIST = 'DEFAULT:@SECLEVEL=1';

    /**
     * Ejecuta una solicitud HTTP y, si OpenSSL 3+ rechaza el handshake por parámetros DH/TLS heredados
     * (p. ej. endpoints PKI gubernamentales como el OCSP del SAT con clave DH de 1024 bits),
     * reintenta automáticamente con DEFAULT:@SECLEVEL=1.
     *
     * @param  callable(PendingRequest): Response  $callback
     * @return array{response: Response, used_legacy_tls_fallback: bool}
     */
    public static function sendWithLegacyTlsFallback(int $timeoutSeconds, callable $callback): array
    {
        try {
            $response = $callback(Http::timeout($timeoutSeconds));

            return [
                'response' => $response,
                'used_legacy_tls_fallback' => false,
            ];
        } catch (Throwable $e) {
            if (! self::isLegacyTlsHandshakeError($e) || ! defined('CURLOPT_SSL_CIPHER_LIST')) {
                throw $e;
            }

            $request = Http::timeout($timeoutSeconds)->withOptions([
                'curl' => [
                    CURLOPT_SSL_CIPHER_LIST => self::LEGACY_TLS_CIPHER_LIST,
                ],
            ]);

            return [
                'response' => $callback($request),
                'used_legacy_tls_fallback' => true,
            ];
        }
    }

    public static function isLegacyTlsHandshakeError(Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        foreach ([
            'dh key too small',
            '0a00018a',
            '141a318a',
            'ee key too small',
            'ca md too weak',
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
