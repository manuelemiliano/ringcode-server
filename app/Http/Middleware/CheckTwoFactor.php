<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\ConfiguracionSistema;

class CheckTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        // 1. Si no hay usuario o es una ruta de exclusión (logout, setup 2fa, verify 2fa), pasar.
        if (!$user || $this->inExceptArray($request)) {
            return $next($request);
        }

        // 2. Definir rutas de exclusión (para evitar bucles infinitos)
        $rutas2fa = [
            '2fa.setup', 
            '2fa.enable', 
            '2fa.challenge', 
            '2fa.verify', 
            '2fa.recovery', 
            '2fa.recovery.post',
            'logout'
        ];

        if (in_array($request->route()->getName(), $rutas2fa)) {
            return $next($request);
        }

        // 3. Variables de Estado
        $tiene2faConfigurado = !is_null($user->two_factor_confirmed_at);
        $yaVerificadoEnSesion = $request->session()->get('2fa_verified', false);
        
        // 4. Leer Configuración Global (Aquí está la corrección)
        $esObligatorio = ConfiguracionSistema::getValor('security_2fa_required', false);

        // --- ESCENARIO A: El usuario YA tiene 2FA configurado ---
        // (Independientemente de si es obligatorio o no, si lo activó, debe usarlo)
        if ($tiene2faConfigurado && !$yaVerificadoEnSesion) {
            return redirect()->route('2fa.challenge');
        }

        // --- ESCENARIO B: El usuario NO tiene 2FA configurado ---
        if (!$tiene2faConfigurado) {
            // Solo lo obligamos a ir a Setup SI la configuración global es TRUE
            if ($esObligatorio) {
                return redirect()->route('2fa.setup')
                    ->with('warning', 'La autenticación de dos factores es obligatoria para usar el sistema.');
            }
            // Si no es obligatorio, DEJAMOS PASAR
        }

        return $next($request);
    }

    private function inExceptArray($request)
    {
        $routes = [
            '2fa.setup',
            '2fa.enable', // POST para activar
            '2fa.challenge',
            '2fa.verify', // POST para verificar login
            'logout',
            'password.expired', // Prioridad a expiración
        ];

        return in_array($request->route()->getName(), $routes);
    }
}