<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class AuditController extends Controller
{
    /**
     * Muestra la vista principal de auditoría.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        // Si nos mandan un user_id desde la tabla de usuarios, cargamos el usuario para pre-llenar el filtro
        $preselectedUser = null;
        if ($request->has('user_id')) {
            /** @var int|string $userId */
            $userId = $request->user_id;
            $preselectedUser = Usuario::find($userId);
        }
        $pageTitle = 'Auditoría';

        return view('admin.auditoria.index', compact('preselectedUser', 'pageTitle'));
    }

    /**
     * API DataTables (MongoDB).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = AuditLog::query();

        // --- LÓGICA DE BÚSQUEDA UNIFICADA ---
        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            // CASO A: Filtro por Usuario (uid:123)
            if (str_starts_with($search, 'uid:')) {
                $userId = substr($search, 4);
                $query->where('usuario_id', (int) $userId);
            }
            // CASO B: Búsqueda General (Texto)
            else {
                $query->where(function ($q) use ($search) {
                    /** @var \Illuminate\Database\Eloquent\Builder<AuditLog> $q */
                    // $search es string seguro aquí
                    $regex = new \MongoDB\BSON\Regex($search, 'i');
                    $q->where('usuario_nombre', 'regex', $regex)
                        ->orWhere('permiso', 'regex', $regex)
                        ->orWhere('url', 'regex', $regex)
                        ->orWhere('ip', 'regex', $regex);
                });
            }
        }

        // --- ORDENAMIENTO ---
        $rawSortField = $request->input('sortField');
        $sortField = is_string($rawSortField) ? $rawSortField : 'created_at';
        
        $rawSortOrder = $request->input('sortOrder');
        $sortOrder = is_string($rawSortOrder) ? $rawSortOrder : 'desc';
        
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortOrder);

        // --- PAGINACIÓN (FIX NIVEL 9) ---
        // Validamos numeric antes de castear a int
        $rawSize = $request->input('pageSize') ?? 10;
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 10;
        
        $logs = $query->paginate($perPage);

        // --- TRANSFORMACIÓN ---
        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\AuditLog> $logs */
        $data = $logs->getCollection()->transform(function ($log) {
            /** @var \App\Models\AuditLog $log */
            
            // 1. Fix Nivel 9: ID de Mongo (mixed) a string
            $rawId = $log->_id;
            $idStr = (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString')))
                ? (string) $rawId
                : 'unknown_id';

            // 2. Fix Nivel 9: URL (mixed) a string para Str::limit
            $urlStr = (string) $log->url;

            return [
                'id' => $idStr,
                'usuario' => $log->usuario_nombre ?? 'Invitado',
                'permiso' => $log->permiso,
                'nombre' => $log->name,
                'metodo' => $log->metodo,
                'url' => \Illuminate\Support\Str::limit($urlStr, 40),
                'full_url' => $urlStr,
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

    /**
     * API para el Timeline Fancy del Modal (Paginado).
     *
     * @param Request $request
     * @param int $userId
     * @return JsonResponse
     */
    public function userTimeline(Request $request, int $userId): JsonResponse
    {
        // 1. Configuración de Paginación
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('size', 2);

        // 2. Consulta Optimizada a MongoDB
        $logs = AuditLog::where('usuario_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        // 3. Transformación Visual (Ahora con colores aleatorios)
        $timeline = $logs->getCollection()->transform(function ($log) {
            /** @var AuditLog $log */

            // 🎨 PALETA DE COLORES SOLICITADA
            // dark      = Negro
            // primary   = Azul
            // warning   = Amarillo
            // danger    = Rojo
            // success   = Verde
            // secondary = Gris
            $palette = ['green-500','warning', 'danger', 'primary', 'success'];

            // Selección Aleatoria del color
            $randomColor = $palette[array_rand($palette)];

            // Lógica de Íconos (Mantenemos esto para que el ícono tenga sentido)
            $icon = 'ki-information-2'; // Default
            $metodo = strtoupper($log->metodo ?? '');

            if (in_array($metodo, ['DELETE', 'DESTROY'])) {
                $icon = 'ki-trash';
            } elseif (in_array($metodo, ['POST', 'CREATE', 'STORE'])) {
                $icon = 'ki-plus-square';
            } elseif (in_array($metodo, ['PUT', 'PATCH', 'UPDATE'])) {
                $icon = 'ki-pencil';
            } elseif ($log->permiso === 'login') {
                $icon = 'ki-entrance-left';
            }

            // Si hubo error, forzamos ícono de alerta, pero el color sigue siendo aleatorio (o podrías forzar rojo aquí si quisieras)
            if (($log->status ?? 200) >= 400) {
                $icon = 'ki-shield-cross';
            }

            // ... dentro del transform ...
            return [
                'id' => (string) $log->_id,
                'date_display' => $log->created_at->format('d M, Y'), // Ej: 30 Ene, 2026
                
                // AGREGAMOS ESTOS DOS CAMPOS:
                'time_exact' => $log->created_at->format('H:i'), // Ej: 18:45
                'time_human' => $log->created_at->diffForHumans(), // Ej: hace 20 minutos
                
                'description' => $log->name ?? $log->permiso,
                'detail' => \Illuminate\Support\Str::limit($log->url ?? '', 60),
                'style' => [
                    'color' => $randomColor,
                    'icon' => $icon
                ]
            ];
        });

        return response()->json([
            'items' => $timeline,
            'next_page' => $logs->hasMorePages() ? $page + 1 : null,
            'current_page' => $page
        ]);
    }
}