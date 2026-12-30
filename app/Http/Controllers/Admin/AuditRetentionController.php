<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditLog;
use App\Models\AuditPolicy;
use App\Models\Usuario;
use App\Services\Audit\AuditRetentionService;
use App\Services\Audit\CorrelationContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use MongoDB\BSON\ObjectId;
use MongoDB\Laravel\Connection;

class AuditRetentionController extends Controller
{
    /**
     * 5. Gobierno de Retención y Legal Hold (/administracion/auditoria/retencion).
     */
    public function index(AuditRetentionService $retentionService): View
    {
        $globalRetentionDays = $retentionService->globalRetentionDays();

        $policiesWithRetention = AuditPolicy::query()
            ->orderByDesc('legal_hold_default')
            ->orderBy('retention_days')
            ->get();

        $preview = null;
        $previewError = null;
        try {
            $preview = $retentionService->previewPrune();
        } catch (\Throwable $e) {
            $previewError = $e->getMessage();
        }

        $legalHoldRecords = [];
        $purgeHistory = [];

        try {
            /** @var \Illuminate\Database\Eloquent\Collection<int, AuditLog> $held */
            $held = AuditLog::where('legal_hold', true)
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();

            foreach ($held as $item) {
                $legalHoldRecords[] = [
                    'id' => $this->stringifyId($item->_id),
                    'correlation_id' => $item->correlation_id,
                    'permiso' => $item->permiso ?? '-',
                    'usuario' => $item->usuario_nombre ?? 'Invitado',
                    'created_at' => $item->created_at->format('d/m/Y H:i:s'),
                    'retencion_hasta' => $item->retencion_hasta?->format('d/m/Y') ?? 'Global',
                ];
            }

            /** @var \Illuminate\Database\Eloquent\Collection<int, AuditLog> $purges */
            $purges = AuditLog::where('permiso', 'audit.retention.pruned')
                ->orderBy('created_at', 'desc')
                ->limit(20)
                ->get();

            foreach ($purges as $purge) {
                $payload = is_array($purge->payload) ? $purge->payload : [];
                $purgeHistory[] = [
                    'id' => $this->stringifyId($purge->_id),
                    'date' => $purge->created_at->format('d/m/Y H:i:s'),
                    'actor' => $purge->usuario_nombre ?? 'SYSTEM',
                    'deleted_sql' => is_numeric($payload['deleted_sql'] ?? null) ? (int) $payload['deleted_sql'] : 0,
                    'deleted_mongo' => is_numeric($payload['deleted_mongo'] ?? null) ? (int) $payload['deleted_mongo'] : 0,
                    'protected' => is_numeric($payload['mongo_legal_hold_protected'] ?? null) ? (int) $payload['mongo_legal_hold_protected'] : 0,
                ];
            }
        } catch (\Throwable) {
            // MongoDB no disponible: degradación elegante
        }

        $pageTitle = 'Retención y Legal Hold';

        return view('admin.auditoria.retencion.index', compact(
            'globalRetentionDays',
            'policiesWithRetention',
            'preview',
            'previewError',
            'legalHoldRecords',
            'purgeHistory',
            'pageTitle',
        ));
    }

