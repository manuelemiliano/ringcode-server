<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use Illuminate\Console\Command;

class ReplayAuditFallback extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'audit:replay-fallback
                            {--limit=500 : Máximo de eventos cifrados a re-inyectar por ejecución}';

    /**
     * The console command description.
     */
    protected $description = 'Re-inyecta en MongoDB los registros de auditoría respaldados en disco cifrado tras una caída temporal.';

    public function handle(
        AuditFallbackStorage $fallbackStorage,
        AuditIntegrityService $integrityService,
    ): int {
        $pendingBefore = $fallbackStorage->countPending();

        if ($pendingBefore === 0) {
            $this->info('No hay registros de auditoría pendientes en respaldo cifrado.');

            return self::SUCCESS;
        }

        $rawLimit = $this->option('limit');
        $limit = is_numeric($rawLimit) ? max(1, (int) $rawLimit) : 500;

        $this->info("Procesando hasta {$limit} de {$pendingBefore} registros en respaldo cifrado...");

        $summary = $fallbackStorage->replayPending($limit);

        if ($summary['replayed'] > 0) {
            // Limpiamos el último hash cacheado para re-sincronizar con MongoDB tras el replay
            $integrityService->forgetCachedLastHash();
        }

        $this->line("  Re-inyectados : {$summary['replayed']}");
        $this->line("  Fallidos      : {$summary['failed']}");
        $this->line("  Restantes     : {$summary['remaining']}");

        if ($summary['failed'] > 0) {
            $this->warn('Algunos registros no pudieron insertarse aún; permanecerán cifrados en disco para el próximo intento.');

            return self::FAILURE;
        }

        $this->info('Respaldo de auditoría sincronizado correctamente con MongoDB.');

        return self::SUCCESS;
    }
}
