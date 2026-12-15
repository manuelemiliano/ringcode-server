<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Cola de Procesamiento Asíncrono (Horizon)
    |--------------------------------------------------------------------------
    */
    'queue' => env('AUDIT_QUEUE', 'auditoria'),

    /*
    |--------------------------------------------------------------------------
    | Captura de Cambios Antes / Después (Diff)
    |--------------------------------------------------------------------------
    */
    'diff' => [
        'ignored_attributes' => [
            'updated_at',
            'created_at',
            'remember_token',
        ],
        'excluded_secrets' => [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'access_token',
            'refresh_token',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites de Sanitización Profunda (Protección contra DoS)
    |--------------------------------------------------------------------------
    */
    'sanitizer' => [
        'max_depth' => (int) env('AUDIT_SANITIZER_MAX_DEPTH', 12),
        'max_json_bytes' => (int) env('AUDIT_SANITIZER_MAX_JSON_BYTES', 65536),
        'mandatory_secrets' => [
            'password',
            'password_confirmation',
            'current_password',
            'new_password',
            '_token',
            '_method',
            'secret',
            'client_secret',
            'api_secret',
            'private_key',
            'passphrase',
            'llave_privada',
            'key_file',
            'key_base64',
            'key_pem',
            'contrasena_llave',
            'password_llave',
            'tsa_password',
            'ca_api_token',
            'cvv',
            'cvc',
            'pin',
        ],
        'sensitive_headers' => [
            'authorization',
            'proxy-authorization',
            'cookie',
            'set-cookie',
            'x-api-key',
            'x-auth-token',
            'x-csrf-token',
            'x-xsrf-token',
            'x-sso-secret',
            'x-webhook-signature',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Caché de Políticas de Auditoría
    |--------------------------------------------------------------------------
    |
    | En producción usa Redis con soporte nativo para Cache::tags(['audit_policies']).
    | Si AUDIT_CACHE_STORE es null, utiliza el store por defecto de la aplicación.
    |
    */
    'cache' => [
        'store' => env('AUDIT_CACHE_STORE'),
        'tag' => 'audit_policies',
        'ttl' => (int) env('AUDIT_POLICY_CACHE_TTL', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de MongoDB para Auditoría
    |--------------------------------------------------------------------------
    */
    'mongodb' => [
        'connection' => env('AUDIT_MONGO_CONNECTION', 'mongodb'),
        'prune_connection' => env('AUDIT_MONGO_PRUNE_CONNECTION', env('AUDIT_MONGO_CONNECTION', 'mongodb')),
        'collection' => env('AUDIT_MONGO_COLLECTION', 'audit_logs'),
        'run_migrations_in_testing' => filter_var(env('AUDIT_MONGO_MIGRATE_IN_TESTING', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trazabilidad Transversal (Correlation ID)
    |--------------------------------------------------------------------------
    */
    'correlation' => [
        'header' => env('AUDIT_CORRELATION_HEADER', 'X-Correlation-Id'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Integridad Criptográfica Encadenada (HMAC-SHA256)
    |--------------------------------------------------------------------------
    */
    'integrity' => [
        'enabled' => filter_var(env('AUDIT_INTEGRITY_ENABLED', true), FILTER_VALIDATE_BOOL),
        'algorithm' => 'HMAC-SHA256',
        'hmac_key' => env('AUDIT_HMAC_KEY'),
        'lock_seconds' => (int) env('AUDIT_INTEGRITY_LOCK_SECONDS', 5),
        'lock_wait_seconds' => (int) env('AUDIT_INTEGRITY_LOCK_WAIT_SECONDS', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Respaldo Cifrado en Disco (Fallback ante caída de MongoDB)
    |--------------------------------------------------------------------------
    */
    'fallback' => [
        'enabled' => filter_var(env('AUDIT_FALLBACK_ENABLED', true), FILTER_VALIDATE_BOOL),
        'path' => env('AUDIT_FALLBACK_PATH', storage_path('app/private/audit-fallback')),
        'log_channel' => env('AUDIT_FALLBACK_LOG_CHANNEL', 'single'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Valores por Defecto de Política Global
    |--------------------------------------------------------------------------
    |
    | Respaldo determinista cuando no existe política específica ni clave
    | configurada en la tabla configuracion_sistema.
    |
    */
    'defaults' => [
        'enabled' => true,
        'capture_mode' => 'payload_filtered',
        'sampling_rate' => 100,
        'retention_days' => 1825,
        'denylist' => [
            'password',
            'password_confirmation',
            'current_password',
            '_token',
            '_method',
            'secret',
            'token',
            'access_token',
            'refresh_token',
            'authorization',
            'api_key',
        ],
    ],
];
