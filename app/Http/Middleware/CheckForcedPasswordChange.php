<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckForcedPasswordChange
{
    public function handle(Request $request, Closure $next)
    {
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