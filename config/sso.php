<?php

return [
    'mode'             => env('AUTH_MODE', 'local'),
    'organigrama_sync' => filter_var(env('SSO_ORGANIGRAMA_SYNC', false), FILTER_VALIDATE_BOOL),
    'base_url'         => env('SSO_BASE_URL'),
    'app_key'          => env('SSO_APP_KEY'),
    'api_secret'       => env('SSO_API_SECRET'),
    'webhook_secret'   => env('SSO_WEBHOOK_SECRET'),
    'redirect_uri'     => env('SSO_REDIRECT_URI'),
    'jwt_public_key'   => env('SSO_JWT_PUBLIC_KEY'),
    'pkce_enabled'     => filter_var(env('SSO_PKCE_ENABLED', true), FILTER_VALIDATE_BOOL),
    'refresh_enabled'  => filter_var(env('SSO_REFRESH_ENABLED', true), FILTER_VALIDATE_BOOL),
    'scopes'           => env('SSO_SCOPES', 'openid profile email'),
    'jwks_uri'         => env('SSO_JWKS_URI'),
    'end_session_path' => env('SSO_END_SESSION_PATH', '/sso/signout'),
    'redis_keys' => [
        'revoked'   => 'sso:revoked:',
        'block'     => 'sso:block:',
        'blacklist' => 'sso:blacklist:',
    ],
];
