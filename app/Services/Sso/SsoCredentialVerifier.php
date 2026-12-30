<?php

declare(strict_types=1);

namespace App\Services\Sso;

use App\Contracts\Auth\CredentialVerifier;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

class SsoCredentialVerifier implements CredentialVerifier
{
    /**
     * @return array{verified: bool, error: string|null, delegated: bool}
     */
    public function verify(Usuario $actor, string $password, string $action): array
    {
        if (config('sso.mode') === 'remote' && (bool) $actor->sso_managed === true) {
            return $this->verifyRemote($actor, $password, $action);
        }

        $ok = Hash::check($password, $actor->password);

        return [
            'verified' => $ok,
            'error' => $ok ? null : 'invalid_credentials',
            'delegated' => false,
        ];
    }

    /**
     * @return array{verified: bool, error: string|null, delegated: bool}
     */
    private function verifyRemote(Usuario $actor, string $password, string $action): array
    {
        $rawBaseUrl = config('sso.base_url');
        $baseUrl = is_string($rawBaseUrl) ? rtrim(trim($rawBaseUrl), '/') : '';

        if ($baseUrl === '') {
            return [
                'verified' => false,
                'error' => 'sso_unavailable',
                'delegated' => true,
            ];
        }

        $rawAppKey = config('sso.app_key');
        $appKey = is_string($rawAppKey) ? $rawAppKey : '';

        $rawApiSecret = config('sso.api_secret');
        $apiSecret = is_string($rawApiSecret) ? $rawApiSecret : '';

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'X-SSO-App-Key' => $appKey,
                    'X-SSO-Api-Secret' => $apiSecret,
                ])
                ->post($baseUrl . '/sso/server/auth/verify-password', [
                    'user_uuid' => (string) ($actor->uuid ?? ''),
                    'password' => $password,
                    'action' => $action,
                ]);
        } catch (\Throwable) {
            return [
                'verified' => false,
                'error' => 'sso_unavailable',
                'delegated' => true,
            ];
        }

        $status = $response->status();

        if ($status === 200) {
            $json = $response->json();
            if (is_array($json) && ($json['verified'] ?? false) === true) {
                return [
                    'verified' => true,
                    'error' => null,
                    'delegated' => true,
                ];
            }

            return [
                'verified' => false,
                'error' => 'invalid_credentials',
                'delegated' => true,
            ];
        }

        if ($status === 423) {
            return [
                'verified' => false,
                'error' => 'account_blocked',
                'delegated' => true,
            ];
        }

        if ($status === 422) {
            return [
                'verified' => false,
                'error' => 'invalid_credentials',
                'delegated' => true,
            ];
        }

        return [
            'verified' => false,
            'error' => 'sso_unavailable',
            'delegated' => true,
        ];
    }
}
