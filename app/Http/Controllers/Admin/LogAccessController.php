<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class LogAccessController extends Controller
{
    /**
     * Muestra la vista principal de registros de acceso.
     * * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        return view('admin.logs.index', ['pageTitle' => 'Registro de accesos']);
    }

    /**
     * API para el listado de registros de acceso (KTDataTable).
     * * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = LoginLog::with('usuario');

        // 1. Búsqueda Estandarizada (FIX NIVEL 9)
        // input() devuelve mixed. Validamos explícitamente que sea string.
        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            $query->where(function ($q) use ($search) {
                // Ahora $search es string garantizado, seguro para interpolar.
                /** @var \Illuminate\Database\Eloquent\Builder<LoginLog> $q */
                $q->where('ip_address', 'like', "%{$search}%")
                    ->orWhere('usuario_input', 'like', "%{$search}%")
                    ->orWhere('mensaje_error', 'like', "%{$search}%")
                    ->orWhereHas('usuario', function ($subQ) use ($search) {
                        $subQ->where('nombres', 'like', "%{$search}%")
                            ->orWhere('correo', 'like', "%{$search}%");
                    });
            });
        }

        // 2. Ordenamiento (FIX NIVEL 9)
        // Validamos que sortField sea string para usarlo como key de array.
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortField = is_string($rawSortField) ? $rawSortField : 'created_at';
        
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');
        $sortOrder = is_string($rawSortOrder) ? $rawSortOrder : 'desc';

        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $sortMap = [
            'user' => 'usuario_input',
            'date' => 'created_at',
            'ip_info' => 'ip_address',
            'status' => 'exitoso',
        ];

        // PHPStan ahora sabe que $sortField es string, por lo que es una key válida (aunque no exista).
        $dbField = $sortMap[$sortField] ?? 'created_at';
        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($dbField, $direction);

        // 3. Paginación (FIX NIVEL 9)
        // Validamos is_numeric antes de castear a int.
        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 10;
        
        $logs = $query->paginate($perPage);

        // 4. Transformación
        $data = $logs->getCollection()->transform(function ($log) {
            /** @var LoginLog $log */

            // 1. Extraemos la propiedad a una variable local
            $createdAt = $log->created_at;

            // 2. Verificamos y formateamos de forma ultra-segura
            $fechaFormateada = 'N/A';
            $fechaHumana = 'N/A';

            if ($createdAt instanceof \Carbon\Carbon) {
                $fechaFormateada = $createdAt->format('d/m/Y H:i');
                $fechaHumana = $createdAt->diffForHumans();
            }

            return [
                'id' => $log->id,
                'user' => [
                    'name' => $log->usuario ? ($log->usuario->nombres.' '.$log->usuario->apellido_paterno) : 'Invitado',
                    'email' => $log->usuario ? $log->usuario->correo : $log->usuario_input,
                    'avatar' => $log->usuario?->getConfig('avatar'),
                    'is_guest' => ! $log->usuario,
                ],
                'ip_info' => [
                    'ip' => $log->ip_address,
                    'agent' => \Illuminate\Support\Str::limit((string) $log->user_agent, 25),
                ],
                'status' => $log->exitoso ? 'success' : 'danger',
                'status_label' => $log->exitoso ? 'Exitoso' : 'Fallido',
                'message' => $log->mensaje_error,
                'date' => $fechaFormateada,
                'date_human' => $fechaHumana,
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $logs->total(),
            'page' => $logs->currentPage(),
            'pageSize' => $logs->perPage(),
            'totalPages' => $logs->lastPage(),
        ]);
    }
}