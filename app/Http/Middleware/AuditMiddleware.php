<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\Permission;
use App\Jobs\ProcessAuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\UploadedFile;

class AuditMiddleware
{
    public function handle(Request $request, Closure $next, $accionManual = null)
    {
        // 1. CAPTURAR USUARIO ANTES (Vital para Logout)
        // Guardamos quién es antes de que el controlador pueda destruir la sesión
        $userBefore = auth()->user();

        // 2. EJECUTAR LA PETICIÓN
        $response = $next($request);

        // 3. CAPTURAR USUARIO DESPUÉS (Vital para Login)
        // Guardamos quién es ahora (útil si acabas de iniciar sesión)
        $userAfter = auth()->user();

        // 4. LÓGICA DE SELECCIÓN DE USUARIO
        // Si hay usuario ahora (Login), úsalo. Si no, usa el que había antes (Logout).
        $userToLog = $userAfter ?? $userBefore;

        // ---------------------------------------------------------
        // AUDITORÍA
        // ---------------------------------------------------------

        $logData = null;

        if ($accionManual) {
            // Pasamos $userToLog al helper
            $logData = $this->prepararDatos($request, $accionManual, $response, $userToLog);
        }
                // CASO B: Auditoría Automática (Basada en Permisos @can)
        else {
            $route = Route::current();
            
            if ($route) {
                $middlewares = $route->gatherMiddleware();
                $permisoSlug = null;

                // Buscamos el middleware 'can'
                foreach ($middlewares as $m) {
                    if (is_string($m) && str_starts_with($m, 'can:')) {
                        $permisoSlug = explode(':', $m)[1];
                        break;
                    }
                }

                if ($permisoSlug) {
                    $esAuditable = Cache::remember("audit_check_{$permisoSlug}", 3600, function() use ($permisoSlug) {
                        $perm = Permission::where('slug', $permisoSlug)->first();
                        return $perm ? $perm->auditable : false;
                    });

                    if ($esAuditable) {
                        // --- FILTRO DE REDUCCIÓN DE RUIDO ---
                        // Ignoramos peticiones GET que sean solo para mostrar formularios (.create o .edit)
                        // Pero mantenemos auditoría en GET index (listados) o show (detalles)
                        $routeName = $route->getName(); // Ej: admin.permissions.create
                        $isFormView = $request->isMethod('GET') && 
                                      (str_ends_with($routeName, '.create') || str_ends_with($routeName, '.edit'));

                        if (!$isFormView) {
                            $logData = $this->prepararDatos($request, $permisoSlug, $response, $userToLog);
                        }
                    }
                }
            }
        }
        /* en este caso se captura en auditoria tambien las llamadas a las vistas
        else {
            $route = Route::current();
            
            if ($route) {
                $middlewares = $route->gatherMiddleware();
                $permisoSlug = null;

                foreach ($middlewares as $m) {
                    if (is_string($m) && str_starts_with($m, 'can:')) {
                        $permisoSlug = explode(':', $m)[1];
                        break;
                    }
                }

                if ($permisoSlug) {
                    $esAuditable = Cache::remember("audit_check_{$permisoSlug}", 3600, function() use ($permisoSlug) {
                        $perm = Permission::where('slug', $permisoSlug)->first();
                        return $perm ? $perm->auditable : false;
                    });

                    if ($esAuditable) {
                        $logData = $this->prepararDatos($request, $permisoSlug, $response, $userToLog);
                    }
                }
            }
        }*/

        if ($logData) {
            ProcessAuditLog::dispatch($logData);
        }

        return $response;
    }

    /**
     * Limpia el array de datos para que sea serializable
     * Convierte objetos de archivo en arrays de información.
     */
    private function cleanPayload(array $data)
    {
        foreach ($data as $key => $value) {
            
            // Si es un archivo subido (La causa del error)
            if ($value instanceof UploadedFile) {
                $data[$key] = [
                    'filename' => $value->getClientOriginalName(),
                    'mime_type' => $value->getMimeType(),
                    'size_kb' => round($value->getSize() / 1024, 2),
                    '_type' => 'file_upload' // Marca para saber que fue un archivo
                ];
            } 
            
            // Si es un array anidado (ej: form repeater), limpiamos recursivamente
            elseif (is_array($value)) {
                $data[$key] = $this->cleanPayload($value);
            }
        }

        return $data;
    }

    /**
     * Ahora recibe el $user explícitamente en lugar de buscarlo con auth()
     */
    private function prepararDatos(Request $request, $accion, $response, $user)
    {
        // 1. Obtener datos crudos
        $rawData = $request->except(['password', 'password_confirmation', 'current_password', '_token', '_method']);
        
        // 2. LIMPIEZA CRÍTICA (Aquí solucionamos el error)
        $cleanData = $this->cleanPayload($rawData);

        return [
            'usuario_id'     => $user ? $user->id : null,
            'usuario_nombre' => $user ? $user->usuario : 'Invitado',
            'permiso'        => $accion,
            'url'            => $request->fullUrl(),
            'metodo'         => $request->method(),
            'ip'             => $request->ip(),
            'user_agent'     => $request->userAgent(),
            'status'         => $response->getStatusCode(),
            'payload'        => $cleanData, // <--- Usamos la data limpia
            'created_at'     => now(),
        ];
    }
}