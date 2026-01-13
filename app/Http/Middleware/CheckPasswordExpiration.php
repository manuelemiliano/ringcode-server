<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\ConfiguracionSistema;
use Carbon\Carbon;

class CheckPasswordExpiration
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        // 1. Si no está logueado, dejamos que el middleware 'auth' se encargue
        if (!$user) {
            return $next($request);
        }

        // 2. Obtener configuración de vigencia (Default 0 = Apagado)
        $diasVigencia = (int) ConfiguracionSistema::getValor('security_password_lifetime', 0);

        // Si la funcionalidad está desactivada (0), pasamos.
        if ($diasVigencia === 0) {
            return $next($request);
        }

        // 3. Calcular fecha de expiración
        // Si password_changed_at es nulo, usamos created_at como referencia
        $ultimaModificacion = $user->password_changed_at ?? $user->created_at;
        
        // Si por alguna razón ambos son nulos, forzamos fecha antigua
        if (!$ultimaModificacion) {
            $ultimaModificacion = Carbon::now()->subYears(10);
        }

        $fechaExpiracion = Carbon::parse($ultimaModificacion)->addDays($diasVigencia);

        // 4. Verificar si ya venció
        if (Carbon::now()->greaterThan($fechaExpiracion)) {
            
            // EXCEPCIONES: Rutas permitidas aunque esté vencido
            // Permitimos la ruta de "cambiar password expirado" y "logout"
            if ($request->routeIs('password.expired') || 
                $request->routeIs('password.expired.update') || 
                $request->routeIs('logout')) {
                return $next($request);
            }

            // Si intenta ir a cualquier otro lado, lo mandamos a la pantalla de bloqueo
            return redirect()->route('password.expired');
        }

        return $next($request);
    }
}