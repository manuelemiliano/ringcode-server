<?php

namespace App\Http\Middleware;

use App\Models\ConfiguracionSistema;
use App\Models\Usuario;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPasswordExpiration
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
        /** @var Usuario|null $user */
        $user = Auth::user();

        // 1. Si no está logueado, dejamos que el middleware 'auth' se encargue
        if (! $user) {
            return $next($request);
        }

        // 2. Obtener configuración de vigencia (Default 0 = Apagado)
        // CORRECCIÓN NIVEL 9:
        // getValor devuelve mixed. Validamos que sea numérico antes de convertir.
        $val = ConfiguracionSistema::getValor('security_password_lifetime', 0);
        $diasVigencia = is_numeric($val) ? (int) $val : 0;

        // Si la funcionalidad está desactivada (0), pasamos.
        if ($diasVigencia === 0) {
            return $next($request);
        }

        // 3. Calcular fecha de expiración
        $ultimaModificacion = $user->password_changed_at ?? $user->created_at;

        // Si por alguna razón ambos son nulos, forzamos fecha antigua
        if (! $ultimaModificacion) {
            $ultimaModificacion = Carbon::now()->subYears(10);
        }

        $fechaExpiracion = Carbon::parse($ultimaModificacion)->addDays($diasVigencia);

        // 4. Verificar si ya venció
        if (Carbon::now()->greaterThan($fechaExpiracion)) {

            // EXCEPCIONES: Rutas permitidas aunque esté vencido
            if ($request->routeIs('password.expired') ||
                $request->routeIs('password.expired.update') ||
                $request->routeIs('logout')) {
                return $next($request);
            }

            // Si intenta ir a cualquier otro lado, lo mandamos a la pantalla de cambio de password
            return redirect()->route('password.expired');
        }

        return $next($request);
    }
}