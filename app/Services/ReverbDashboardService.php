<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ReverbDashboardService
{
    /**
     * Obtiene una fotografía completa del estado actual del servidor Laravel Reverb.
     *
     * @return array{
     *     checked_at: string,
     *     checked_at_iso: string,
     *     status: array{
     *         online: bool,
     *         api_reachable: bool,
     *         http_status: int|null,
     *         latency_ms: int|null,
     *         error: string|null,
     *         endpoint: string
     *     },
     *     metrics: array{
     *         connections: int|null,
     *         channels_count: int,
     *         total_subscriptions: int,
     *         channel_types: array{public: int, private: int, presence: int}
     *     },
     *     channels: list<array{name: string, type: string, subscription_count: int}>,
     *     config: array{
     *         broadcast_driver: string,
     *         driver_is_reverb: bool,
     *         app_id: string,
     *         app_key_masked: string,
     *         credentials_configured: bool,
     *         host: string,
     *         port: int,
     *         scheme: string,
     *         use_tls: bool,
     *         server_host: string,
     *         server_port: int,
     *         server_path: string,
     *         ping_interval: int,
     *         activity_timeout: int,
     *         max_connections: int|null,
     *         max_message_size: int,
     *         scaling_enabled: bool,
     *         scaling_driver: string,
     *         scaling_channel: string
     *     }
     * }
     */
    public function getSnapshot(): array
    {
        $config = $this->getSafeConfig();
        $baseUrl = $this->resolveBaseUrl($config);
        $pathPrefix = $this->normalizePathPrefix($config['server_path']);

        $health = $this->checkHealth($baseUrl, $pathPrefix);

        $connections = null;
        $channels = [];
        $apiReachable = false;
        $apiError = $health['error'];

        if ($health['online'] && $config['credentials_configured']) {
            $appId = $config['app_id'];
            $appKey = $this->configString('reverb.apps.apps.0.key');
            $appSecret = $this->configString('reverb.apps.apps.0.secret');

            $connResult = $this->signedGet(
                $baseUrl,
                "{$pathPrefix}/apps/{$appId}/connections",
                $appKey,
                $appSecret
            );

            if ($connResult['ok'] && is_array($connResult['data'])) {
                $apiReachable = true;
                $rawConnections = $connResult['data']['connections'] ?? 0;
                $connections = is_numeric($rawConnections) ? (int) $rawConnections : 0;
            } elseif ($connResult['error'] !== null) {
                $apiError = $connResult['error'];
            }

            $channelsResult = $this->signedGet(
                $baseUrl,
                "{$pathPrefix}/apps/{$appId}/channels",
                $appKey,
                $appSecret,
                ['info' => 'subscription_count']
            );

            if ($channelsResult['ok'] && is_array($channelsResult['data'])) {
                $apiReachable = true;
                $rawChannels = $channelsResult['data']['channels'] ?? [];
                if (is_array($rawChannels)) {
                    $channels = $this->parseChannels($rawChannels);
                }
            } elseif ($apiError === null && $channelsResult['error'] !== null) {
                $apiError = $channelsResult['error'];
            }
        } elseif ($health['online']) {
            $apiError = 'Credenciales REVERB_APP_ID / REVERB_APP_KEY / REVERB_APP_SECRET incompletas.';
        }

        $channelTypes = ['public' => 0, 'private' => 0, 'presence' => 0];
        $totalSubscriptions = 0;

        foreach ($channels as $ch) {
            $totalSubscriptions += $ch['subscription_count'];
            if (isset($channelTypes[$ch['type']])) {
                $channelTypes[$ch['type']]++;
            }
        }

        $now = now();

        return [
            'checked_at' => $now->format('d/m/Y H:i:s'),
            'checked_at_iso' => $now->toIso8601String(),
            'status' => [
                'online' => $health['online'],
                'api_reachable' => $apiReachable,
                'http_status' => $health['http_status'],
                'latency_ms' => $health['latency_ms'],
                'error' => $apiError,
                'endpoint' => "{$baseUrl}{$pathPrefix}",
            ],
            'metrics' => [
                'connections' => $connections,
                'channels_count' => count($channels),
                'total_subscriptions' => $totalSubscriptions,
                'channel_types' => $channelTypes,
            ],
            'channels' => $channels,
            'config' => $config,
        ];
    }

    /**
     * Obtiene el estado detallado en tiempo real de un canal específico en Reverb.
     *
     * @return array{
     *     checked_at: string,
     *     name: string,
     *     type: string,
     *     occupied: bool,
     *     subscription_count: int,
     *     user_count: int|null,
     *     users: list<array{id: string, nombre: string|null, usuario: string|null}>,
     *     owner: array{id: int, usuario: string, nombre: string, correo: string}|null,
     *     error: string|null
     * }
     */
    public function getChannelDetails(string $channelName): array
    {
        $config = $this->getSafeConfig();
        $baseUrl = $this->resolveBaseUrl($config);
        $pathPrefix = $this->normalizePathPrefix($config['server_path']);

        $type = 'public';
        if (str_starts_with($channelName, 'presence-')) {
            $type = 'presence';
        } elseif (str_starts_with($channelName, 'private-')) {
            $type = 'private';
        }

        $owner = $this->resolveChannelOwner($channelName);

        if (! $config['credentials_configured']) {
            return [
                'checked_at' => now()->format('H:i:s'),
                'name' => $channelName,
                'type' => $type,
                'occupied' => false,
                'subscription_count' => 0,
                'user_count' => null,
                'users' => [],
                'owner' => $owner,
                'error' => 'Credenciales de Reverb no configuradas.',
            ];
        }

        $appId = $config['app_id'];
        $appKey = $this->configString('reverb.apps.apps.0.key');
        $appSecret = $this->configString('reverb.apps.apps.0.secret');

        $infoParams = $type === 'presence' ? 'subscription_count,user_count' : 'subscription_count';
        $encodedChannel = rawurlencode($channelName);

        $channelResult = $this->signedGet(
            $baseUrl,
            "{$pathPrefix}/apps/{$appId}/channels/{$encodedChannel}",
            $appKey,
            $appSecret,
            ['info' => $infoParams]
        );

        $occupied = false;
        $subscriptionCount = 0;
        $userCount = null;
        $users = [];
        $error = $channelResult['error'];

        if ($channelResult['ok'] && is_array($channelResult['data'])) {
            $occupied = (bool) ($channelResult['data']['occupied'] ?? false);
            $rawSub = $channelResult['data']['subscription_count'] ?? 0;
            $subscriptionCount = is_numeric($rawSub) ? (int) $rawSub : 0;

            if (isset($channelResult['data']['user_count']) && is_numeric($channelResult['data']['user_count'])) {
                $userCount = (int) $channelResult['data']['user_count'];
            }
        }

        if ($type === 'presence' && $occupied) {
            $usersResult = $this->signedGet(
                $baseUrl,
                "{$pathPrefix}/apps/{$appId}/channels/{$encodedChannel}/users",
                $appKey,
                $appSecret
            );

            if ($usersResult['ok'] && is_array($usersResult['data'])) {
                $rawUsers = $usersResult['data']['users'] ?? [];
                if (is_array($rawUsers)) {
                    $users = $this->resolvePresenceUsers($rawUsers);
                }
            }
        }

        return [
            'checked_at' => now()->format('H:i:s'),
            'name' => $channelName,
            'type' => $type,
            'occupied' => $occupied,
            'subscription_count' => $subscriptionCount,
            'user_count' => $userCount,
            'users' => $users,
            'owner' => $owner,
            'error' => $error,
        ];
    }

    /**
     * Emite la señal de reinicio limpio a las instancias de Laravel Reverb.
     *
     * Replica exactamente lo que hace `php artisan reverb:restart` (escribir la
     * marca de tiempo en la clave de caché `laravel:reverb:restart`), evitando
     * `Artisan::call('reverb:restart')` porque `ReverbServerProvider` solo
     * registra los comandos de Reverb cuando `app->runningInConsole()` es true.
     * Supervisor (`autorestart=true`) levanta automáticamente el proceso tras
     * el cierre limpio (ciclo de verificación de ~5 s en `reverb:start`).
     *
     * @return array{ok: bool, message: string, output: string}
     */
    public function restartServer(): array
    {
        try {
            $timestamp = now()->getTimestamp();

            Cache::forever('laravel:reverb:restart', $timestamp);

            return [
                'ok' => true,
                'message' => 'Señal de reinicio enviada correctamente a Laravel Reverb. Supervisor reiniciará el proceso en unos segundos.',
                'output' => 'Broadcasting Reverb restart signal ('.$timestamp.').',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'No se pudo emitir la señal de reinicio: '.$e->getMessage(),
                'output' => '',
            ];
        }
    }

    /**
     * Obtiene los parámetros seguros de configuración de Reverb (sin exponer secretos).
     *
     * @return array{
     *     broadcast_driver: string,
     *     driver_is_reverb: bool,
     *     app_id: string,
     *     app_key_masked: string,
     *     credentials_configured: bool,
     *     host: string,
     *     port: int,
     *     scheme: string,
     *     use_tls: bool,
     *     server_host: string,
     *     server_port: int,
     *     server_path: string,
     *     ping_interval: int,
     *     activity_timeout: int,
     *     max_connections: int|null,
     *     max_message_size: int,
     *     scaling_enabled: bool,
     *     scaling_driver: string,
     *     scaling_channel: string
     * }
     */
    private function getSafeConfig(): array
    {
        $broadcastDriver = $this->configString('broadcasting.default', 'null');
        $appId = $this->configString('reverb.apps.apps.0.app_id');
        $appKey = $this->configString('reverb.apps.apps.0.key');
        $appSecret = $this->configString('reverb.apps.apps.0.secret');

        $host = $this->configString('reverb.apps.apps.0.options.host');
        $serverHost = $this->configString('reverb.servers.reverb.host', '0.0.0.0');
        $serverPort = $this->configInt('reverb.servers.reverb.port', 8080);
        $port = $this->configInt('reverb.apps.apps.0.options.port', $serverPort);
        $scheme = strtolower($this->configString('reverb.apps.apps.0.options.scheme', 'http'));
        $useTls = $this->configBool('reverb.apps.apps.0.options.useTLS', $scheme === 'https');

        return [
            'broadcast_driver' => $broadcastDriver,
            'driver_is_reverb' => $broadcastDriver === 'reverb',
            'app_id' => $appId,
            'app_key_masked' => $this->maskKey($appKey),
            'credentials_configured' => $appId !== '' && $appKey !== '' && $appSecret !== '',
            'host' => $host !== '' ? $host : '127.0.0.1',
            'port' => $port,
            'scheme' => $scheme !== '' ? $scheme : 'http',
            'use_tls' => $useTls,
            'server_host' => $serverHost,
            'server_port' => $serverPort,
            'server_path' => $this->configString('reverb.servers.reverb.path'),
            'ping_interval' => $this->configInt('reverb.apps.apps.0.ping_interval', 60),
            'activity_timeout' => $this->configInt('reverb.apps.apps.0.activity_timeout', 30),
            'max_connections' => $this->configNullableInt('reverb.apps.apps.0.max_connections'),
            'max_message_size' => $this->configInt('reverb.apps.apps.0.max_message_size', 10000),
            'scaling_enabled' => $this->configBool('reverb.servers.reverb.scaling.enabled', false),
            'scaling_driver' => $this->configString('reverb.servers.reverb.scaling.driver', 'redis'),
            'scaling_channel' => $this->configString('reverb.servers.reverb.scaling.channel', 'reverb'),
        ];
    }

    /**
     * @param  array{scheme: string, host: string, port: int, server_port: int}  $config
     */
    private function resolveBaseUrl(array $config): string
    {
        $scheme = $config['scheme'] === 'https' ? 'https' : 'http';
        $host = $config['host'];
        if ($host === '' || $host === '0.0.0.0') {
            $host = '127.0.0.1';
        }
        $port = $config['port'] > 0 ? $config['port'] : $config['server_port'];

        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);

        return $isDefaultPort
            ? "{$scheme}://{$host}"
            : "{$scheme}://{$host}:{$port}";
    }

    private function normalizePathPrefix(string $path): string
    {
        $trimmed = trim($path, '/');

        return $trimmed === '' ? '' : '/'.$trimmed;
    }

    /**
     * Consulta el endpoint nativo /up del servidor Reverb.
     *
     * @return array{online: bool, http_status: int|null, latency_ms: int|null, error: string|null}
     */
    private function checkHealth(string $baseUrl, string $pathPrefix): array
    {
        $url = "{$baseUrl}{$pathPrefix}/up";
        $start = microtime(true);

        try {
            $response = Http::timeout(3)
                ->connectTimeout(2)
                ->acceptJson()
                ->get($url);

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->successful()) {
                return [
                    'online' => true,
                    'http_status' => $response->status(),
                    'latency_ms' => $latencyMs,
                    'error' => null,
                ];
            }

            return [
                'online' => false,
                'http_status' => $response->status(),
                'latency_ms' => $latencyMs,
                'error' => "Reverb respondió con HTTP {$response->status()} en /up.",
            ];
        } catch (\Throwable $e) {
            return [
                'online' => false,
                'http_status' => null,
                'latency_ms' => null,
                'error' => 'No se pudo conectar con el servidor Reverb ('.$e->getMessage().').',
            ];
        }
    }

    /**
     * Realiza una petición GET firmada (HMAC-SHA256 protocolo Pusher) contra la API HTTP de Reverb.
     *
     * @param  array<string, string>  $extraQuery
     * @return array{ok: bool, data: array<string, mixed>|null, error: string|null}
     */
    private function signedGet(
        string $baseUrl,
        string $path,
        string $appKey,
        string $appSecret,
        array $extraQuery = []
    ): array {
        $params = array_merge([
            'auth_key' => $appKey,
            'auth_timestamp' => (string) time(),
            'auth_version' => '1.0',
        ], $extraQuery);

        ksort($params);

        $queryParts = [];
        foreach ($params as $key => $value) {
            $queryParts[] = "{$key}={$value}";
        }

        $stringToSign = implode("\n", [
            'GET',
            $path,
            implode('&', $queryParts),
        ]);

        $params['auth_signature'] = hash_hmac('sha256', $stringToSign, $appSecret);

        try {
            /** @var Response $response */
            $response = Http::timeout(3)
                ->connectTimeout(2)
                ->acceptJson()
                ->get("{$baseUrl}{$path}", $params);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'data' => null,
                    'error' => "La API de Reverb respondió HTTP {$response->status()} en {$path}.",
                ];
            }

            $decoded = $response->json();

            return [
                'ok' => true,
                'data' => is_array($decoded) ? $decoded : [],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'data' => null,
                'error' => 'Error al consultar la API de Reverb: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Normaliza la respuesta de /apps/{appId}/channels.
     *
     * @param  array<mixed, mixed>  $rawChannels
     * @return list<array{name: string, type: string, subscription_count: int}>
     */
    private function parseChannels(array $rawChannels): array
    {
        $channels = [];

        foreach ($rawChannels as $name => $meta) {
            $channelName = (string) $name;
            $subCount = 0;

            if (is_array($meta) && isset($meta['subscription_count']) && is_numeric($meta['subscription_count'])) {
                $subCount = (int) $meta['subscription_count'];
            }

            $type = 'public';
            if (str_starts_with($channelName, 'presence-')) {
                $type = 'presence';
            } elseif (str_starts_with($channelName, 'private-')) {
                $type = 'private';
            }

            $channels[] = [
                'name' => $channelName,
                'type' => $type,
                'subscription_count' => $subCount,
            ];
        }

        usort($channels, static function (array $a, array $b): int {
            if ($a['subscription_count'] !== $b['subscription_count']) {
                return $b['subscription_count'] <=> $a['subscription_count'];
            }

            return strcmp($a['name'], $b['name']);
        });

        return $channels;
    }

    private function maskKey(string $key): string
    {
        if ($key === '') {
            return 'No configurada';
        }

        $len = strlen($key);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($key, 0, 4).str_repeat('•', max(4, $len - 8)).substr($key, -4);
    }

    /**
     * Resuelve el usuario propietario si el canal sigue el patrón private-{app}.user.{id} o private-user.{id}.
     *
     * @return array{id: int, usuario: string, nombre: string, correo: string}|null
     */
    private function resolveChannelOwner(string $channelName): ?array
    {
        if (preg_match('/^private-(?:[a-zA-Z0-9_-]+\.)?user\.(\d+)$/', $channelName, $matches) !== 1) {
            return null;
        }

        $userId = (int) $matches[1];
        $user = Usuario::query()->find($userId);

        if (! $user instanceof Usuario) {
            return null;
        }

        $nombre = trim($user->nombres.' '.$user->apellido_paterno.' '.$user->apellido_materno);

        return [
            'id' => (int) $user->id,
            'usuario' => (string) $user->usuario,
            'nombre' => $nombre !== '' ? $nombre : (string) $user->usuario,
            'correo' => (string) $user->correo,
        ];
    }

    /**
     * Normaliza y enriquece la lista de usuarios devuelta por un canal de presencia.
     *
     * @param  array<mixed, mixed>  $rawUsers
     * @return list<array{id: string, nombre: string|null, usuario: string|null}>
     */
    private function resolvePresenceUsers(array $rawUsers): array
    {
        $ids = [];
        $numericIds = [];

        foreach ($rawUsers as $entry) {
            if (is_array($entry) && isset($entry['id']) && (is_string($entry['id']) || is_int($entry['id']))) {
                $idStr = (string) $entry['id'];
                $ids[] = $idStr;
                if (ctype_digit($idStr)) {
                    $numericIds[] = (int) $idStr;
                }
            }
        }

        /** @var array<int, Usuario> $usersById */
        $usersById = [];
        if ($numericIds !== []) {
            foreach (Usuario::query()->whereIn('id', array_values(array_unique($numericIds)))->get() as $usr) {
                $usersById[(int) $usr->id] = $usr;
            }
        }

        $result = [];
        foreach ($ids as $idStr) {
            $usr = ctype_digit($idStr) ? ($usersById[(int) $idStr] ?? null) : null;
            $result[] = [
                'id' => $idStr,
                'nombre' => $usr instanceof Usuario ? trim($usr->nombres.' '.$usr->apellido_paterno) : null,
                'usuario' => $usr instanceof Usuario ? (string) $usr->usuario : null,
            ];
        }

        return $result;
    }

    private function configString(string $key, string $default = ''): string
    {
        $value = config($key);

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function configInt(string $key, int $default = 0): int
    {
        $value = config($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    private function configNullableInt(string $key): ?int
    {
        $value = config($key);

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function configBool(string $key, bool $default = false): bool
    {
        $value = config($key);

        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        return $default;
    }
}
