<?php

namespace App\Http\Middleware;

use App\Models\Login as LoginModel;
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
        // En modo SSO la sesión se gestiona via sso_sessions, no via tabla logins
        if (config('sso.mode') === 'remote') {
            return $next($request);
        }

        // Solo verificamos si el usuario está logueado
        if (Auth::check()) {

            // 1. Obtenemos el ID de la sesión actual del navegador
            $currentSessionId = $request->session()->getId();

            // 2. Buscamos en nuestra tabla espejo si esta sesión sigue válida (open = 1)
            $dbSession = LoginModel::where('session_id', $currentSessionId)
                ->where('open', true)
                ->first();

            // 3. Si NO existe registro abierto, forzamos la salida
            if (! $dbSession) {

                // Destruimos la sesión local
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                // Redirigimos al login con mensaje
                return redirect()->route('login')->withErrors([
                    'login' => 'Su sesión ha sido cerrada remotamente por un administrador.'
                ]);
            }
        }

        return $next($request);
    }
}