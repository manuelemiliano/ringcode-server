<?php

declare(strict_types=1);

namespace RingCode\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RingCode\Models\UserDevice;

/**
 * Cliente para Firebase Cloud Messaging (FCM HTTP v1 API) autenticado con cuenta de servicio.
 * Envía mensajes data-only de alta prioridad para despertar TimbreMessagingService.kt en segundo plano.
 */
class FcmService
{
    private const OAUTH_TOKEN_CACHE_KEY = 'ringcode:fcm:oauth_access_token';

    public const TYPE_INCOMING_CALL = 'incoming_call';

    public const TYPE_CALL_CANCELLED = 'call_cancelled';

    public const TYPE_CALL_ENDED = 'call_ended';

    public const TYPE_CALL_ANSWERED = 'call_answered';

    /**
     * Envía una notificación data-only de llamada entrante (type=incoming_call).
     *
     * @param  list<string>  $tokens
     * @param  array<string, scalar|null>  $payload
     * @return array{sent: int, failed: int, skipped: bool}
     */
    public function sendIncomingCall(array $tokens, array $payload): array
    {
        return $this->sendHighPriorityData($tokens, array_merge($payload, [
            'type' => self::TYPE_INCOMING_CALL,
            'event' => 'call.incoming',
        ]));
    }

    /**
     * Envía una notificación data-only para cancelar, finalizar o avisar que otro miembro contestó.
     *
     * @param  list<string>  $tokens
     * @return array{sent: int, failed: int, skipped: bool}
     */
    public function sendCallStateUpdate(
        array $tokens,
        string $callUuid,
        string $type = self::TYPE_CALL_CANCELLED,
        string $reason = '',
    ): array {
        $resolvedType = in_array($type, [
            self::TYPE_CALL_CANCELLED,
            self::TYPE_CALL_ENDED,
            self::TYPE_CALL_ANSWERED,
        ], true) ? $type : self::TYPE_CALL_CANCELLED;

        $eventName = match ($resolvedType) {
            self::TYPE_CALL_ENDED => 'call.ended',
            self::TYPE_CALL_ANSWERED => 'call.answered',
            default => 'call.cancelled',
        };

        $data = [
            'type' => $resolvedType,
            'event' => $eventName,
            'call_uuid' => $callUuid,
        ];

        $cleanReason = trim($reason);
        if ($cleanReason !== '') {
            $data['reason'] = $cleanReason;
        }

        return $this->sendHighPriorityData($tokens, $data);
    }

