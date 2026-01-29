<?php

namespace App\Http\Middleware;

use App\Jobs\ProcessAuditLog;
use App\Models\Permission;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class AuditMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure(Request): (Response) $next
     * @param string|null $accionManual
     * @return Response
     */
    public function handle(Request $request, Closure $next, ?string $accionManual = null): Response
    {
        // 1. CAPTURAR USUARIO ANTES (Vital para Logout)
        /** @var Usuario|null $userBefore */
        $userBefore = auth()->user();

        // 2. EJECUTAR LA PETICIÓN
        $response = $next($request);

        // 3. CAPTURAR USUARIO DESPUÉS (Vital para Login)
        /** @var Usuario|null $userAfter */
        $userAfter = auth()->user();

        // 4. LÓGICA DE SELECCIÓN DE USUARIO
        $userToLog = $userAfter ?? $userBefore;

        $logData = null;

        if ($accionManual) {
            $logData = $this->prepararDatos($request, $accionManual, $response, $userToLog, $name='noname');
        }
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
                    // Inicializamos en false y null
                    $esAuditable = false;
                    $name = null;

                    if (app()->environment('testing')) {
                        $perm = Permission::where('slug', $permisoSlug)->first();
                        $esAuditable = $perm ? (bool) $perm->auditable : false;
                        $name = $perm ? $perm->name : null;
                    } else {
                        // CORRECCIÓN: Cacheamos un array con AMBOS valores
                        $cachedData = Cache::remember("audit_check_{$permisoSlug}", 3600, function () use ($permisoSlug) {
                            $perm = Permission::where('slug', $permisoSlug)->first();
                            
                            return [
                                'auditable' => $perm ? (bool) $perm->auditable : false,
                                'name'      => $perm ? $perm->name : null,
                            ];
                        });
                        // Extraemos los valores del array cacheado a tus variables
                        $esAuditable = $cachedData['auditable'];
                        $name = $cachedData['name'];    
                    }

                    if ($esAuditable) {
                        $routeName = $route->getName() ?? '';
                        $isFormView = $request->isMethod('GET') &&
                                      (str_ends_with($routeName, '.create') || str_ends_with($routeName, '.edit'));

                        if (! $isFormView) {
                            $logData = $this->prepararDatos($request, $permisoSlug, $response, $userToLog, $name);
                        }
                    }
                }
            }
        }

        if ($logData) {
            ProcessAuditLog::dispatch($logData);
        }

        return $response;
    }

    /**
     * Limpia el array de datos para que sea serializable.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanPayload(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof UploadedFile) {
                $data[$key] = [
                    'filename' => $value->getClientOriginalName(),
                    'mime_type' => $value->getMimeType(),
                    'size_kb' => round($value->getSize() / 1024, 2),
                    '_type' => 'file_upload',
                ];
            }
            elseif (is_array($value)) {
                $data[$key] = $this->cleanPayload($value);
            }
        }

        return $data;
    }

    /**
     * Prepara los datos finales para el log de auditoría.
     *
     * @param Request $request
     * @param string $accion
     * @param Response $response
     * @param Usuario|null $user
     * @return array<string, mixed>
     */
    private function prepararDatos(Request $request, string $accion, Response $response, ?Usuario $user, ?string $name = null): array
    {
        /** @var array<string, mixed> $rawData */
        $rawData = $request->except(['password', 'password_confirmation', 'current_password', '_token', '_method']);

        $cleanData = $this->cleanPayload($rawData);

        return [
            'usuario_id' => $user ? $user->id : null,
            'usuario_nombre' => $user ? $user->usuario : 'Invitado',
            'permiso' => $accion,
            'name' => $name,
            'url' => $request->fullUrl(),
            'metodo' => $request->method(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => $response->getStatusCode(),
            'payload' => $cleanData,
            'created_at' => now(),
        ];
    }
}