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

        // 1. Búsqueda Estandarizada
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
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

        // 2. Ordenamiento
        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        /** @var string $sortOrder */
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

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

        $dbField = $sortMap[$sortField] ?? 'created_at';
        $query->orderBy($dbField, $sortOrder);

        // 3. Paginación
        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));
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
                    'avatar' => $log->usuario ? substr($log->usuario->nombres, 0, 1) : '?',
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