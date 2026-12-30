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
        // 1. BÚSQUEDA (FIX NIVEL 9)
        // ---------------------------------------------------------
        // input devuelve mixed. Validamos explícitamente.
        $rawSearch = $request->input('search') ?? $request->input('query') ?? $request->input('search.value');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if (!empty($search)) {
            $query->where(function($q) use ($search) {
                // MongoDB Regex (Insensible a mayúsculas)
                // Ahora preg_quote recibe un string garantizado.
                $regex = new \MongoDB\BSON\Regex(preg_quote($search), 'i');
                
                $q->where('message', 'regex', $regex)
                  ->orWhere('level_name', 'regex', $regex)
                  ->orWhere('extra.server_ip', 'regex', $regex);
            });
        }

        // ---------------------------------------------------------
        // 2. FILTROS EXTRA
        // ---------------------------------------------------------
        $level = $request->input('f_level');
        if (is_string($level) && !empty($level)) {
            $query->where('level_name', $level);
        }
        
        // ---------------------------------------------------------
        // 3. ORDENAMIENTO (FIX NIVEL 9)
        // ---------------------------------------------------------
        $rawSort = $request->input('sortField');
        $sortField = is_string($rawSort) && $rawSort !== 'null' ? $rawSort : 'datetime';
        
        $rawOrder = $request->input('sortOrder');
        $sortOrder = is_string($rawOrder) ? $rawOrder : 'desc';

        // Validamos que sortField y sortOrder sean strings seguros antes de orderBy
        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortField, $direction);

        // ---------------------------------------------------------
        // 4. PAGINACIÓN (FIX NIVEL 9)
        // ---------------------------------------------------------
        $rawSize = $request->input('size') ?? $request->input('pageSize') ?? 10;
        // Validamos numérico antes de castear a int
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 10;

        // Ejecutar consulta
        $logs = $query->paginate($perPage);

        // ---------------------------------------------------------
        // 5. TRANSFORMACIÓN
        // ---------------------------------------------------------
        $data = $logs->getCollection()->transform(function ($log) {
            /** @var mixed $context */
            $context = $log->context ?? [];
            // Aseguramos array para acceso seguro
            $contextArr = is_array($context) ? $context : [];
            
            $exceptionData = $contextArr['exception'] ?? $contextArr;
            
            /** @var mixed $rawUserId */
            $rawUserId = $contextArr['userId'] ?? ($log->extra['userId'] ?? null);
            
            // Fix Nivel 9: userId mixed -> string seguro para interpolación
            $userIdStr = is_scalar($rawUserId) ? (string) $rawUserId : null;

            // Fix Nivel 9: _id mixed -> string seguro
            // Los IDs de Mongo suelen ser objetos, pero casteables.
            $rawId = $log->_id; 
            // Verificamos si es stringable o escalar
            $idStr = (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString')))
                ? (string) $rawId
                : 'unknown_id';

            // Mensajes seguros
            /** @var string $msg */
            $msg = $log->message ?? '';
            /** @var string $lvlName */
            $lvlName = $log->level_name ?? 'INFO';

            // Server IP (Array Access en 'extra' devuelve mixed)
            $serverIp = $log->extra['server_ip'] ?? 'N/A';

            return [
                'id' => $idStr,
                'date' => $log->datetime ? $log->datetime->format('d/m/Y H:i:s') : '-',
                'date_human' => $log->datetime ? $log->datetime->diffForHumans() : '',
                'level_name' => $lvlName,
                'level_code' => $log->level ?? 200,
                'message' => \Illuminate\Support\Str::limit($msg, 80),
                'full_message' => $msg,
                'user_id' => $userIdStr ? "ID: $userIdStr" : 'Sistema',
                'server_ip' => is_string($serverIp) ? $serverIp : 'N/A',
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