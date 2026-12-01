<?php

namespace App\Http\Middleware;

use App\Models\ConfiguracionSistema;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSessionLock
{
    public const SESSION_LAST_ACTIVITY_KEY = 'session_last_activity_at';

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Lista blanca de rutas permitidas estando bloqueado (no refrescan actividad)
        $allowedRoutes = [
            'system.lock.show',
            'system.lock.unlock',
            'api.system.lock',
            'api.system.keep_alive',
            'logout',
        ];

        $routeName = $request->route() ? $request->route()->getName() : null;

        if (in_array($routeName, $allowedRoutes, true)) {
            return $next($request);
        }

        // 1. Verificamos si la sesión ya está marcada como bloqueada
        if (session('is_locked', false)) {
            return $this->lockedResponse($request);
        }

        // 2. Validación de inactividad en servidor (defensa contra pestañas congeladas/en segundo plano)
        if (self::isIdleExpired()) {
            $redirectUrl = $request->expectsJson()
                ? $request->headers->get('referer')
                : $request->fullUrl();

            self::lockSession(is_string($redirectUrl) ? $redirectUrl : null);

            return $this->lockedResponse($request);
        }

        // 3. Registramos actividad válida en la sesión
        self::touchActivity();

        return $next($request);
    }

    /**
     * Obtiene el tiempo configurado de inactividad previa al aviso (en segundos).
     */
    public static function getIdleTimeoutSeconds(): int
    {
        $rawMinutes = ConfiguracionSistema::getValor('security_idle_timeout', 15);
        $minutes = is_numeric($rawMinutes) ? (int) $rawMinutes : 15;

        return max(0, $minutes) * 60;
    }

    /**
     * Obtiene la duración de la cuenta regresiva de advertencia (en segundos).
     */
    public static function getWarningDurationSeconds(): int
    {
        $rawSeconds = ConfiguracionSistema::getValor('security_idle_warning', 60);
        $seconds = is_numeric($rawSeconds) ? (int) $rawSeconds : 60;

        return max(0, $seconds);
    }

    /**
     * Tiempo total permitido sin actividad antes de forzar bloqueo en servidor (en segundos).
     */
    public static function getTotalAllowedIdleSeconds(): int
    {
        $idleSeconds = self::getIdleTimeoutSeconds();

        if ($idleSeconds <= 0) {
            return 0;
        }

        return $idleSeconds + self::getWarningDurationSeconds();
    }

    /**
     * Determina si la sesión actual excedió el umbral máximo de inactividad en servidor.
     */
    public static function isIdleExpired(?int $now = null): bool
    {
        $totalAllowedSeconds = self::getTotalAllowedIdleSeconds();

        if ($totalAllowedSeconds <= 0) {
            return false;
        }

        $lastActivity = session(self::SESSION_LAST_ACTIVITY_KEY);

        if (! is_int($lastActivity) && ! is_numeric($lastActivity)) {
            return false;
        }

        $currentTime = $now ?? time();

        return ($currentTime - (int) $lastActivity) >= $totalAllowedSeconds;
    }

    /**
     * Actualiza la marca de tiempo de última actividad en la sesión.
     */
    public static function touchActivity(?int $now = null): int
    {
        $timestamp = $now ?? time();
        session([self::SESSION_LAST_ACTIVITY_KEY => $timestamp]);

        return $timestamp;
    }

    /**
     * Marca la sesión como bloqueada y guarda una URL de retorno segura.
     */
    public static function lockSession(?string $redirectUrl = null): void
    {
        session([
            'is_locked' => true,
            'lock_redirect_url' => self::sanitizeRedirectUrl($redirectUrl),
        ]);
    }

    /**
     * Garantiza que la URL de retorno tras desbloquear sea relativa o del mismo host.
     */
    public static function sanitizeRedirectUrl(?string $url): string
    {
        $fallback = route('administracion.index');

        if (! is_string($url) || trim($url) === '') {
            return $fallback;
        }

        $trimmed = trim($url);

        // Ruta relativa segura (/ruta, evitando //evil.com)
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parsedHost = parse_url($trimmed, PHP_URL_HOST);
        $parsedScheme = parse_url($trimmed, PHP_URL_SCHEME);

        if (! is_string($parsedHost) || ! in_array($parsedScheme, ['http', 'https'], true)) {
            return $fallback;
        }

        $allowedHosts = array_filter([
            is_string(config('app.url')) ? parse_url(config('app.url'), PHP_URL_HOST) : null,
            request()->getHost(),
        ], static fn ($host): bool => is_string($host) && $host !== '');

        if (in_array(strtolower($parsedHost), array_map('strtolower', $allowedHosts), true)) {
            return $trimmed;
        }

        return $fallback;
    }

    /**
     * Genera la respuesta de bloqueo adecuada según el tipo de petición (HTML o JSON).
     */
    private function lockedResponse(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'locked',
                'message' => 'Sesión bloqueada por inactividad.',
                'redirect' => route('system.lock.show'),
            ], 423);
        }

        return redirect()->route('system.lock.show');
    }
}