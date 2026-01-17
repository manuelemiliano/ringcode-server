<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use Illuminate\Http\Request;

class LogAccessController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.logs.index', ['pageTitle' => 'Registro de accesos']);
    }

    // Método para la API de KTDataTable
    public function data(Request $request)
    {
        $query = LoginLog::with('usuario');

        // 1. Búsqueda Estandarizada (search o query)
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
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
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        // Mapeo de columnas frontend -> backend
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

        // 4. Transformación (Igual que antes)
        $data = $logs->getCollection()->transform(function ($log) {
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
                    'agent' => \Illuminate\Support\Str::limit($log->user_agent, 25),
                ],
                'status' => $log->exitoso ? 'success' : 'danger',
                'status_label' => $log->exitoso ? 'Exitoso' : 'Fallido',
                'message' => $log->mensaje_error,
                'date' => $log->created_at->format('d/m/Y H:i'),
                'date_human' => $log->created_at->diffForHumans(),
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
