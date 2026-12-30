<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Config;
use App\Models\Usuario; // Importante importar el modelo

class UserTimezoneMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        // CORRECCIÓN 1: Validar que el usuario sea instancia de TU modelo Usuario.
        // Esto soluciona el error "Cannot call method getConfig() on..."
        // porque PHPStan ahora sabe que $user tiene ese método.
        if ($user instanceof Usuario) {
            
            // Obtenemos el valor (que puede ser mixed)
            $timezone = $user->getConfig('zona_horaria');

            // CORRECCIÓN 2: Validar estrictamente que sea string.
            // Esto soluciona el error de date_default_timezone_set expecting string.
            if (is_string($timezone) && !empty($timezone)) {
                
                // Opcional: Validar que la timezone sea legítima para evitar errores de PHP
                // if (in_array($timezone, \DateTimeZone::listIdentifiers())) { ... }
                
                date_default_timezone_set($timezone);
                Config::set('app.timezone', $timezone);
            }
        }

        return $next($request);
    }
}