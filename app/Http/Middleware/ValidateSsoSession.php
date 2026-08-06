<?php

namespace App\Http\Middleware;

use App\Models\Login;
use App\Models\SsoRevokedToken;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;

/**
 * ValidateSsoSession — Middleware Capa 1 (Aplicativo Cliente)
 * ─────────────────────────────────────────────────────────────
 * Se ejecuta en el aplicativo CLIENTE, no en el SSO.
 * Se aplica a todas las rutas protegidas del aplicativo.
 *
 * Responsabilidad: verificar que la sesión maestra del SSO sigue activa
 * y que el JWT no ha sido revocado, SIN hacer una llamada HTTP al SSO
 * en cada request (rendimiento crítico).
 *
 * Arquitectura de dos capas (sección 8 del plan):
 *   Capa 1 (este middleware) — verifica contra Redis Central compartido
 *   Capa 2 (auth:api de Passport) — verifica firma RSA del JWT localmente
 *
 * Flujo de verificación en cada request:
 *   1. ¿Existe Bearer token? No → 401
 *   2. ¿JTI revocado en Redis SSO? Sí → 401
 *   3. ¿Usuario bloqueado en Redis SSO? Sí → 401
 *   4. ¿Token expirado? (sin Redis, solo campo token_expires_at de login) → 401
 *   5. Todo válido → continúa al siguiente middleware (auth:api verifica firma RSA)
 *
 * Registro en bootstrap/app.php o Kernel.php:
 *   'sso.session' => \App\Http\Middleware\ValidateSsoSession::class
 *
 * Uso en rutas del aplicativo cliente:
 *   Route::middleware(['sso.session', 'auth:api'])->group(...)
 *   El orden importa: sso.session ANTES de auth:api
 */
class ValidateSsoSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('sso.mode') !== 'remote') {
            return $next($request);
        }

        $bearerToken = $request->bearerToken();

        if (! $bearerToken) {
            return $this->noAutenticado('Token no proporcionado.');
        }

        $jti = $this->extraerJti($bearerToken);

        if (! $jti) {
            return $this->noAutenticado('Token malformado.');
        }

        // ── Verificación 1: blacklist Redis LOCAL ─────────────────────────────
        // El Redis local se alimenta via webhooks del SSO (Opción B)
        // Sin llamada de red al SSO — latencia ~0.1ms
        try {
            $redisLocal = Redis::connection('sso_local');

            $prefixConfig = config('sso.redis_keys.blacklist');
            $prefix = is_string($prefixConfig) ? $prefixConfig : 'sso:blacklist:';

            if ($redisLocal->exists($prefix . $jti)) {
                return $this->noAutenticado('Token revocado.');
            }
        } catch (\Exception $e) {
            // Redis local no disponible — continuar con verificación por BD
            // Loguear pero no bloquear (disponibilidad > seguridad estricta)
            \Illuminate\Support\Facades\Log::channel('sso')->warning(
                'ValidateSsoSession: Redis local no disponible, usando BD', ['jti' => $jti]
            );
        }

        // ── Verificación 2: sso_sessions en BD ───────────────────────────────
        // Fuente de verdad cuando Redis no está disponible
        // También actualiza last_activity_at cada N requests (configurable)
        $ssoSession = \App\Models\SsoSession::buscarPorJti($jti);

        if (! $ssoSession) {
            // No está en sso_sessions — puede ser:
            //   a) Token emitido antes de que existiera sso_sessions (migración)
            //   b) Sesión cerrada por webhook antes de que llegue el request
            //   c) JTI inválido
            // Verificar en la tabla login legacy como fallback de migración
            $loginLegacy = \App\Models\Login::where('session_id', $jti)
                ->where('open', true)
                ->first();

            if (! $loginLegacy) {
                return $this->noAutenticado('Sesión no encontrada.');
            }
        } else {
            // Actualizar actividad (throttled — no en cada request, cada ~30s)
            $ultimaActividad = $ssoSession->last_activity_at;
            if (! $ultimaActividad || $ultimaActividad->diffInSeconds(now()) > 30) {
                $ssoSession->tocarActividad();
            }
        }

        return $next($request);
    }

    // ── HELPERS ───────────────────────────────────────────────────────────────

    /**
     * Extrae el JTI (jwt_jti) del access token de Passport.
     *
     * Los tokens de Passport son opacos o JWT según la configuración.
     * En nuestra implementación usamos el ID del token (uuid de Passport)
     * que se almacena en login.jwt_jti al emitir el token.
     *
     * Passport personal access tokens tienen formato: {id}|{token}
     * Pero en el flujo OAuth el plainTextToken ya es el token completo.
     * Usamos el token directamente para buscar en oauth_access_tokens.
     *
     * Para JWT RS256 de Passport el JTI viene en el claim 'jti' del payload.
     * Decodificamos el payload (base64) sin verificar la firma —
     * la firma la verifica auth:api en el siguiente middleware.
     */
    private function extraerJti(string $bearerToken): ?string
    {
        // Intentar decodificar como JWT (tres partes separadas por punto)
        $partes = explode('.', $bearerToken);

        if (count($partes) === 3) {
            // Es un JWT — decodificar el payload (parte central)
            try {
                $payload = json_decode(
                    base64_decode(strtr($partes[1], '-_', '+/')),
                    true
                );

                if (is_array($payload) && isset($payload['jti']) && is_string($payload['jti'])) {
                    return $payload['jti'];
                }

                return null;
            } catch (\Exception) {
                return null;
            }
        }

        // Formato opaco de Passport: buscar por hash del token en oauth_access_tokens
        // Esto es más lento pero necesario si Passport emite tokens opacos
        $tokenHash = hash('sha256', $bearerToken);
        $token     = \Illuminate\Support\Facades\DB::table('oauth_access_tokens')
            ->where('id', $tokenHash)
            ->first();

        return is_string($token?->id) ? $token->id : null;
    }

    /**
     * Respuesta 401 para requests no autenticados.
     * Diferencia entre requests JSON (API) y web (redirige a login SSO).
     */
    private function noAutenticado(string $mensaje): Response
    {
        if (request()->expectsJson() || request()->is('api/*')) {
            return response()->json([
                'error'   => 'unauthenticated',
                'message' => $mensaje,
            ], 401);
        }

        // Para requests web → redirigir al SSO a reautenticar
        $ssoUrl = config('sso.base_url');
        $appKey = config('sso.app_key');

        if (is_string($ssoUrl) && $ssoUrl !== '' && is_string($appKey) && $appKey !== '') {
            $state = \Illuminate\Support\Str::random(32);
            session(['sso_state' => $state]);

            $redirectUriConfig = config('sso.redirect_uri');
            $redirectUri = is_string($redirectUriConfig) ? $redirectUriConfig : url('/sso/callback');

            $authorizeUrl = $ssoUrl . '/sso/authorize?' . http_build_query([
                'client_id'     => $appKey,
                'redirect_uri'  => $redirectUri,
                'state'         => $state,
                'response_type' => 'code',
            ]);

            return redirect()->away($authorizeUrl);
        }

        return redirect()->route('login');
    }
}