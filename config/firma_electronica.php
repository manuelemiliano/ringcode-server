<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Estado y Motor Criptográfico por Defecto
    |--------------------------------------------------------------------------
    */
    'enabled' => env('FIRMA_ELECTRONICA_ENABLED', true),
    'default' => env('FIRMA_ELECTRONICA_DRIVER', 'openssl_efirma'),

    /*
    |--------------------------------------------------------------------------
    | Políticas de Validación, Identidad, Revocación (CA) y Sellado (TSA)
    |--------------------------------------------------------------------------
    */
    'policies' => [
        'require_rfc_match' => env('FIRMA_ELECTRONICA_REQUIRE_RFC_MATCH', true),
        'require_curp_match' => env('FIRMA_ELECTRONICA_REQUIRE_CURP_MATCH', false),
        'verify_ca_chain' => env('FIRMA_ELECTRONICA_VERIFY_CA_CHAIN', false),
        'ca_bundle_path' => env('FIRMA_ELECTRONICA_CA_BUNDLE_PATH'),
        'certificado_alerta_vencimiento_dias' => (int) env('FIRMA_ELECTRONICA_ALERTA_VENCIMIENTO_DIAS', 30),

        'revocation' => [
            'enabled' => env('FIRMA_ELECTRONICA_REVOCATION_ENABLED', false),
            'driver' => env('FIRMA_ELECTRONICA_REVOCATION_DRIVER'), // null | 'http_ocsp_crl'
            'ocsp_url' => env('FIRMA_ELECTRONICA_OCSP_URL'),
            'crl_url' => env('FIRMA_ELECTRONICA_CRL_URL'),
            'ca_api_token' => env('FIRMA_ELECTRONICA_CA_API_TOKEN'),
            'fail_open' => env('FIRMA_ELECTRONICA_REVOCATION_FAIL_OPEN', false),
            'timeout_seconds' => (int) env('FIRMA_ELECTRONICA_REVOCATION_TIMEOUT', 10),
            'cache_ttl_seconds' => (int) env('FIRMA_ELECTRONICA_REVOCATION_CACHE_TTL', 3600),
            'cache_store' => env('FIRMA_ELECTRONICA_REVOCATION_CACHE_STORE'),
        ],

        'timestamp' => [
            'enabled' => env('FIRMA_ELECTRONICA_TIMESTAMP_ENABLED', false),
            'required' => env('FIRMA_ELECTRONICA_TIMESTAMP_REQUIRED', false),
            'driver' => env('FIRMA_ELECTRONICA_TIMESTAMP_DRIVER'), // null | 'rfc3161_http'
            'tsa_url' => env('FIRMA_ELECTRONICA_TSA_URL'),
            'tsa_username' => env('FIRMA_ELECTRONICA_TSA_USERNAME'),
            'tsa_password' => env('FIRMA_ELECTRONICA_TSA_PASSWORD'),
            'timeout_seconds' => (int) env('FIRMA_ELECTRONICA_TSA_TIMEOUT', 15),
        ],

        'allowed_algorithms' => ['SHA-256', 'SHA-384', 'SHA-512'],
        'default_algorithm' => env('FIRMA_ELECTRONICA_DEFAULT_ALGORITHM', 'SHA-256'),
        'allow_server_side_mode' => env('FIRMA_ELECTRONICA_ALLOW_SERVER_MODE', true),
        'allow_client_side_mode' => env('FIRMA_ELECTRONICA_ALLOW_CLIENT_MODE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Almacenamiento Privado en MinIO / S3
    |--------------------------------------------------------------------------
    |
    | Jamás se almacenan llaves privadas (.key) ni contraseñas. Solo certificados
    | públicos (.cer), bundles CA (.pem) y constancias de tiempo (.tst) con
    | visibilidad privada e integridad SHA-256.
    |
    */
    'storage' => [
        'disk' => env('FIRMA_ELECTRONICA_DISK', 's3'),
        'base_dir' => env('FIRMA_ELECTRONICA_STORAGE_DIR', 'firma-electronica'),
        'max_cert_size_kb' => (int) env('FIRMA_ELECTRONICA_MAX_CERT_SIZE_KB', 512),
        'max_ca_bundle_size_kb' => (int) env('FIRMA_ELECTRONICA_MAX_CA_BUNDLE_SIZE_KB', 2048),
        'store_user_certificates' => env('FIRMA_ELECTRONICA_STORE_USER_CERTS', true),
        'store_timestamp_tokens' => env('FIRMA_ELECTRONICA_STORE_TST', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rutas del Módulo
    |--------------------------------------------------------------------------
    */
    'routes' => [
        'enabled' => env('FIRMA_ELECTRONICA_ROUTES_ENABLED', true),
        'prefix' => env('FIRMA_ELECTRONICA_ROUTES_PREFIX', 'firma-electronica'),
        'middleware' => ['web', 'auth', 'no-cache', 'auditar', 'check.session'],
    ],
];