    /**
     * Envía un mensaje data-only de alta prioridad a múltiples tokens FCM.
     *
     * @param  list<string>  $tokens
     * @param  array<string, scalar|null>  $data
     * @return array{sent: int, failed: int, skipped: bool}
     */
    public function sendHighPriorityData(array $tokens, array $data, bool $validateOnly = false): array
    {
        $cleanTokens = array_values(array_unique(array_filter(
            $tokens,
            static fn (string $token): bool => trim($token) !== ''
        )));

        if ($cleanTokens === []) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $normalizedData = $this->normalizeDataPayload($data);

        if (! (bool) config('ringcode.fcm.enabled', false)) {
            Log::debug('[RingCode FCM] Deshabilitado por configuración; omitiendo envío.', [
                'token_count' => count($cleanTokens),
                'type' => $normalizedData['type'] ?? null,
                'event' => $normalizedData['event'] ?? null,
            ]);

            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $credentials = $this->loadServiceAccountCredentials();
        $projectId = $this->resolveProjectId($credentials);
        $accessToken = $this->resolveAccessToken($credentials);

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
                $body = [
                    'message' => [
                        'token' => $token,
                        'android' => [
                            'priority' => 'high',
                            'ttl' => '30s',
                        ],
                        'data' => $normalizedData,
                    ],
                ];

                if ($validateOnly) {
                    $body['validate_only'] = true;
                }

                $response = Http::timeout($timeout)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->post($endpoint, $body);

                if ($response->successful()) {
                    $sent++;
                } else {
                    $failed++;
                    $this->handleErrorResponse($token, $response->status(), $response->body(), $validateOnly);
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('[RingCode FCM] Excepción al enviar notificación.', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if (! $validateOnly) {
            Log::info('[RingCode FCM] Envío procesado.', [
                'type' => $normalizedData['type'] ?? null,
                'event' => $normalizedData['event'] ?? null,
                'call_uuid' => $normalizedData['call_uuid'] ?? null,
                'token_count' => count($cleanTokens),
                'sent' => $sent,
                'failed' => $failed,
            ]);
        }

        return ['sent' => $sent, 'failed' => $failed, 'skipped' => false];
    }

    /**
     * Verifica la configuración y autenticación OAuth2 contra Firebase sin enviar mensajes.
     *
     * @return array{enabled: bool, project_id: string, credentials_loaded: bool, oauth_ok: bool}
     */
    public function verifyConfiguration(): array
    {
        $enabled = (bool) config('ringcode.fcm.enabled', false);
        $credentials = $this->loadServiceAccountCredentials();
        $projectId = $this->resolveProjectId($credentials);
        $accessToken = $enabled ? $this->resolveAccessToken($credentials) : null;

        return [
            'enabled' => $enabled,
            'project_id' => $projectId,
            'credentials_loaded' => $credentials !== null,
            'oauth_ok' => $accessToken !== null && $projectId !== '',
        ];
    }

    /**
     * Convierte todos los valores del mapa data a string según especificación FCM HTTP v1.
     *
     * @param  array<string, scalar|null>  $data
     * @return array<string, string>
     */
    private function normalizeDataPayload(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if (is_bool($value)) {
                $normalized[$key] = $value ? 'true' : 'false';
            } elseif ($value === null) {
                $normalized[$key] = '';
            } else {
                $normalized[$key] = (string) $value;
            }
        }

        return $normalized;
    }

    private function handleErrorResponse(string $token, int $status, string $body, bool $validateOnly = false): void
    {
        $shouldClear = ! $validateOnly && $this->isInvalidTokenResponse($status, $body);

        Log::warning('[RingCode FCM] Respuesta no exitosa de FCM.', [
            'status' => $status,
            'token_prefix' => mb_substr($token, 0, 12).'...',
            'token_cleared' => $shouldClear,
            'body' => mb_substr($body, 0, 500),
        ]);

        // Limpiar token obsoleto o inválido si Firebase reporta UNREGISTERED o INVALID_ARGUMENT en message.token
        if ($shouldClear) {
            UserDevice::query()
                ->where('fcm_token', $token)
                ->update(['fcm_token' => null]);
        }
    }

    private function isInvalidTokenResponse(int $status, string $body): bool
    {
        if ($status === 404 || str_contains($body, 'UNREGISTERED')) {
            return true;
        }

        if ($status === 400) {
            if (str_contains($body, 'not a valid FCM registration token')) {
                return true;
            }

            if (str_contains($body, 'INVALID_ARGUMENT') && str_contains($body, 'message.token')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}|null  $credentials
     */
    private function resolveProjectId(?array $credentials): string
    {
        $rawProjectId = config('ringcode.fcm.project_id', '');
        $projectId = is_string($rawProjectId) ? trim($rawProjectId) : '';

        if ($projectId !== '') {
            return $projectId;
        }

        return $credentials !== null ? $credentials['project_id'] : '';
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}|null  $credentials
     */
    private function resolveAccessToken(?array $credentials): ?string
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
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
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

        $projectId = is_string($decoded['project_id'] ?? null) ? trim($decoded['project_id']) : '';
        $clientEmail = is_string($decoded['client_email'] ?? null) ? trim($decoded['client_email']) : '';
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
            'project_id' => $projectId,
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
