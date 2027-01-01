<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | URLs Públicas, Rol por Defecto y App Móvil
    |--------------------------------------------------------------------------
    */
    'android_app_url' => env('RINGCODE_ANDROID_APP_URL', ''),
    'public_qr_prefix' => env('RINGCODE_PUBLIC_QR_PREFIX', 'q'),
    'default_app_role' => env('RINGCODE_DEFAULT_APP_ROLE', 'Usuario RingCode'),

    /*
    |--------------------------------------------------------------------------
    | Configuración Pública de Reverb para Clientes Externos (Web / Móvil)
    |--------------------------------------------------------------------------
    */
    'reverb_public' => [
        'key' => env('VITE_REVERB_APP_KEY', env('REVERB_APP_KEY', '')),
        'host' => env('VITE_REVERB_HOST', ''),
        'port' => env('VITE_REVERB_PORT'),
        'scheme' => env('VITE_REVERB_SCHEME', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | TTLs en Redis / Cache (segundos)
    |--------------------------------------------------------------------------
    */
    'ttl' => [
        'email_verification_seconds' => (int) env('RINGCODE_EMAIL_VERIFICATION_TTL', 900),
        'password_reset_seconds' => (int) env('RINGCODE_PASSWORD_RESET_TTL', 900),
        'invite_code_seconds' => (int) env('RINGCODE_INVITE_CODE_TTL', 900),
        'visitor_token_seconds' => (int) env('RINGCODE_VISITOR_TOKEN_TTL', 7200),
        'call_answer_lock_seconds' => (int) env('RINGCODE_CALL_ANSWER_LOCK_TTL', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Geovalla (Geofencing)
    |--------------------------------------------------------------------------
    */
    'geofence' => [
        'min_radius_meters' => (int) env('RINGCODE_GEOFENCE_MIN_RADIUS', 10),
        'max_radius_meters' => (int) env('RINGCODE_GEOFENCE_MAX_RADIUS', 5000),
        'default_radius_meters' => (int) env('RINGCODE_GEOFENCE_DEFAULT_RADIUS', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Snapshots Temporales de Visitantes
    |--------------------------------------------------------------------------
    */
    'snapshots' => [
        'disk' => env('RINGCODE_SNAPSHOT_DISK', 'local'),
        'directory' => 'ringcode/snapshots',
        'max_size_kb' => (int) env('RINGCODE_SNAPSHOT_MAX_KB', 5120),
        'retention_hours' => (int) env('RINGCODE_SNAPSHOT_RETENTION_HOURS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (FCM HTTP v1 API)
    |--------------------------------------------------------------------------
    */
    'fcm' => [
        'enabled' => (bool) env('FCM_ENABLED', false),
        'project_id' => env('FCM_PROJECT_ID', ''),
        'credentials_path' => env('FCM_CREDENTIALS_PATH', ''),
        'credentials_json' => env('FCM_CREDENTIALS_JSON', ''),
        'access_token' => env('FCM_STATIC_ACCESS_TOKEN', ''),
        'endpoint_template' => env(
            'FCM_ENDPOINT_TEMPLATE',
            'https://fcm.googleapis.com/v1/projects/{project_id}/messages:send'
        ),
        'token_uri' => env('FCM_OAUTH_TOKEN_URI', 'https://oauth2.googleapis.com/token'),
        'timeout' => (int) env('FCM_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Servidores STUN / TURN (Coturn con static-auth-secret)
    |--------------------------------------------------------------------------
    */
    'turn' => [
        'stun_urls' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('COTURN_STUN_URLS', 'stun:stun.l.google.com:19302'))
        ))),
        'turn_urls' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('COTURN_TURN_URLS', ''))
        ))),
        'static_auth_secret' => env('COTURN_STATIC_AUTH_SECRET', ''),
        'ttl_seconds' => (int) env('COTURN_CREDENTIAL_TTL', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting (peticiones por minuto)
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'auth_email_per_minute' => (int) env('RINGCODE_RATE_LIMIT_AUTH_EMAIL', 5),
        'public_per_minute' => (int) env('RINGCODE_RATE_LIMIT_PUBLIC', 60),
        'public_call_initiate_per_minute' => (int) env('RINGCODE_RATE_LIMIT_CALL_INITIATE', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Identificación Híbrida y Bloqueo de Visitantes
    |--------------------------------------------------------------------------
    */
    'visitor_blocking' => [
        'cookie_name' => env('RINGCODE_VISITOR_COOKIE_NAME', 'ringcode_visitor_id'),
        'cookie_ttl_minutes' => (int) env('RINGCODE_VISITOR_COOKIE_TTL_MINUTES', 525600),
        'fingerprint_ttl_days' => env('RINGCODE_BLOCK_FINGERPRINT_TTL_DAYS', 30),
        'blocked_subnet_max_attempts' => (int) env('RINGCODE_BLOCKED_SUBNET_MAX_ATTEMPTS', 2),
        'blocked_subnet_decay_minutes' => (int) env('RINGCODE_BLOCKED_SUBNET_DECAY_MINUTES', 15),
        'default_blocked_message' => env(
            'RINGCODE_VISITOR_BLOCKED_MESSAGE',
            'No es posible realizar llamadas a este timbre desde este dispositivo.'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Seguridad HTTP (HSTS)
    |--------------------------------------------------------------------------
    | En entornos locales con certificados autofirmados puede desactivarse
    | (SECURITY_HSTS_ENABLED=false) para que Chrome permita continuar tras la
    | advertencia del certificado.
    */
    'security' => [
        'hsts_enabled' => filter_var(env('SECURITY_HSTS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Proxies de Confianza (Cloudflare Tunnel / Nginx / Load Balancer)
    |--------------------------------------------------------------------------
    */
    'http' => [
        'trusted_proxies' => env('TRUST_PROXIES'),
        'trusted_proxy_headers' => env('TRUST_PROXY_HEADERS', 'all'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Supervisores de Horizon para RingCode
    |--------------------------------------------------------------------------
    */
    'horizon' => [
        'supervisors' => [
            'production' => [
                'ringcode-high-supervisor' => [
                    'connection' => 'redis',
                    'queue' => ['high'],
                    'balance' => 'auto',
                    'minProcesses' => 2,
                    'maxProcesses' => 10,
                    'balanceMaxShift' => 2,
                    'balanceCooldown' => 1,
                    'timeout' => 15,
                    'tries' => 3,
                    'memory' => 128,
                ],
                'ringcode-low-supervisor' => [
                    'connection' => 'redis',
                    'queue' => ['low'],
                    'balance' => 'simple',
                    'minProcesses' => 1,
                    'maxProcesses' => 2,
                    'timeout' => 120,
                    'tries' => 2,
                    'memory' => 128,
                ],
            ],
            'local' => [
                'ringcode-high-supervisor' => [
                    'connection' => 'redis',
                    'queue' => ['high'],
                    'balance' => 'auto',
                    'minProcesses' => 1,
                    'maxProcesses' => 3,
                    'timeout' => 15,
                    'tries' => 3,
                ],
                'ringcode-low-supervisor' => [
                    'connection' => 'redis',
                    'queue' => ['low'],
                    'balance' => 'simple',
                    'minProcesses' => 1,
                    'maxProcesses' => 1,
                    'timeout' => 120,
                    'tries' => 2,
                ],
            ],
        ],
    ],

];
