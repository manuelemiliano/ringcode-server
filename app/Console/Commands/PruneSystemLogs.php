<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ProcessAuditLog;
use App\Services\Audit\AuditRetentionService;
use App\Services\Audit\CorrelationContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneSystemLogs extends Command
{
    /**
     * El nombre y firma del comando en consola.
     */
    protected $signature = 'privacy:prune-logs
                            {--dry-run : Muestra el conteo de registros elegibles sin eliminar datos}';

    /**
     * Descripción para php artisan list.
     */
    protected $description = 'Elimina logs vencidos respetando retencion_hasta por documento y protegiendo registros bajo Legal Hold.';

    /**
     * Ejecuta la consola.
     */
    public function handle(
        AuditRetentionService $retentionService,
        CorrelationContext $correlationContext,
    ): int {
        $correlationId = $correlationContext->ensure();
        $isDryRun = (bool) $this->option('dry-run');

        $this->info($isDryRun
            ? 'Iniciando vista previa (--dry-run) de depuración de logs...'
            : 'Iniciando proceso de depuración granular de logs...');

        try {
            if ($isDryRun) {
                $preview = $retentionService->previewPrune();

                $this->comment('Corte global de respaldo: ' . $preview['fallback_cutoff']->toDateTimeString() . " ({$preview['retention_days']} días)");
                $this->line(" -> SQL (login_logs) elegibles             : {$preview['sql_login_logs_eligible']}");
                $this->line(" -> MongoDB (audit_logs) elegibles         : {$preview['mongo_eligible']}");
                $this->line(" -> MongoDB protegidos por Legal Hold      : {$preview['mongo_legal_hold_protected']}");
                $this->info('Vista previa finalizada sin modificar registros.');

                return self::SUCCESS;
            }

            $result = $retentionService->executePrune();
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage() . ' Abortando para evitar borrado total.');

            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Error durante la depuración de logs: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->comment('Corte global de respaldo: ' . $result['fallback_cutoff']->toDateTimeString() . " ({$result['retention_days']} días)");
        $this->info(" -> {$result['deleted_sql']} registros eliminados de SQL (login_logs).");
        $this->info(" -> {$result['deleted_mongo']} documentos eliminados de MongoDB (respetando retencion_hasta).");
        $this->info(" -> {$result['mongo_legal_hold_protected']} documentos vencidos preservados por Legal Hold.");

        Log::info(
            sprintf(
                'Privacy Prune: %d logs SQL y %d logs Mongo eliminados (%d protegidos por Legal Hold). Corte respaldo: %s.',
                $result['deleted_sql'],
                $result['deleted_mongo'],
                $result['mongo_legal_hold_protected'],
                $result['fallback_cutoff']->toIso8601String(),
            ),
            ['correlation_id' => $correlationId],
        );

        // Registrar auditoría de la purga ejecutada (cumplimiento ISO 27001 / SOC 2)
        ProcessAuditLog::dispatch([
            'correlation_id' => $correlationId,
            'canal' => 'cli',
            'usuario_id' => null,
            'usuario_nombre' => 'SYSTEM (Retention)',
            'permiso' => 'audit.retention.pruned',
            'event_key' => 'audit.retention.pruned',
            'modulo' => 'Auditoría',
            'name' => 'Depuración programada de bitácoras',
            'url' => 'CLI',
            'metodo' => 'COMMAND',
            'ip' => '127.0.0.1',
            'user_agent' => 'Artisan',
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

        $this->info('Proceso completado exitosamente.');

        return self::SUCCESS;
    }
}
