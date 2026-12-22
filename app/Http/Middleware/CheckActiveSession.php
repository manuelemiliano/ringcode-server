<?php

namespace App\Http\Middleware;

use App\Models\Login as LoginModel;
use App\Models\SsoSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

            $hasActiveSsoSession = (is_int($ssoSessionId) || (is_string($ssoSessionId) && $ssoSessionId !== ''))
                ? SsoSession::whereKey($ssoSessionId)->activas()->exists()
                : false;

            if (! $hasActiveSsoSession) {
                return $this->forzarCierreDeSesion($request);
            }

            return $next($request);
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