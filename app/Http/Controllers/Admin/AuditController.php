<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Usuario;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        // Si nos mandan un user_id desde la tabla de usuarios, cargamos el usuario para pre-llenar el filtro
        $preselectedUser = null;
        if ($request->has('user_id')) {
            $preselectedUser = Usuario::find($request->user_id);
        }
        $pageTitle = 'Auditoría';

        return view('admin.auditoria.index', compact('preselectedUser', 'pageTitle'));
    }

    /**
     * API DataTables (MongoDB)
     */
    public function data(Request $request)
    {
        $query = AuditLog::query();

        // --- LÓGICA DE BÚSQUEDA UNIFICADA ---
        // Leemos el parámetro 'search' (configurado en el JS) o 'query' (default)
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            // --- ESTRATEGIA DE PREFIJOS ---

            // CASO A: Filtro por Usuario (uid:123)
            if (str_starts_with($search, 'uid:')) {
                $userId = substr($search, 4);
                $query->where('usuario_id', (int) $userId);
            }
            // CASO B: Búsqueda General (Texto)
            else {
                $query->where(function ($q) use ($search) {
                    $regex = new \MongoDB\BSON\Regex($search, 'i');
                    $q->where('usuario_nombre', 'regex', $regex)
                        ->orWhere('permiso', 'regex', $regex)
                        ->orWhere('url', 'regex', $regex)
                        ->orWhere('ip', 'regex', $regex);
                });
            }
        }

        // --- ORDENAMIENTO (Igual que antes) ---
        $sortField = $request->input('sortField') ?? 'created_at';
        $sortOrder = $request->input('sortOrder') ?? 'desc';
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortOrder);

        // --- PAGINACIÓN (Igual que antes) ---
        $perPage = (int) ($request->input('pageSize') ?? 10);
        $logs = $query->paginate($perPage);

        // --- TRANSFORMACIÓN (Igual que antes) ---
        /** @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\AuditLog> $logs */
        $data = $logs->getCollection()->transform(function ($log) {
            return [
                'id' => (string) $log->_id,
                'usuario' => $log->usuario_nombre ?? 'Invitado',
                'permiso' => $log->permiso,
                'metodo' => $log->metodo,
                'url' => \Illuminate\Support\Str::limit($log->url, 40),
                'full_url' => $log->url,
                'ip' => $log->ip,
                'status' => $log->status ?? 200,
                'payload_json' => json_encode($log->payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'date' => $log->created_at->format('d/m/Y H:i:s'),
                'date_human' => $log->created_at->diffForHumans(),
                'actions' => 'view',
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
