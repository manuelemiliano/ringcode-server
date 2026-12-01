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
                    // $search es string seguro aquí; escapamos caracteres especiales de regex
                    $regex = new \MongoDB\BSON\Regex(preg_quote($search), 'i');
                    $q->where('usuario_nombre', 'regex', $regex)
                        ->orWhere('permiso', 'regex', $regex)
                        ->orWhere('url', 'regex', $regex)
                        ->orWhere('ip', 'regex', $regex);
                });
            }
        }

        // --- ORDENAMIENTO ---
        $rawSortField = $request->input('sortField');
        $sortField = is_string($rawSortField) ? trim($rawSortField) : '';

        $rawSortOrder = $request->input('sortOrder');
        $sortOrder = is_string($rawSortOrder) ? trim($rawSortOrder) : '';

        if ($sortField === '' || $sortField === 'null') {
            $sortField = 'created_at';
        }

        if ($sortOrder === '' || $sortOrder === 'null') {
            $sortOrder = 'desc';
        }

        $dbSortField = match ($sortField) {
            'date', 'created_at' => 'created_at',
            'usuario', 'usuario_nombre' => 'usuario_nombre',
            'permiso' => 'permiso',
            'nombre', 'name' => 'name',
            'details', 'metodo' => 'metodo',
            'status' => 'status',
            default => 'created_at',
        };

        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($dbSortField, $direction);

        // --- PAGINACIÓN (FIX NIVEL 9) ---
        // KTDataTable envía 'size'; soportamos 'pageSize' como respaldo y acotamos el rango
        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? max(1, min((int) $rawSize, 100)) : 10;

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
        // 1. Configuración de Paginación (FIX NIVEL 9)
        // Validamos is_numeric antes de castear a (int)
        $rawPage = $request->input('page', 1);
        $page = is_numeric($rawPage) ? (int) $rawPage : 1;

        $rawSize = $request->input('size', 2);
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 2;

        // 2. Consulta Optimizada a MongoDB
        $logs = AuditLog::where('usuario_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        // 3. Transformación Visual (Ahora con colores aleatorios)
        $timeline = $logs->getCollection()->transform(function ($log) {
            /** @var AuditLog $log */

            // 🎨 PALETA DE COLORES SOLICITADA
            $palette = ['green-500','warning', 'danger', 'primary', 'success'];

            // Selección Aleatoria del color
            $randomColor = $palette[array_rand($palette)];

            // Lógica de Íconos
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

            if (($log->status ?? 200) >= 400) {
                $icon = 'ki-shield-cross';
            }

            // FIX NIVEL 9: ID de Mongo seguro
            $rawId = $log->_id;
            $idStr = (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString')))
                ? (string) $rawId
                : 'unknown_id';

            return [
                'id' => $idStr,
                'date_display' => $log->created_at->format('d M, Y'),
                'time_exact' => $log->created_at->format('H:i'),
                'time_human' => $log->created_at->diffForHumans(),
                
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