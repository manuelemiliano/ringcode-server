<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Audit\AuditIntegrityService;
use Illuminate\Console\Command;

class VerifyAuditIntegrity extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'audit:verify-integrity
                            {--limit=1000 : Cantidad máxima de documentos a auditar (0 = todos)}';

    /**
     * The console command description.
     */
    protected $description = 'Verifica la cadena criptográfica HMAC-SHA256 de la bitácora de auditoría en MongoDB.';

    public function handle(AuditIntegrityService $integrityService): int
    {
        $rawLimit = $this->option('limit');
        $limit = is_numeric($rawLimit) ? max(0, (int) $rawLimit) : 1000;

        $this->info('Verificando integridad criptográfica HMAC-SHA256 de la bitácora de auditoría...');

        try {
            $report = $integrityService->verifyMongoCollection($limit);
        } catch (\Throwable $e) {
            $this->error('No fue posible conectar con MongoDB para verificar integridad: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->line("  Documentos revisados : {$report['checked']}");
        $this->line("  Con firma HMAC       : {$report['signed_count']}");
        $this->line("  Sin firma (legados)  : {$report['unsigned_count']}");

        if ($report['valid']) {
            $this->info('[OK] Cadena de integridad HMAC-SHA256 válida sin alteraciones detectadas.');

            return self::SUCCESS;
        }

        if ($report['invalid_hashes'] !== []) {
            $this->error('Firmas HMAC inválidas detectadas en: ' . implode(', ', $report['invalid_hashes']));
        }

        if ($report['broken_links'] !== []) {
            $this->error('Rupturas de encadenamiento (prev_hash) detectadas en: ' . implode(', ', $report['broken_links']));
        }

        return self::FAILURE;
    }
}
