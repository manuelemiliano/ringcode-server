<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckForcedPasswordChange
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
        // En modo SSO las contraseñas se gestionan en el servidor SSO central
        if (config('sso.mode') === 'remote') {
            return $next($request);
        }

        /** @var \App\Models\Usuario|null $user */
        $user = Auth::user();

        if ($user && $user->must_change_password) {
            
            // Rutas permitidas (La pantalla de cambio y el logout)
            if ($request->routeIs('password.force.*') || $request->routeIs('logout')) {
                return $next($request);
            }

            return redirect()->route('password.force.show')
                ->with('warning', 'El administrador requiere que cambies tu contraseña por seguridad.');
        }

        return $next($request);
    }
}