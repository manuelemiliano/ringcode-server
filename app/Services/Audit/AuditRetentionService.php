<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\ConfiguracionSistema;
use App\Models\LoginLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;

/**
 * Gobierna la retención granular de auditoría y la inmunidad de registros bajo Legal Hold.
 *
 * - Respeta `retencion_hasta` por documento (esquema v2).
 * - Aplica respaldo global (`security_log_retention_days`) a documentos legados sin `retencion_hasta`.
 * - Excluye estrictamente cualquier documento con `legal_hold = true`.
 */
class AuditRetentionService
{
    /**
     * Resuelve los días de retención globales configurados en configuracion_sistema.
     */
    public function globalRetentionDays(): int
    {
        $defaultRaw = config('audit.defaults.retention_days', 1825);
        $default = is_numeric($defaultRaw) && (int) $defaultRaw > 0 ? (int) $defaultRaw : 1825;

        $raw = ConfiguracionSistema::getValor('security_log_retention_days', $default);

        return is_numeric($raw) ? (int) $raw : $default;
    }

    /**
     * Construye el filtro MongoDB canónico para documentos elegibles de purga:
     * - legal_hold != true (inmunidad absoluta para Legal Hold)
     * - retencion_hasta < now  OR  (sin retencion_hasta AND created_at < fallbackCutoff)
     *
     * @return array<string, mixed>
     */
    public function buildMongoPruneFilter(Carbon $now, Carbon $fallbackCutoff): array
    {
        $nowBson = new UTCDateTime($now->utc()->getTimestampMs());
        $cutoffBson = new UTCDateTime($fallbackCutoff->utc()->getTimestampMs());

        return [
            'legal_hold' => ['$ne' => true],
            '$or' => [
                [
                    'retencion_hasta' => ['$lt' => $nowBson],
                ],
                [
                    '$and' => [
                        [
                            '$or' => [
                                ['retencion_hasta' => ['$exists' => false]],
                                ['retencion_hasta' => null],
                            ],
                        ],
                        [
                            'created_at' => ['$lt' => $cutoffBson],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Filtro MongoDB para contabilizar documentos vencidos pero protegidos por Legal Hold.
     *
     * @return array<string, mixed>
     */
    public function buildLegalHoldProtectedFilter(Carbon $now, Carbon $fallbackCutoff): array
    {
        $nowBson = new UTCDateTime($now->utc()->getTimestampMs());
        $cutoffBson = new UTCDateTime($fallbackCutoff->utc()->getTimestampMs());

        return [
            'legal_hold' => true,
            '$or' => [
                [
                    'retencion_hasta' => ['$lt' => $nowBson],
                ],
                [
                    '$and' => [
                        [
                            '$or' => [
                                ['retencion_hasta' => ['$exists' => false]],
                                ['retencion_hasta' => null],
                            ],
                        ],
                        [
                            'created_at' => ['$lt' => $cutoffBson],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Vista previa de purga sin eliminar datos (útil para --dry-run y Fase 5 UI).
     *
     * @return array{
     *     retention_days: int,
     *     fallback_cutoff: Carbon,
     *     sql_login_logs_eligible: int,
     *     mongo_eligible: int,
     *     mongo_legal_hold_protected: int
     * }
     */
    public function previewPrune(?Carbon $now = null, ?Collection $mongoCollection = null): array
    {
        $referenceNow = ($now ?? Carbon::now())->copy()->utc();
        $retentionDays = $this->globalRetentionDays();
        if ($retentionDays <= 0) {
            throw new \InvalidArgumentException('Configuración de retención inválida (0 o menos).');
        }

        $fallbackCutoff = $referenceNow->copy()->subDays($retentionDays);
        $sqlEligible = LoginLog::query()->where('created_at', '<', $fallbackCutoff)->count();

        $collection = $mongoCollection ?? $this->resolvePruneCollection();
        $pruneFilter = $this->buildMongoPruneFilter($referenceNow, $fallbackCutoff);
        $protectedFilter = $this->buildLegalHoldProtectedFilter($referenceNow, $fallbackCutoff);

        return [
            'retention_days' => $retentionDays,
            'fallback_cutoff' => $fallbackCutoff,
            'sql_login_logs_eligible' => $sqlEligible,
            'mongo_eligible' => $collection->countDocuments($pruneFilter),
            'mongo_legal_hold_protected' => $collection->countDocuments($protectedFilter),
        ];
    }

    /**
     * Ejecuta la purga segmentada en MariaDB/PostgreSQL (`login_logs`) y MongoDB (`audit_logs`)
     * respetando `retencion_hasta` y excluyendo `legal_hold = true`.
     *
     * @return array{
     *     retention_days: int,
     *     fallback_cutoff: Carbon,
     *     deleted_sql: int,
     *     deleted_mongo: int,
     *     mongo_legal_hold_protected: int
     * }
     */
    public function executePrune(?Carbon $now = null, ?Collection $mongoCollection = null): array
    {
        $referenceNow = ($now ?? Carbon::now())->copy()->utc();
        $retentionDays = $this->globalRetentionDays();
        if ($retentionDays <= 0) {
            throw new \InvalidArgumentException('Configuración de retención inválida (0 o menos).');
        }

        $fallbackCutoff = $referenceNow->copy()->subDays($retentionDays);

        $rawDeletedSql = LoginLog::query()->where('created_at', '<', $fallbackCutoff)->delete();
        $deletedSql = is_numeric($rawDeletedSql) ? (int) $rawDeletedSql : 0;

        $collection = $mongoCollection ?? $this->resolvePruneCollection();
        $pruneFilter = $this->buildMongoPruneFilter($referenceNow, $fallbackCutoff);
        $protectedFilter = $this->buildLegalHoldProtectedFilter($referenceNow, $fallbackCutoff);

        $protectedCount = $collection->countDocuments($protectedFilter);
        $deleteResult = $collection->deleteMany($pruneFilter);
        $deletedMongo = $deleteResult->getDeletedCount();

        return [
            'retention_days' => $retentionDays,
            'fallback_cutoff' => $fallbackCutoff,
            'deleted_sql' => $deletedSql,
            'deleted_mongo' => $deletedMongo,
            'mongo_legal_hold_protected' => $protectedCount,
        ];
    }

    private function resolvePruneCollection(): Collection
    {
        $connRaw = config('audit.mongodb.prune_connection', config('audit.mongodb.connection', 'mongodb'));
        $connName = is_string($connRaw) && $connRaw !== '' ? $connRaw : 'mongodb';

        $colRaw = config('audit.mongodb.collection', 'audit_logs');
        $colName = is_string($colRaw) && $colRaw !== '' ? $colRaw : 'audit_logs';

        $connection = DB::connection($connName);
        if (! $connection instanceof Connection) {
            throw new \RuntimeException(sprintf('La conexión "%s" no es una conexión válida de MongoDB.', $connName));
        }

        return $connection->getDatabase()->selectCollection($colName);
    }
}
