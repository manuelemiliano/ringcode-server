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

        // 2. Determinar si 2FA es obligatorio
        $isGlobalMandatory = ConfiguracionSistema::getValor('security_2fa_required', false);
        $hasEnabled2FA = !is_null($user->two_factor_confirmed_at);

        // CASO A: Es obligatorio pero el usuario NO lo tiene configurado
        if ($isGlobalMandatory && !$hasEnabled2FA) {
            return redirect()->route('2fa.setup')
                ->with('warning', 'La seguridad del sistema requiere que actives la Autenticación de Dos Factores.');
        }

        // CASO B: El usuario tiene 2FA activado (por gusto o por obligación)
        if ($hasEnabled2FA) {
            // Verificamos si ya validó el código en esta sesión
            if (!$request->session()->has('2fa_verified')) {
                return redirect()->route('2fa.challenge');
            }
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