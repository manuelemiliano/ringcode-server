<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use App\Models\Permission;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Laravel\Connection;

/**
 * Métricas ejecutivas y de salud operativa del sistema de Auditoría Universal.
 */
class AuditDashboardService
{
    public function __construct(
        private readonly AuditFallbackStorage $fallbackStorage,
        private readonly AuditRetentionService $retentionService,
    ) {}

    /**
     * Recolecta KPIs de volumen, estado de colas Horizon/Redis, MongoDB, respaldo cifrado y políticas.
     *
     * @return array<string, mixed>
     */
    public function getHealthSummary(): array
    {
        $mongoMetrics = $this->collectMongoMetrics();
        $queueMetrics = $this->collectQueueAndRedisMetrics();
        $policyMetrics = $this->collectPolicyMetrics();

        return [
            'mongo' => $mongoMetrics,
            'queue' => $queueMetrics,
            'policies' => $policyMetrics,
            'fallback' => [
                'enabled' => $this->fallbackStorage->isEnabled(),
                'pending_count' => $this->fallbackStorage->countPending(),
                'directory' => $this->fallbackStorage->directory(),
            ],
            'retention' => [
                'global_days' => $this->retentionService->globalRetentionDays(),
            ],
            'integrity' => [
                'enabled' => (bool) config('audit.integrity.enabled', true),
                'algorithm' => AuditIntegrityService::ALGORITHM,
            ],
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     connected: bool,
     *     error: string|null,
     *     total: int,
     *     today: int,
     *     last_24h: int,
     *     last_7_days: int,
     *     legal_hold_count: int,
     *     signed_count: int,
     *     daily_series: list<array{date: string, count: int}>,
     *     by_channel: list<array{canal: string, count: int}>
     * }
     */
    private function collectMongoMetrics(): array
    {
        $empty = [
            'connected' => false,
            'error' => null,
            'total' => 0,
            'today' => 0,
            'last_24h' => 0,
            'last_7_days' => 0,
            'legal_hold_count' => 0,
            'signed_count' => 0,
            'daily_series' => [],
            'by_channel' => [],
        ];

        $connRaw = config('audit.mongodb.connection', 'mongodb');
        $connName = is_string($connRaw) && $connRaw !== '' ? $connRaw : 'mongodb';
        $colRaw = config('audit.mongodb.collection', 'audit_logs');
        $colName = is_string($colRaw) && $colRaw !== '' ? $colRaw : 'audit_logs';

        $dsn = config("database.connections.{$connName}.dsn");
        $host = config("database.connections.{$connName}.host");
        if ((! is_string($dsn) || $dsn === '') && (! is_string($host) || $host === '')) {
            $empty['error'] = 'Conexión MongoDB no configurada.';

            return $empty;
        }

        try {
            $connection = DB::connection($connName);
            if (! $connection instanceof Connection) {
                $empty['error'] = 'Conexión MongoDB inválida.';

                return $empty;
            }

            $collection = $connection->getDatabase()->selectCollection($colName);
            $now = Carbon::now('UTC');
            $startOfDay = new UTCDateTime($now->copy()->startOfDay()->getTimestampMs());
            $minus24h = new UTCDateTime($now->copy()->subHours(24)->getTimestampMs());
            $minus7d = new UTCDateTime($now->copy()->subDays(6)->startOfDay()->getTimestampMs());

            $total = $collection->countDocuments([]);
            $today = $collection->countDocuments(['created_at' => ['$gte' => $startOfDay]]);
            $last24h = $collection->countDocuments(['created_at' => ['$gte' => $minus24h]]);
            $last7d = $collection->countDocuments(['created_at' => ['$gte' => $minus7d]]);
            $legalHoldCount = $collection->countDocuments(['legal_hold' => true]);
            $signedCount = $collection->countDocuments(['integridad.hash' => ['$exists' => true]]);

            // Serie diaria de los últimos 7 días
            $dailyMap = [];
            for ($i = 6; $i >= 0; $i--) {
                $dayKey = $now->copy()->subDays($i)->format('Y-m-d');
                $dailyMap[$dayKey] = 0;
            }

            $dailyCursor = $collection->aggregate([
                ['$match' => ['created_at' => ['$gte' => $minus7d]]],
                [
                    '$group' => [
                        '_id' => ['$dateToString' => ['format' => '%Y-%m-%d', 'date' => '$created_at']],
                        'count' => ['$sum' => 1],
                    ],
                ],
                ['$sort' => ['_id' => 1]],
            ]);

            foreach ($dailyCursor as $row) {
                $rowArr = $row instanceof \MongoDB\Model\BSONDocument ? $row->getArrayCopy() : (array) $row;
                $day = is_string($rowArr['_id'] ?? null) ? $rowArr['_id'] : null;
                $cnt = is_numeric($rowArr['count'] ?? null) ? (int) $rowArr['count'] : 0;
                if ($day !== null && array_key_exists($day, $dailyMap)) {
                    $dailyMap[$day] = $cnt;
                }
            }

            $dailySeries = [];
            foreach ($dailyMap as $date => $count) {
                $dailySeries[] = ['date' => $date, 'count' => $count];
            }

            // Distribución por canal
            $byChannel = [];
            $channelCursor = $collection->aggregate([
                [
                    '$group' => [
                        '_id' => ['$ifNull' => ['$canal', 'web']],
                        'count' => ['$sum' => 1],
                    ],
                ],
                ['$sort' => ['count' => -1]],
                ['$limit' => 8],
            ]);

            foreach ($channelCursor as $row) {
                $rowArr = $row instanceof \MongoDB\Model\BSONDocument ? $row->getArrayCopy() : (array) $row;
                $canal = is_string($rowArr['_id'] ?? null) && $rowArr['_id'] !== '' ? $rowArr['_id'] : 'web';
                $cnt = is_numeric($rowArr['count'] ?? null) ? (int) $rowArr['count'] : 0;
                $byChannel[] = ['canal' => $canal, 'count' => $cnt];
            }

            return [
                'connected' => true,
                'error' => null,
                'total' => $total,
                'today' => $today,
                'last_24h' => $last24h,
                'last_7_days' => $last7d,
                'legal_hold_count' => $legalHoldCount,
                'signed_count' => $signedCount,
                'daily_series' => $dailySeries,
                'by_channel' => $byChannel,
            ];
        } catch (\Throwable $e) {
            $empty['error'] = $e->getMessage();

            return $empty;
        }
    }

    /**
     * @return array{
     *     redis_connected: bool,
     *     queue_name: string,
     *     pending_jobs: int,
     *     failed_jobs: int
     * }
     */
    private function collectQueueAndRedisMetrics(): array
    {
        $queueRaw = config('audit.queue', 'auditoria');
        $queueName = is_string($queueRaw) && $queueRaw !== '' ? $queueRaw : 'auditoria';

        $redisConnected = false;
        $pendingJobs = 0;

        try {
            $conn = Redis::connection();
            $conn->ping();
            $redisConnected = true;

            $len = $conn->llen("queues:{$queueName}");
            $pendingJobs = is_numeric($len) ? (int) $len : 0;
        } catch (\Throwable) {
            $redisConnected = false;
        }

        $failedJobs = 0;
        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobs = DB::table('failed_jobs')
                    ->where('queue', $queueName)
                    ->count();
            }
        } catch (\Throwable) {
            $failedJobs = 0;
        }

