<?php

namespace App\Http\Middleware;

use App\Models\ConfiguracionSistema;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckSystemMaintenance
{
    public function handle(Request $request, Closure $next)
    {
        // 1. Obtener valor (usando el helper que usa caché)
        try {
            $isMaintenance = ConfiguracionSistema::getValor('system_maintenance_mode', false);
        } catch (\Exception $e) {
            // Si falla la DB (ej. durante tests), asumimos que no hay mantenimiento
            $isMaintenance = false;
        }

        if ($isMaintenance) {
            // 2. Permitir acceso a Admins o Rutas específicas (Login/Logout)
            // Si el usuario es Super Admin, lo dejamos pasar aunque esté en mantenimiento
            if (Auth::check() && Auth::user()->hasRole('Super Admin')) {
                // Opcional: Mostrar mensaje flash de que está en modo mantenimiento
                return $next($request);
            }

            // Permitir rutas de autenticación para que los admins puedan entrar
            if ($request->is('login') || $request->is('logout')) {
                return $next($request);
            }

            // 3. Bloquear al resto con error 503
            abort(503, 'El sistema está en mantenimiento programado. Intente más tarde.');
        }

        return $next($request);
    }
}
