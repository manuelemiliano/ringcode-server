<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSessionLock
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
        // 1. Verificamos si la variable de sesión 'is_locked' es true
        if (session('is_locked', false)) {

            // 2. Lista blanca de rutas permitidas estando bloqueado
            $allowedRoutes = [
                'system.lock.show',
                'system.lock.unlock',
                'logout',
            ];

            $routeName = $request->route() ? $request->route()->getName() : null;

            if (! in_array($routeName, $allowedRoutes)) {
                return redirect()->route('system.lock.show');
            }
        }

        return $next($request);
    }
}