        return [
            'redis_connected' => $redisConnected,
            'queue_name' => $queueName,
            'pending_jobs' => $pendingJobs,
            'failed_jobs' => $failedJobs,
        ];
    }

    /**
     * @return array{
     *     total: int,
     *     active: int,
     *     by_scope: array<string, int>,
     *     auditable_permissions: int
     * }
     */
    private function collectPolicyMetrics(): array
    {
        $byScope = [];
        foreach (AuditPolicyScope::values() as $scope) {
            $byScope[$scope] = 0;
        }

        $total = 0;
        $active = 0;
        $auditablePermissions = 0;

        try {
            if (Schema::hasTable('audit_policies')) {
                $total = AuditPolicy::query()->count();
                $active = AuditPolicy::query()->active()->count();

                $grouped = AuditPolicy::query()
                    ->selectRaw('scope_type, count(*) as aggregate_count')
                    ->groupBy('scope_type')
                    ->get();

                foreach ($grouped as $row) {
                    $rawScope = $row->getRawOriginal('scope_type');
                    $scopeKey = is_string($rawScope) ? $rawScope : null;
                    $cnt = $row->getAttribute('aggregate_count');
                    if ($scopeKey !== null && array_key_exists($scopeKey, $byScope) && is_numeric($cnt)) {
                        $byScope[$scopeKey] = (int) $cnt;
                    }
                }
            }

            if (Schema::hasTable('permissions')) {
                $auditablePermissions = Permission::query()->where('auditable', true)->count();
            }
        } catch (\Throwable) {
            // Silencioso en caso de tabla aún no migrada
        }

        return [
            'total' => $total,
            'active' => $active,
            'by_scope' => $byScope,
            'auditable_permissions' => $auditablePermissions,
        ];
    }
}
