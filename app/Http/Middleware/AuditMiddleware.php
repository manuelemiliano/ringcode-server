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
        // 1. CAPTURAR USUARIO ANTES
        /** @var Usuario|null $userBefore */
        $userBefore = auth()->user();

        // 2. EJECUTAR LA PETICIÓN
        $response = $next($request);

        // 3. CAPTURAR USUARIO DESPUÉS
        /** @var Usuario|null $userAfter */
        $userAfter = auth()->user();

        // 4. LÓGICA DE SELECCIÓN DE USUARIO
        $userToLog = $userAfter ?? $userBefore;

        $logData = null;

        if ($accionManual) {
            $logData = $this->prepararDatos($request, $accionManual, $response, $userToLog, 'noname');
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
                    $esAuditable = false;
                    $name = null;

                    if (app()->environment('testing')) {
                        $perm = Permission::where('slug', $permisoSlug)->first();
                        $esAuditable = $perm ? (bool) $perm->auditable : false;
                        $name = $perm ? $perm->name : null;
                    } else {
                        // CORRECCIÓN NIVEL 9 (CACHE):
                        // Cache devuelve mixed. Lo guardamos en variable temporal.
                        $val = Cache::remember("audit_check_{$permisoSlug}", 3600, function () use ($permisoSlug) {
                            $perm = Permission::where('slug', $permisoSlug)->first();
                            
                            return [
                                'auditable' => $perm ? (bool) $perm->auditable : false,
                                'name'      => $perm ? $perm->name : null,
                            ];
                        });

                        // VALIDACIÓN ESTRICTA:
                        // Si es un array válido, lo usamos. Si no, fallbacks seguros.
                        if (is_array($val)) {
                            $esAuditable = isset($val['auditable']) ? (bool) $val['auditable'] : false;
                            // Aseguramos que name sea string o null para satisfacer el parámetro #5
                            $rawName = $val['name'] ?? null;
                            $name = is_string($rawName) ? $rawName : null;
                        }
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
     * CORRECCIÓN NIVEL 9: Aceptamos mixed keys para soportar arrays indexados.
     *
     * @param array<mixed, mixed> $data
     * @return array<mixed, mixed>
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
                // Ahora PHPStan no se quejará porque $value es array<mixed, mixed>
                // y la función espera array<mixed, mixed>.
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
     * @param string|null $name
     * @return array<string, mixed>
     */
    private function prepararDatos(Request $request, string $accion, Response $response, ?Usuario $user, ?string $name = null): array
    {
        $rawData = $request->except(['password', 'password_confirmation', 'current_password', '_token', '_method']);

        // rawData es array<string, mixed>, que es compatible con array<mixed, mixed>
        $cleanData = $this->cleanPayload($rawData);

        // Convertimos explícitamente a string<string, mixed> para el return final
        // (Aunque PHPStan suele inferir esto bien, en Nivel 9 a veces hay que ser explícito)
        /** @var array<string, mixed> $cleanDataCast */
        $cleanDataCast = $cleanData;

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
            'payload' => $cleanDataCast,
            'created_at' => now(),
        ];
    }
}