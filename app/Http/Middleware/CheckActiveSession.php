<?php

namespace App\Http\Middleware;

use App\Models\Login as LoginModel;
use App\Models\SsoSession;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CheckActiveSession
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // No bloquear rutas públicas, callback, webhooks ni logout del flujo de autenticación/SSO
        if (
            $request->routeIs('login', 'login.post', 'logout', 'sso.*')
            || $request->is('auth/sso/*', 'sso/*')
        ) {
            return $next($request);
        }

        // Solo verificamos si el usuario está logueado
        if (! Auth::check()) {
            return $next($request);
        }

        // En modo SSO remoto, validamos la sesión activa contra sso_sessions
        if (config('sso.mode') === 'remote') {
            $ssoSessionId = $request->session()->get('sso_session_id');

            $ssoSession = (is_int($ssoSessionId) || (is_string($ssoSessionId) && $ssoSessionId !== ''))
                ? SsoSession::find($ssoSessionId)
                : null;

            if (! $ssoSession instanceof SsoSession || ! $ssoSession->activa) {
                return $this->forzarCierreDeSesion($request);
            }

            if ($ssoSession->token_expires_at === null || $ssoSession->token_expires_at->isFuture()) {
                return $next($request);
            }

            $canRefresh = (bool) config('sso.refresh_enabled', true)
                && is_string($ssoSession->refresh_token)
                && $ssoSession->refresh_token !== '';

            if ($canRefresh && $this->intentarRenovacionSilenciosa($request, $ssoSession)) {
                return $next($request);
            }

            return $this->forzarCierreDeSesion($request);
        }

        // 1. Obtenemos el ID de la sesión actual del navegador
        $currentSessionId = $request->session()->getId();

        // 2. Buscamos en nuestra tabla espejo si esta sesión sigue válida (open = 1)
        $dbSession = LoginModel::where('session_id', $currentSessionId)
            ->where('open', true)
            ->first();

        // 3. Si NO existe registro abierto, forzamos la salida
        if (! $dbSession) {
            return $this->forzarCierreDeSesion($request);
        }

        return $next($request);
    }

    private function intentarRenovacionSilenciosa(Request $request, SsoSession $ssoSession): bool
    {
        try {
            $renovado = Cache::lock("sso_refresh:{$ssoSession->id}", 10)->block(5, function () use ($request, $ssoSession): bool {
                // Double-check dentro del lock para evitar condiciones de carrera (Reuse Detection)
                $freshSession = SsoSession::find($ssoSession->id);

                if (! $freshSession instanceof SsoSession || ! $freshSession->activa) {
                    return false;
                }

                if ($freshSession->token_expires_at === null || $freshSession->token_expires_at->isFuture()) {
                    $this->sincronizarSesionDesdeModelo($request, $freshSession);

                    return true;
                }

                $refreshToken = $freshSession->refresh_token;
                if (! is_string($refreshToken) || $refreshToken === '') {
                    return false;
                }

                $rawBaseUrl = config('sso.base_url');
                $baseUrl = is_string($rawBaseUrl) ? rtrim($rawBaseUrl, '/') : '';

                $rawClientId = config('sso.app_key');
                $clientId = is_string($rawClientId) ? $rawClientId : '';

                $rawClientSecret = config('sso.api_secret');
                $clientSecret = is_string($rawClientSecret) ? $rawClientSecret : '';

                if ($baseUrl === '') {
                    $freshSession->cerrar('refresh_failed');

                    return false;
                }

                try {
                    $respuesta = Http::asForm()
                        ->timeout(10)
                        ->post($baseUrl . '/sso/token', [
                            'grant_type'    => 'refresh_token',
                            'refresh_token' => $refreshToken,
                            'client_id'     => $clientId,
                            'client_secret' => $clientSecret,
                        ]);
                } catch (\Throwable $e) {
                    Log::warning('SSO silent refresh: error de conexión con el servidor SSO.', [
                        'sso_session_id' => $freshSession->id,
                        'error'          => $e->getMessage(),
                    ]);
                    $freshSession->cerrar('refresh_failed');

                    return false;
                }

                if (! $respuesta->successful()) {
                    $freshSession->cerrar('refresh_failed');

                    return false;
                }

                $tokenData = $respuesta->json();
                $tokenArray = is_array($tokenData) ? $tokenData : [];
                $newAccessToken = isset($tokenArray['access_token']) && is_string($tokenArray['access_token'])
                    ? $tokenArray['access_token']
                    : '';

                if ($newAccessToken === '') {
                    $freshSession->cerrar('refresh_failed');

                    return false;
                }

                $newJti = $this->extraerJtiDeToken($newAccessToken) ?? (string) Str::uuid();
                $newRefreshToken = isset($tokenArray['refresh_token']) && is_string($tokenArray['refresh_token']) && $tokenArray['refresh_token'] !== ''
                    ? $tokenArray['refresh_token']
                    : $refreshToken;
                $newIdToken = isset($tokenArray['id_token']) && is_string($tokenArray['id_token']) && $tokenArray['id_token'] !== ''
                    ? $tokenArray['id_token']
                    : $freshSession->id_token;
                $rawExpiresIn = $tokenArray['expires_in'] ?? 3600;
                $expiresIn = (is_int($rawExpiresIn) || is_float($rawExpiresIn)) && $rawExpiresIn > 0
                    ? (int) $rawExpiresIn
                    : 3600;

                $freshSession->update([
                    'jti'              => $newJti,
                    'access_token'     => $newAccessToken,
                    'refresh_token'    => $newRefreshToken,
                    'id_token'         => $newIdToken,
                    'token_expires_at' => now()->addSeconds($expiresIn),
                    'last_activity_at' => now(),
                ]);

                $this->sincronizarSesionDesdeModelo($request, $freshSession);

                return true;
            });

            return $renovado === true;
        } catch (LockTimeoutException $e) {
            Log::warning('SSO silent refresh: timeout esperando lock de renovación.', [
                'sso_session_id' => $ssoSession->id,
                'error'          => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function sincronizarSesionDesdeModelo(Request $request, SsoSession $ssoSession): void
    {
        $sessionPayload = [
            'sso_access_token' => $ssoSession->access_token,
        ];

        if ($ssoSession->token_expires_at !== null) {
            $sessionPayload['sso_token_expires'] = $ssoSession->token_expires_at->toIso8601String();
        }

        if (is_string($ssoSession->id_token) && $ssoSession->id_token !== '') {
            $sessionPayload['sso_id_token'] = $ssoSession->id_token;
        }

        $request->session()->put($sessionPayload);
    }

    private function extraerJtiDeToken(string $token): ?string
    {
        $partes = explode('.', $token);
        if (count($partes) !== 3) {
            return null;
        }

        $replaced = strtr($partes[1], '-_', '+/');
        $padding = strlen($replaced) % 4;
        if ($padding > 0) {
            $replaced .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($replaced, true);
        if ($decoded === false) {
            return null;
        }

        $payloadDecoded = json_decode($decoded, true);
        if (! is_array($payloadDecoded)) {
            return null;
        }

        return isset($payloadDecoded['jti']) && is_string($payloadDecoded['jti']) && $payloadDecoded['jti'] !== ''
            ? $payloadDecoded['jti']
            : null;
    }

    private function forzarCierreDeSesion(Request $request): Response
    {
        // Destruimos la sesión local
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Su sesión ha sido cerrada remotamente por un administrador.',
            ], 401);
        }

        // Redirigimos al login con mensaje
        return redirect()->route('login')->withErrors([
            'login' => 'Su sesión ha sido cerrada remotamente por un administrador.',
        ]);
    }
}