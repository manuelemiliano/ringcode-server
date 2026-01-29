<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemErrorLog;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;

class SystemErrorController extends Controller
{
    public function index() : View
    {
        return view('admin.errors.index');
    }

public function data(Request $request) : JsonResponse
    {
        $query = SystemErrorLog::query();

        // ---------------------------------------------------------
        // 1. BÚSQUEDA (FIX: Leer 'search' directo)
        // ---------------------------------------------------------
        // Tu URL envía: &search=texto
        $search = $request->input('search') ?? $request->input('query') ?? $request->input('search.value');

        if (!empty($search)) {
            $query->where(function($q) use ($search) {
                // MongoDB Regex (Insensible a mayúsculas)
                // Escapamos caracteres especiales de regex por seguridad
                $regex = new \MongoDB\BSON\Regex(preg_quote($search), 'i');
                
                $q->where('message', 'regex', $regex)
                  ->orWhere('level_name', 'regex', $regex)
                  ->orWhere('extra.server_ip', 'regex', $regex);
            });
        }

        // ---------------------------------------------------------
        // 2. FILTROS EXTRA
        // ---------------------------------------------------------
        if ($level = $request->input('f_level')) {
            $query->where('level_name', $level);
        }
        
        // ... (Lógica de fechas se mantiene igual) ...

        // ---------------------------------------------------------
        // 3. ORDENAMIENTO
        // ---------------------------------------------------------
        $sortField = $request->input('sortField') ?? 'datetime';
        $sortOrder = $request->input('sortOrder') ?? 'desc';

        if (empty($sortField) || $sortField === 'null') $sortField = 'datetime';
        if (empty($sortOrder)) $sortOrder = 'desc';

        $query->orderBy($sortField, $sortOrder);

        // ---------------------------------------------------------
        // 4. PAGINACIÓN (FIX: Leer 'size' directo)
        // ---------------------------------------------------------
        // Tu URL envía: &size=5
        $perPage = $request->input('size') ?? $request->input('pageSize') ?? 10;
        $perPage = (int) $perPage; // Forzar entero

        // Ejecutar consulta
        $logs = $query->paginate($perPage);

        // ---------------------------------------------------------
        // 5. TRANSFORMACIÓN
        // ---------------------------------------------------------
        $data = $logs->getCollection()->transform(function ($log) {
            $context = $log->context ?? [];
            $exceptionData = $context['exception'] ?? $context;
            $userId = $context['userId'] ?? $log->extra['userId'] ?? null;

            return [
                'id' => (string) $log->_id,
                'date' => $log->datetime ? $log->datetime->format('d/m/Y H:i:s') : '-',
                'date_human' => $log->datetime ? $log->datetime->diffForHumans() : '',
                'level_name' => $log->level_name ?? 'INFO',
                'level_code' => $log->level ?? 200,
                'message' => \Illuminate\Support\Str::limit($log->message ?? '', 80),
                'full_message' => $log->message ?? '',
                'user_id' => $userId ? "ID: $userId" : 'Sistema',
                'server_ip' => $log->extra['server_ip'] ?? 'N/A', // Corregido para que coincida con tu JS
                'env' => $log->extra['env'] ?? 'N/A',
                'payload_json' => json_encode($exceptionData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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