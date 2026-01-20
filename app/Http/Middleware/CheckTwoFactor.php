<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\ConfiguracionSistema;
use Symfony\Component\HttpFoundation\Response;

class CheckTwoFactor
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
        /** @var \App\Models\Usuario|null $user */
        $user = Auth::user();

        // 1. Si no hay usuario o es una ruta de exclusión, pasar.
        if (!$user || $this->inExceptArray($request)) {
            return $next($request);
        }

        // 2. Definir rutas de exclusión (evitar bucles)
        $rutas2fa = [
            '2fa.setup', 
            '2fa.enable', 
            '2fa.challenge', 
            '2fa.verify', 
            '2fa.recovery', 
            '2fa.recovery.post',
            'logout'
        ];

        // Uso seguro de route() con null-safe operator para Nivel 8
        if (in_array($request->route()?->getName(), $rutas2fa)) {
            return $next($request);
        }

        // 3. Variables de Estado
        $tiene2faConfigurado = !is_null($user->two_factor_confirmed_at);
        $yaVerificadoEnSesion = $request->session()->get('2fa_verified', false);
        
        // 4. Leer Configuración Global
        $esObligatorio = (bool) ConfiguracionSistema::getValor('security_2fa_required', false);

        // --- ESCENARIO A: El usuario YA tiene 2FA configurado ---
        if ($tiene2faConfigurado && !$yaVerificadoEnSesion) {
            return redirect()->route('2fa.challenge');
        }

        // --- ESCENARIO B: El usuario NO tiene 2FA configurado ---
        if (!$tiene2faConfigurado) {
            if ($esObligatorio) {
                return redirect()->route('2fa.setup')
                    ->with('warning', 'La autenticación de dos factores es obligatoria para usar el sistema.');
            }
        }

        return $next($request);
    }

    /**
     * Verifica si la ruta actual está en la lista de excepciones.
     * @param Request $request
     * @return bool
     */
    private function inExceptArray(Request $request): bool
    {
        $routes = [
            '2fa.setup',
            '2fa.enable',
            '2fa.challenge',
            '2fa.verify',
            'logout',
            'password.expired',
        ];

        // Casting a string y uso de null-safe operator para robustez
        return in_array((string) $request->route()?->getName(), $routes, true);
    }
}