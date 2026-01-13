<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Carbon\Carbon;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        // Si nos mandan un user_id desde la tabla de usuarios, cargamos el usuario para pre-llenar el filtro
        $preselectedUser = null;
        if ($request->has('user_id')) {
            $preselectedUser = Usuario::find($request->user_id);
        }

        return view('admin.auditoria.index', compact('preselectedUser'));
    }

    /**
     * API DataTables (MongoDB)
     */
    public function data(Request $request)
    {
        $query = AuditLog::query();

        // ---------------------------------------------------------
        // 1. FILTROS (Solo si traen valor real)
        // ---------------------------------------------------------
        
        // A. Usuario
        if ($userId = $request->input('user_id')) {
            $query->where('usuario_id', (int)$userId);
        }

        // B. Fechas
        if ($dateRange = $request->input('date_range')) {
            $dates = explode(' to ', $dateRange);
            if (count($dates) === 2) {
                $start = Carbon::parse($dates[0])->startOfDay();
                $end = Carbon::parse($dates[1])->endOfDay();
                $query->whereBetween('created_at', [$start, $end]);
            }
        }

        // C. Búsqueda General (Regex)
        // Usamos 'search' O 'query' para compatibilidad
        $search = $request->input('search') ?? $request->input('query');
        
        if ($search) {
            $query->where(function($q) use ($search) {
                // Regex 'i' = case insensitive (insensible a mayúsculas)
                $regex = new \MongoDB\BSON\Regex($search, 'i');
                $q->where('usuario_nombre', 'regex', $regex)
                  ->orWhere('permiso', 'regex', $regex)
                  ->orWhere('url', 'regex', $regex)
                  ->orWhere('ip', 'regex', $regex);
            });
        }

        // ---------------------------------------------------------
        // 2. ORDENAMIENTO ROBUSTO (Default: Último primero)
        // ---------------------------------------------------------
        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

        // Limpieza de valores nulos o vacíos que pueda enviar el JS
        if ($sortField === 'null' || empty($sortField)) $sortField = 'created_at';
        if (empty($sortOrder)) $sortOrder = 'desc';

        $query->orderBy($sortField, $sortOrder);

        // ---------------------------------------------------------
        // 3. PAGINACIÓN
        // ---------------------------------------------------------
        $perPage = (int) ($request->input('pageSize') ?? $request->input('size', 10));
        $logs = $query->paginate($perPage);

        // ---------------------------------------------------------
        // 4. TRANSFORMACIÓN DE DATOS
        // ---------------------------------------------------------
        $data = $logs->getCollection()->transform(function ($log) {
            return [
                // Convertimos el ObjectId de Mongo a string para que el JS no falle
                'id' => (string) $log->_id, 
                'usuario' => $log->usuario_nombre ?? 'Invitado',
                'permiso' => $log->permiso,
                'metodo' => $log->metodo,
                'url' => \Illuminate\Support\Str::limit($log->url, 40),
                'full_url' => $log->url,
                'ip' => $log->ip,
                'status' => $log->status ?? 200,
                // Payload seguro (si es null o array vacío)
                'payload_json' => json_encode($log->payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                // Formato de fecha seguro
                'date' => $log->created_at ? $log->created_at->format('d/m/Y H:i:s') : '-',
                'date_human' => $log->created_at ? $log->created_at->diffForHumans() : '-',
                'actions' => 'view'
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $logs->total(),
            'page' => $logs->currentPage(),
            'pageSize' => $logs->perPage(),
            'totalPages' => $logs->lastPage()
        ]);
    }
}