    /**
     * Vista previa AJAX de registros elegibles para depuración.
     */
    public function preview(AuditRetentionService $retentionService): JsonResponse
    {
        try {
            $preview = $retentionService->previewPrune();
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Error al calcular vista previa de purga: ' . $e->getMessage(),
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'preview' => [
                'retention_days' => $preview['retention_days'],
                'fallback_cutoff' => $preview['fallback_cutoff']->format('d/m/Y H:i:s'),
                'sql_login_logs_eligible' => $preview['sql_login_logs_eligible'],
                'mongo_eligible' => $preview['mongo_eligible'],
                'mongo_legal_hold_protected' => $preview['mongo_legal_hold_protected'],
            ],
        ]);
    }

    /**
     * Activa o desactiva Legal Hold sobre un documento `_id` o sobre todos los eventos de un `correlation_id`.
     */
    public function toggleLegalHold(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'string', 'in:record_id,correlation_id'],
            'target_value' => ['required', 'string', 'max:150'],
            'legal_hold' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var string $targetType */
        $targetType = $validated['target_type'];
        /** @var string $targetValue */
        $targetValue = trim((string) $validated['target_value']);
        $legalHold = (bool) $validated['legal_hold'];
        $reason = is_string($validated['reason'] ?? null) ? trim($validated['reason']) : null;

        try {
            $modified = $this->applyLegalHoldUpdate($targetType, $targetValue, $legalHold);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'No se pudo actualizar Legal Hold en MongoDB: ' . $e->getMessage(),
            ], 503);
        }

        /** @var Usuario|null $user */
        $user = auth()->user();

        ProcessAuditLog::dispatch([
            'correlation_id' => app(CorrelationContext::class)->current(),
            'canal' => 'web',
            'usuario_id' => $user?->id,
            'usuario_nombre' => $user !== null ? $user->usuario : 'Invitado',
            'permiso' => 'audit.retention.legal_hold_updated',
            'event_key' => 'audit.retention.legal_hold_updated',
            'modulo' => 'Auditoría',
            'name' => $legalHold ? 'Bloqueo Legal Hold aplicado' : 'Bloqueo Legal Hold liberado',
            'url' => $request->fullUrl(),
            'metodo' => $request->method(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 200,
            'payload' => [
                'target_type' => $targetType,
                'target_value' => $targetValue,
                'legal_hold' => $legalHold,
                'modified_count' => $modified,
                'reason' => $reason,
            ],
            'created_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'modified_count' => $modified,
            'legal_hold' => $legalHold,
        ]);
    }

    /**
     * Ejecuta la depuración granular desde la UI administrativa y audita la ejecución.
     */
    public function executePrune(Request $request, AuditRetentionService $retentionService): JsonResponse
    {
        try {
            $result = $retentionService->executePrune();
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Error al ejecutar la depuración: ' . $e->getMessage(),
            ], 503);
        }

        /** @var Usuario|null $user */
        $user = auth()->user();

        ProcessAuditLog::dispatch([
            'correlation_id' => app(CorrelationContext::class)->current(),
            'canal' => 'web',
            'usuario_id' => $user?->id,
            'usuario_nombre' => $user !== null ? $user->usuario : 'Invitado',
            'permiso' => 'audit.retention.pruned',
            'event_key' => 'audit.retention.pruned',
            'modulo' => 'Auditoría',
            'name' => 'Depuración manual de bitácoras',
            'url' => $request->fullUrl(),
            'metodo' => $request->method(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 200,
            'payload' => [
                'deleted_sql' => $result['deleted_sql'],
                'deleted_mongo' => $result['deleted_mongo'],
                'mongo_legal_hold_protected' => $result['mongo_legal_hold_protected'],
                'retention_days_global' => $result['retention_days'],
                'fallback_cutoff' => $result['fallback_cutoff']->toIso8601String(),
            ],
            'created_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'result' => [
                'deleted_sql' => $result['deleted_sql'],
                'deleted_mongo' => $result['deleted_mongo'],
                'mongo_legal_hold_protected' => $result['mongo_legal_hold_protected'],
            ],
        ]);
    }

    private function applyLegalHoldUpdate(string $targetType, string $targetValue, bool $legalHold): int
    {
        $connRaw = config('audit.mongodb.prune_connection', config('audit.mongodb.connection', 'mongodb'));
        $connName = is_string($connRaw) && $connRaw !== '' ? $connRaw : 'mongodb';
        $colRaw = config('audit.mongodb.collection', 'audit_logs');
        $colName = is_string($colRaw) && $colRaw !== '' ? $colRaw : 'audit_logs';

        $connection = DB::connection($connName);
        if (! $connection instanceof Connection) {
            throw new \RuntimeException('Conexión MongoDB inválida.');
        }

        $collection = $connection->getDatabase()->selectCollection($colName);

        if ($targetType === 'correlation_id') {
            $filter = ['correlation_id' => $targetValue];
        } else {
            $filter = preg_match('/^[a-f0-9]{24}$/i', $targetValue) === 1
                ? ['_id' => new ObjectId($targetValue)]
                : ['event_uuid' => $targetValue];
        }

        $res = $collection->updateMany($filter, ['$set' => ['legal_hold' => $legalHold]]);

        return $res->getModifiedCount();
    }

    private function stringifyId(mixed $rawId): string
    {
        if (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString'))) {
            return (string) $rawId;
        }

        return 'unknown_id';
    }
}
