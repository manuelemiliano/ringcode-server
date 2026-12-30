<?php

declare(strict_types=1);

namespace App\Services\RingCode;

use App\Models\UserDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente ligero para Firebase Cloud Messaging (FCM HTTP v1 API).
 * Despierta dispositivos Android en reposo con mensajes data-only de alta prioridad.
 */
class FcmService
{
    private const OAUTH_TOKEN_CACHE_KEY = 'ringcode:fcm:oauth_access_token';

    /**
     * Envía un mensaje data-only de alta prioridad a múltiples tokens FCM.
     *
     * @param  list<string>  $tokens
     * @param  array<string, string>  $data
     * @return array{sent: int, failed: int, skipped: bool}
     */
    public function sendHighPriorityData(array $tokens, array $data): array
    {
        $cleanTokens = array_values(array_unique(array_filter(
            $tokens,
            static fn (string $token): bool => trim($token) !== ''
        )));

        if ($cleanTokens === []) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        if (! (bool) config('ringcode.fcm.enabled', false)) {
            Log::debug('[RingCode FCM] Deshabilitado por configuración; omitiendo envío.', [
                'token_count' => count($cleanTokens),
                'event' => $data['event'] ?? null,
            ]);

            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $rawProjectId = config('ringcode.fcm.project_id', '');
        $projectId = is_string($rawProjectId) ? trim($rawProjectId) : '';
        $accessToken = $this->resolveAccessToken();

        if ($projectId === '' || $accessToken === null) {
            Log::warning('[RingCode FCM] Credenciales o project_id incompletos.');

            return ['sent' => 0, 'failed' => count($cleanTokens), 'skipped' => true];
        }

        $rawTemplate = config(
            'ringcode.fcm.endpoint_template',
            'https://fcm.googleapis.com/v1/projects/{project_id}/messages:send'
        );
        $endpointTemplate = is_string($rawTemplate) && $rawTemplate !== ''
            ? $rawTemplate
            : 'https://fcm.googleapis.com/v1/projects/{project_id}/messages:send';
        $endpoint = str_replace('{project_id}', $projectId, $endpointTemplate);
        $rawTimeout = config('ringcode.fcm.timeout', 5);
        $timeout = max(1, is_numeric($rawTimeout) ? (int) $rawTimeout : 5);

        $sent = 0;
        $failed = 0;

        foreach ($cleanTokens as $token) {
            try {
                $response = Http::timeout($timeout)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->post($endpoint, [
                        'message' => [
                            'token' => $token,
                            'data' => $data,
                            'android' => [
                                'priority' => 'HIGH',
                                'ttl' => '30s',
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sent++;
                } else {
                    $failed++;
                    $this->handleErrorResponse($token, $response->status(), $response->body());
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('[RingCode FCM] Excepción al enviar notificación.', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'skipped' => false];
    }

    private function handleErrorResponse(string $token, int $status, string $body): void
    {
        Log::warning('[RingCode FCM] Respuesta no exitosa de FCM.', [
            'status' => $status,
            'body' => mb_substr($body, 0, 500),
        ]);

        // Limpiar token obsoleto si Firebase reporta UNREGISTERED
        if ($status === 404 || str_contains($body, 'UNREGISTERED')) {
            UserDevice::query()
                ->where('fcm_token', $token)
                ->update(['fcm_token' => null]);
        }
    }

    private function resolveAccessToken(): ?string
    {
        $rawStatic = config('ringcode.fcm.access_token', '');
        $staticToken = is_string($rawStatic) ? trim($rawStatic) : '';
        if ($staticToken !== '') {
            return $staticToken;
        }

        $cached = Cache::get(self::OAUTH_TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = $this->loadServiceAccountCredentials();
        if ($credentials === null) {
            return null;
        }

        $jwt = $this->createSignedJwt($credentials['client_email'], $credentials['private_key'], $credentials['token_uri']);
        if ($jwt === null) {
            return null;
        }

        try {
            $rawOauthTimeout = config('ringcode.fcm.timeout', 5);
            $oauthTimeout = max(2, is_numeric($rawOauthTimeout) ? (int) $rawOauthTimeout : 5);
            $response = Http::timeout($oauthTimeout)
                ->asForm()
                ->post($credentials['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful()) {
                Log::error('[RingCode FCM] Error al obtener token OAuth2.', [
                    'status' => $response->status(),
                ]);

                return null;
            }

            /** @var mixed $json */
            $json = $response->json();
            if (! is_array($json) || ! is_string($json['access_token'] ?? null)) {
                return null;
            }

            $token = $json['access_token'];
            $expiresIn = is_numeric($json['expires_in'] ?? null) ? (int) $json['expires_in'] : 3600;
            Cache::put(self::OAUTH_TOKEN_CACHE_KEY, $token, max(60, $expiresIn - 300));

            return $token;
        } catch (\Throwable $e) {
            Log::error('[RingCode FCM] Excepción OAuth2.', ['message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri: string}|null
     */
    private function loadServiceAccountCredentials(): ?array
    {
        $rawConfigJson = config('ringcode.fcm.credentials_json', '');
        $rawJson = is_string($rawConfigJson) ? trim($rawConfigJson) : '';
        if ($rawJson === '') {
            $rawPath = config('ringcode.fcm.credentials_path', '');
            $path = is_string($rawPath) ? trim($rawPath) : '';
            if ($path === '' || ! is_file($path)) {
                return null;
            }
            $contents = file_get_contents($path);
            if (! is_string($contents)) {
                return null;
            }
            $rawJson = $contents;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            return null;
        }

        $clientEmail = is_string($decoded['client_email'] ?? null) ? $decoded['client_email'] : '';
        $privateKey = is_string($decoded['private_key'] ?? null) ? $decoded['private_key'] : '';
        $rawTokenUri = config('ringcode.fcm.token_uri', 'https://oauth2.googleapis.com/token');
        $defaultTokenUri = is_string($rawTokenUri) && $rawTokenUri !== ''
            ? $rawTokenUri
            : 'https://oauth2.googleapis.com/token';
        $tokenUri = is_string($decoded['token_uri'] ?? null)
            ? $decoded['token_uri']
            : $defaultTokenUri;

        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        return [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    private function createSignedJwt(string $clientEmail, string $privateKey, string $tokenUri): ?string
    {
        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signingInput = "{$header}.{$claims}";
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $ok) {
            return null;
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
