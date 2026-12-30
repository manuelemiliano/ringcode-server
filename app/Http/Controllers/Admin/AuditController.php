<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Usuario;
use App\Services\Audit\AuditDashboardService;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\CorrelationContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditController extends Controller
{
    /**
     * 1. Tablero Ejecutivo y Salud de Auditoría (/administracion/auditoria/dashboard).
     */
    public function dashboard(AuditDashboardService $dashboardService): View
    {
        $health = $dashboardService->getHealthSummary();
        $pageTitle = 'Tablero de Auditoría y Salud';

        return view('admin.auditoria.dashboard', compact('health', 'pageTitle'));
    }

    /**
     * Verificación bajo demanda de la cadena criptográfica HMAC-SHA256.
     */
    public function verifyIntegrity(Request $request, AuditIntegrityService $integrityService): JsonResponse
    {
        $rawLimit = $request->input('limit', 1000);
        $limit = is_numeric($rawLimit) ? max(1, min(10000, (int) $rawLimit)) : 1000;

        try {
            $report = $integrityService->verifyMongoCollection($limit);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Error al verificar cadena HMAC en MongoDB: ' . $e->getMessage(),
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'report' => $report,
        ]);
    }

    /**
     * Re-inyección manual del respaldo cifrado en disco hacia MongoDB.
     */
    public function replayFallback(
        AuditFallbackStorage $fallbackStorage,
        AuditIntegrityService $integrityService,
    ): JsonResponse {
        $summary = $fallbackStorage->replayPending(500);
        if ($summary['replayed'] > 0) {
            $integrityService->forgetCachedLastHash();
        }

        return response()->json([
            'ok' => $summary['failed'] === 0,
            'summary' => $summary,
        ]);
    }

    /**
     * 2. Explorador Forense Unificado (/administracion/auditoria/bitacora y /auditoria).
     */
    public function index(Request $request): View
    {
        $preselectedUser = null;
        if ($request->filled('user_id')) {
            $rawUserId = $request->input('user_id');
            if (is_numeric($rawUserId)) {
                $preselectedUser = Usuario::find((int) $rawUserId);
            }
        }

        $modules = Permission::query()
            ->select('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->filter(static fn (mixed $m): bool => is_string($m) && $m !== '')
            ->values();

        $channels = ['web', 'api_rest', 'api_soap', 'webhook', 'worker', 'cli'];

        $filters = [
            'correlation_id' => $this->queryString($request, 'correlation_id'),
            'modulo' => $this->queryString($request, 'modulo'),
            'permiso' => $this->queryString($request, 'permiso'),
            'canal' => $this->queryString($request, 'canal'),
            'ip' => $this->queryString($request, 'ip'),
            'legal_hold' => $this->queryString($request, 'legal_hold'),
            'date_from' => $this->queryString($request, 'date_from'),
            'date_to' => $this->queryString($request, 'date_to'),
        ];

        $pageTitle = 'Explorador Forense de Auditoría';

        return view('admin.auditoria.index', compact(
            'preselectedUser',
            'modules',
            'channels',
            'filters',
            'pageTitle',
        ));
    }

    /**
     * API KTDataTable Server-Side (MongoDB) con filtros forenses avanzados.
     */
    public function data(Request $request): JsonResponse
    {
        $query = $this->buildFilteredQuery($request);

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
            'modulo' => 'accion.modulo',
            'canal' => 'canal',
            'nombre', 'name' => 'name',
            'details', 'metodo' => 'metodo',
            'status' => 'status',
            default => 'created_at',
        };

        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($dbSortField, $direction);

        // --- PAGINACIÓN ---
        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? max(1, min((int) $rawSize, 100)) : 10;

        $logs = $query->paginate($perPage);

        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, AuditLog> $logs */
        $data = $logs->getCollection()->transform(function (AuditLog $log): array {
            $idStr = $this->stringifyMongoId($log->_id);
            $urlStr = (string) $log->url;

            $accion = is_array($log->accion) ? $log->accion : [];
            $politica = is_array($log->politica_aplicada) ? $log->politica_aplicada : [];
            $datos = is_array($log->datos) ? $log->datos : [];
            $integridad = is_array($log->integridad) ? $log->integridad : [];

            $camposModificados = is_array($datos['campos_modificados'] ?? null)
                ? $datos['campos_modificados']
                : [];

            $createdAt = $log->created_at;

            return [
                'id' => $idStr,
                'event_uuid' => is_string($log->event_uuid) ? $log->event_uuid : null,
                'correlation_id' => is_string($log->correlation_id) ? $log->correlation_id : null,
                'canal' => is_string($log->canal) && $log->canal !== '' ? $log->canal : 'web',
                'usuario' => $log->usuario_nombre ?? 'Invitado',
                'permiso' => $log->permiso ?? (is_string($accion['permiso'] ?? null) ? $accion['permiso'] : '-'),
                'modulo' => is_string($accion['modulo'] ?? null) ? $accion['modulo'] : '-',
                'nombre' => $log->name ?? (is_string($accion['nombre'] ?? null) ? $accion['nombre'] : '-'),
                'metodo' => $log->metodo,
                'url' => Str::limit($urlStr, 45),
                'full_url' => $urlStr,
                'ip' => $log->ip,
                'status' => $log->status ?? 200,
                'modo_captura' => is_string($politica['modo_captura'] ?? null) ? $politica['modo_captura'] : 'legacy',
                'has_diff' => $camposModificados !== [],
                'campos_modificados_count' => count($camposModificados),
                'legal_hold' => (bool) $log->legal_hold,
                'has_hmac' => is_string($integridad['hash'] ?? null) && $integridad['hash'] !== '',
                'payload_json' => json_encode($log->payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'date' => $createdAt->format('d/m/Y H:i:s'),
                'date_human' => $createdAt->diffForHumans(),
                'show_url' => route('admin.auditoria.show', $idStr),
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
     * 3. Inspector de Evento y Comparador Diff (/administracion/auditoria/bitacora/{id}).
     * Registra automáticamente el evento `audit.record.inspected`.
     */
    public function show(Request $request, string $id, AuditIntegrityService $integrityService): View
    {
        $log = $this->findAuditRecordOrFail($id);
        $inspection = $this->buildInspectionPayload($log, $integrityService);

        $this->dispatchMetaAuditEvent($request, 'audit.record.inspected', 'Inspección de registro de auditoría', [
            'inspected_record_id' => $inspection['id'],
            'inspected_event_uuid' => $inspection['event_uuid'],
            'inspected_correlation_id' => $inspection['correlation_id'],
        ]);

        $pageTitle = 'Inspector Forense de Evento';

        return view('admin.auditoria.show', [
            'record' => $inspection,
            'pageTitle' => $pageTitle,
        ]);
    }

    /**
     * Detalle JSON del evento para inspección en Modal/Drawer (audita `audit.record.inspected`).
     */
    public function inspectJson(Request $request, string $id, AuditIntegrityService $integrityService): JsonResponse
    {
        $log = $this->findAuditRecordOrFail($id);
        $inspection = $this->buildInspectionPayload($log, $integrityService);

        $this->dispatchMetaAuditEvent($request, 'audit.record.inspected', 'Inspección rápida de registro de auditoría', [
            'inspected_record_id' => $inspection['id'],
            'inspected_event_uuid' => $inspection['event_uuid'],
            'inspected_correlation_id' => $inspection['correlation_id'],
            'mode' => 'modal_json',
        ]);

        return response()->json($inspection);
    }

    /**
     * Exportación CSV o JSON de eventos filtrados (audita `audit.record.exported`).
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $rawFormat = $request->input('format', 'csv');
        $format = is_string($rawFormat) && strtolower($rawFormat) === 'json' ? 'json' : 'csv';

        $query = $this->buildFilteredQuery($request)->orderBy('created_at', 'desc')->limit(5000);
        /** @var \Illuminate\Database\Eloquent\Collection<int, AuditLog> $records */
        $records = $query->get();

        $this->dispatchMetaAuditEvent($request, 'audit.record.exported', 'Exportación de bitácora forense', [
            'format' => $format,
            'exported_count' => $records->count(),
            'filters' => array_filter([
                'search' => $this->queryString($request, 'search'),
                'correlation_id' => $this->queryString($request, 'correlation_id'),
                'modulo' => $this->queryString($request, 'modulo'),
                'permiso' => $this->queryString($request, 'permiso'),
                'canal' => $this->queryString($request, 'canal'),
                'ip' => $this->queryString($request, 'ip'),
                'legal_hold' => $this->queryString($request, 'legal_hold'),
                'date_from' => $this->queryString($request, 'date_from'),
                'date_to' => $this->queryString($request, 'date_to'),
            ], static fn (string $v): bool => $v !== ''),
        ]);

        $filename = 'auditoria_' . now()->format('Ymd_His') . '.' . $format;

        if ($format === 'json') {
            $items = $records->map(function (AuditLog $log): array {
                return $log->toArray();
            })->values()->all();

            return response()->streamDownload(static function () use ($items): void {
                echo json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }, $filename, ['Content-Type' => 'application/json; charset=utf-8']);
        }

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'ID',
                'Event UUID',
                'Correlation ID',
                'Fecha (UTC)',
                'Canal',
                'Usuario',
                'Permiso',
                'Módulo',
                'Método',
                'URL',
                'IP',
                'Status',
                'Legal Hold',
                'HMAC',
            ]);

            foreach ($records as $log) {
                $accion = is_array($log->accion) ? $log->accion : [];
                $integridad = is_array($log->integridad) ? $log->integridad : [];

                fputcsv($handle, [
                    $this->stringifyMongoId($log->_id),
                    (string) ($log->event_uuid ?? ''),
                    (string) ($log->correlation_id ?? ''),
                    $log->created_at->toIso8601String(),
                    (string) ($log->canal ?? 'web'),
                    (string) ($log->usuario_nombre ?? 'Invitado'),
                    (string) ($log->permiso ?? ''),
                    is_string($accion['modulo'] ?? null) ? $accion['modulo'] : '',
                    (string) $log->metodo,
                    (string) $log->url,
                    (string) $log->ip,
                    (string) ($log->status ?? 200),
                    $log->legal_hold ? 'true' : 'false',
                    is_string($integridad['hash'] ?? null) ? $integridad['hash'] : '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * API para el Timeline Fancy del Modal de usuario (Paginado).
     */
    public function userTimeline(Request $request, int $userId): JsonResponse
    {
        $rawPage = $request->input('page', 1);
        $page = is_numeric($rawPage) ? (int) $rawPage : 1;

        $rawSize = $request->input('size', 2);
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 2;

        $logs = AuditLog::where('usuario_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $timeline = $logs->getCollection()->transform(function (AuditLog $log): array {
            $palette = ['green-500', 'warning', 'danger', 'primary', 'success'];
            $randomColor = $palette[array_rand($palette)];

            $icon = 'ki-information-2';
            $metodo = strtoupper($log->metodo ?? '');

            if (in_array($metodo, ['DELETE', 'DESTROY'], true)) {
                $icon = 'ki-trash';
            } elseif (in_array($metodo, ['POST', 'CREATE', 'STORE'], true)) {
                $icon = 'ki-plus-square';
            } elseif (in_array($metodo, ['PUT', 'PATCH', 'UPDATE'], true)) {
                $icon = 'ki-pencil';
            } elseif ($log->permiso === 'login') {
                $icon = 'ki-entrance-left';
            }

            if (($log->status ?? 200) >= 400) {
                $icon = 'ki-shield-cross';
            }

            return [
                'id' => $this->stringifyMongoId($log->_id),
                'date_display' => $log->created_at->format('d M, Y'),
                'time_exact' => $log->created_at->format('H:i'),
                'time_human' => $log->created_at->diffForHumans(),
                'description' => $log->name ?? $log->permiso,
                'detail' => Str::limit($log->url ?? '', 60),
                'style' => [
                    'color' => $randomColor,
                    'icon' => $icon,
                ],
            ];
        });

        return response()->json([
            'items' => $timeline,
            'next_page' => $logs->hasMorePages() ? $page + 1 : null,
            'current_page' => $page,
        ]);
    }

    /**
     * Construye el query MongoDB aplicando todos los filtros forenses.
     *
     * @return \Illuminate\Database\Eloquent\Builder<AuditLog>
     */
    private function buildFilteredQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $query = AuditLog::query();

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        if ($search !== '') {
            if (str_starts_with($search, 'uid:')) {
                $userId = substr($search, 4);
                $query->where('usuario_id', (int) $userId);
            } elseif (str_starts_with($search, 'cid:')) {
                $cid = trim(substr($search, 4));
                if ($cid !== '') {
                    $query->where('correlation_id', $cid);
                }
            } else {
                $query->where(function ($q) use ($search): void {
                    /** @var \Illuminate\Database\Eloquent\Builder<AuditLog> $q */
                    $regex = new \MongoDB\BSON\Regex(preg_quote($search), 'i');
                    $q->where('usuario_nombre', 'regex', $regex)
                        ->orWhere('permiso', 'regex', $regex)
                        ->orWhere('correlation_id', 'regex', $regex)
                        ->orWhere('accion.modulo', 'regex', $regex)
                        ->orWhere('url', 'regex', $regex)
                        ->orWhere('ip', 'regex', $regex);
                });
            }
        }

        $correlationId = $this->queryString($request, 'correlation_id');
        if ($correlationId !== '') {
            $query->where('correlation_id', $correlationId);
        }

        $rawUserId = $request->input('usuario_id');
        if (is_numeric($rawUserId)) {
            $query->where('usuario_id', (int) $rawUserId);
        }

        $modulo = $this->queryString($request, 'modulo');
        if ($modulo !== '') {
            $query->where('accion.modulo', $modulo);
        }

        $permiso = $this->queryString($request, 'permiso');
        if ($permiso !== '') {
            $regex = new \MongoDB\BSON\Regex(preg_quote($permiso), 'i');
            $query->where('permiso', 'regex', $regex);
        }

        $canal = $this->queryString($request, 'canal');
        if ($canal !== '') {
            $query->where('canal', $canal);
        }

        $ip = $this->queryString($request, 'ip');
        if ($ip !== '') {
            $query->where('ip', $ip);
        }

        $legalHold = $this->queryString($request, 'legal_hold');
        if ($legalHold === '1' || $legalHold === 'true') {
            $query->where('legal_hold', true);
        } elseif ($legalHold === '0' || $legalHold === 'false') {
            $query->where('legal_hold', '!=', true);
        }

        $dateFrom = $this->queryString($request, 'date_from');
        if ($dateFrom !== '') {
            try {
                $query->where('created_at', '>=', Carbon::parse($dateFrom)->startOfDay());
            } catch (\Throwable) {
                // Ignorar formato de fecha inválido
            }
        }

        $dateTo = $this->queryString($request, 'date_to');
        if ($dateTo !== '') {
            try {
                $query->where('created_at', '<=', Carbon::parse($dateTo)->endOfDay());
            } catch (\Throwable) {
                // Ignorar formato de fecha inválido
            }
        }

        return $query;
    }

    /**
     * Busca un documento en MongoDB por `_id` o `event_uuid`.
     */
    private function findAuditRecordOrFail(string $id): AuditLog
    {
        $log = AuditLog::find($id);
        if ($log instanceof AuditLog) {
            return $log;
        }

        $byUuid = AuditLog::where('event_uuid', $id)->first();
        if ($byUuid instanceof AuditLog) {
            return $byUuid;
        }

        abort(404, 'Registro de auditoría no encontrado.');
    }

    /**
     * Construye el modelo de vista / JSON para el Inspector de Evento y Comparador Diff.
     *
     * @return array<string, mixed>
     */
    private function buildInspectionPayload(AuditLog $log, AuditIntegrityService $integrityService): array
    {
        $rawArray = $log->toArray();
        $idStr = $this->stringifyMongoId($log->_id);

        $integridad = is_array($log->integridad) ? $log->integridad : [];
        $hasHmac = is_string($integridad['hash'] ?? null) && $integridad['hash'] !== '';
        $hmacValid = $hasHmac ? $integrityService->verifyDocument($rawArray) : null;

        $datos = is_array($log->datos) ? $log->datos : [];
        $politica = is_array($log->politica_aplicada) ? $log->politica_aplicada : [];
        $actor = is_array($log->actor) ? $log->actor : [];
        $accion = is_array($log->accion) ? $log->accion : [];

        $antes = is_array($datos['antes'] ?? null) ? $datos['antes'] : [];
        $despues = is_array($datos['despues'] ?? null) ? $datos['despues'] : [];
        $camposModificados = is_array($datos['campos_modificados'] ?? null) ? $datos['campos_modificados'] : [];
        $camposRedactados = is_array($politica['campos_redactados'] ?? null) ? $politica['campos_redactados'] : [];

        $diffRows = $this->buildDiffRows($antes, $despues, $camposModificados, $camposRedactados);

        // Hilo transversal por correlation_id (máximo 50 eventos relacionados)
        $relatedEvents = [];
        $correlationId = is_string($log->correlation_id) && $log->correlation_id !== '' ? $log->correlation_id : null;
        if ($correlationId !== null) {
            /** @var \Illuminate\Database\Eloquent\Collection<int, AuditLog> $thread */
            $thread = AuditLog::where('correlation_id', $correlationId)
                ->orderBy('created_at', 'asc')
                ->limit(50)
                ->get();

            foreach ($thread as $item) {
                $itemId = $this->stringifyMongoId($item->_id);
                $relatedEvents[] = [
                    'id' => $itemId,
                    'is_current' => $itemId === $idStr,
                    'canal' => is_string($item->canal) ? $item->canal : 'web',
                    'permiso' => (string) ($item->permiso ?? '-'),
                    'metodo' => (string) $item->metodo,
                    'status' => $item->status ?? 200,
                    'date' => $item->created_at->format('d/m/Y H:i:s'),
                    'show_url' => route('admin.auditoria.show', $itemId),
                ];
            }
        }

        return [
            'id' => $idStr,
            'event_uuid' => is_string($log->event_uuid) ? $log->event_uuid : null,
            'correlation_id' => $correlationId,
            'canal' => is_string($log->canal) && $log->canal !== '' ? $log->canal : 'web',
            'legal_hold' => (bool) $log->legal_hold,
            'created_at' => $log->created_at->format('d/m/Y H:i:s T'),
            'retencion_hasta' => $log->retencion_hasta?->format('d/m/Y H:i:s T'),
            'actor' => [
                'usuario_id' => $actor['usuario_id'] ?? $log->usuario_id,
                'usuario_nombre' => $actor['usuario_nombre'] ?? ($log->usuario_nombre ?? 'Invitado'),
                'rol_activo' => $actor['rol_activo'] ?? null,
                'ip' => $actor['ip'] ?? $log->ip,
                'user_agent' => $actor['user_agent'] ?? $log->user_agent,
            ],
            'accion' => [
                'permiso' => $accion['permiso'] ?? $log->permiso,
                'nombre' => $accion['nombre'] ?? $log->name,
                'modulo' => $accion['modulo'] ?? '-',
                'metodo' => $accion['metodo'] ?? $log->metodo,
                'url' => $accion['url'] ?? $log->url,
                'status' => $accion['status'] ?? ($log->status ?? 200),
            ],
            'politica_aplicada' => [
                'policy_id' => $politica['policy_id'] ?? null,
                'fuente' => $politica['fuente'] ?? 'legacy',
                'modo_captura' => $politica['modo_captura'] ?? 'legacy',
                'campos_redactados' => $camposRedactados,
            ],
            'integridad' => [
                'has_hmac' => $hasHmac,
                'valid' => $hmacValid,
                'algoritmo' => is_string($integridad['algoritmo'] ?? null) ? $integridad['algoritmo'] : null,
                'prev_hash' => is_string($integridad['prev_hash'] ?? null) ? $integridad['prev_hash'] : null,
                'hash' => is_string($integridad['hash'] ?? null) ? $integridad['hash'] : null,
            ],
            'diff_rows' => $diffRows,
            'entidades' => is_array($datos['entidades'] ?? null) ? $datos['entidades'] : [],
            'payload_json' => json_encode($datos['payload'] ?? ($log->payload ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'raw_bson_json' => json_encode($rawArray, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'related_events' => $relatedEvents,
        ];
    }

    /**
     * Construye filas para la tabla comparativa de 3 columnas (Campo, Valor Anterior, Valor Nuevo).
     *
     * @param array<mixed, mixed> $antes
     * @param array<mixed, mixed> $despues
     * @param array<mixed, mixed> $camposModificados
     * @param array<mixed, mixed> $camposRedactados
     * @return list<array{campo: string, antes: string, despues: string, tipo: string, redactado: bool}>
     */
    private function buildDiffRows(
        array $antes,
        array $despues,
        array $camposModificados,
        array $camposRedactados,
    ): array {
        $redactedLookup = [];
        foreach ($camposRedactados as $r) {
            if (is_string($r)) {
                $redactedLookup[strtolower($r)] = true;
            }
        }

        $keys = [];
        foreach ($camposModificados as $field) {
            if (is_string($field) && $field !== '') {
                $keys[] = $field;
            }
        }
        foreach (array_merge(array_keys($antes), array_keys($despues)) as $k) {
            $kStr = (string) $k;
            if (! in_array($kStr, $keys, true)) {
                $keys[] = $kStr;
            }
        }

        $rows = [];
        foreach ($keys as $campo) {
            $hasBefore = array_key_exists($campo, $antes);
            $hasAfter = array_key_exists($campo, $despues);
            $isRedacted = isset($redactedLookup[strtolower($campo)]);

            $tipo = match (true) {
                ! $hasBefore && $hasAfter => 'added',
                $hasBefore && ! $hasAfter => 'removed',
                default => 'modified',
            };

            $rows[] = [
                'campo' => $campo,
                'antes' => $hasBefore ? $this->formatDiffValue($antes[$campo]) : '—',
                'despues' => $hasAfter ? $this->formatDiffValue($despues[$campo]) : '—',
                'tipo' => $tipo,
                'redactado' => $isRedacted,
            ];
        }

        return $rows;
    }

    private function formatDiffValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : '[complejo]';
    }

    /**
     * Auditoría obligatoria de consultas e exportaciones sobre la bitácora forense (ISO 27001 / SOC 2).
     *
     * @param array<string, mixed> $payload
     */
    private function dispatchMetaAuditEvent(
        Request $request,
        string $eventKey,
        string $name,
        array $payload,
    ): void {
        /** @var Usuario|null $user */
        $user = auth()->user();

        ProcessAuditLog::dispatch([
            'correlation_id' => app(CorrelationContext::class)->current(),
            'canal' => 'web',
            'usuario_id' => $user?->id,
            'usuario_nombre' => $user !== null ? $user->usuario : 'Invitado',
            'permiso' => $eventKey,
            'event_key' => $eventKey,
            'modulo' => 'Auditoría',
            'name' => $name,
            'url' => $request->fullUrl(),
            'metodo' => $request->method(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 200,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    private function queryString(Request $request, string $key): string
    {
        $raw = $request->input($key);

        return is_string($raw) ? trim($raw) : '';
    }

    private function stringifyMongoId(mixed $rawId): string
    {
        if (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString'))) {
            return (string) $rawId;
        }

        return 'unknown_id';
    }
}
