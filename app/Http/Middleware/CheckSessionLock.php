<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckSessionLock
{
    public function handle(Request $request, Closure $next)
    {
        // 1. Verificamos si la variable de sesión 'is_locked' es true
        if (session('is_locked', false)) {
            
            // 2. Lista blanca de rutas permitidas estando bloqueado
            // (La pantalla de bloqueo, el proceso de desbloqueo y el logout)
            $allowedRoutes = [
                'system.lock.show',
                'system.lock.unlock',
                'logout'
            ];

            if (!in_array($request->route()->getName(), $allowedRoutes)) {
                return redirect()->route('system.lock.show');
            }
        }

        return $next($request);
    }
}