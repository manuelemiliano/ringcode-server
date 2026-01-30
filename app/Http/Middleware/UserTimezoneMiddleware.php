<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Config;

class UserTimezoneMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Verificamos si hay un usuario autenticado
        if (auth()->check()) {
            $user = auth()->user();
            
            // 2. Recuperamos la zona horaria usando tu método getConfig
            $timezone = $user->getConfig('zona_horaria');

            // 3. Si existe y es válida, la seteamos globalmente para esta petición
            if ($timezone) {
                date_default_timezone_set($timezone);
                Config::set('app.timezone', $timezone);
            }
        }

        return $next($request);
    }
}