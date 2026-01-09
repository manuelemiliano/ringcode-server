<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\Permission;
use App\Jobs\ProcessAuditLog;
use Illuminate\Support\Facades\Cache;

class AuditMiddleware
{
    // Agregamos $accionManual como tercer parámetro
    public function handle(Request $request, Closure $next, $accionManual = null)
    {
        $response = $next($request);

        $logData = null;

        // CASO A: Auditoría Manual (Rutas Públicas o Específicas)
        // Uso: ->middleware('auditar:intento_login')
        if ($accionManual) {
            $logData = $this->prepararDatos($request, $accionManual);
        } 
        
        // CASO B: Auditoría Automática (Basada en Permisos @can)
        else {
            $route = Route::current();
            $middlewares = $route->gatherMiddleware();
            $permisoSlug = null;

            // Buscamos el middleware 'can'
            foreach ($middlewares as $m) {
                if (str_starts_with($m, 'can:')) {
                    $permisoSlug = explode(':', $m)[1];
                    break;
                }
            }

            if ($permisoSlug) {
                // Consultamos si es auditable (Cacheado en Redis)
                $esAuditable = Cache::remember("audit_check_{$permisoSlug}", 3600, function() use ($permisoSlug) {
                    $perm = Permission::where('slug', $permisoSlug)->first();
                    return $perm ? $perm->auditable : false;
                });

                if ($esAuditable) {
                    $logData = $this->prepararDatos($request, $permisoSlug);
                }
            }
        }

        // Si tenemos datos para auditar, despachamos el Job a Horizon/Mongo
        if ($logData) {
            ProcessAuditLog::dispatch($logData);
        }

        return $response;
    }

    private function prepararDatos(Request $request, $accion)
    {
        // Detectar usuario (Si es guest, guardamos 'Anonimo' o el IP)
        $user = auth()->user();

        return [
            'usuario_id'     => $user ? $user->id : null,
            'usuario_nombre' => $user ? $user->usuario : 'Invitado', // O $request->input('email')
            'permiso'        => $accion, // Aquí va el slug del permiso O el nombre manual
            'url'            => $request->fullUrl(),
            'metodo'         => $request->method(),
            'ip'             => $request->ip(),
            'user_agent'     => $request->userAgent(),
            // Importante: No guardar passwords en el log
            'payload'        => $request->except(['password', 'password_confirmation', '_token']), 
            'created_at'     => now(),
        ];
    }
}