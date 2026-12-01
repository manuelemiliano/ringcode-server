<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Audit\AuditMongoIndexManager;
use Illuminate\Console\Command;

class EnsureAuditMongoIndexes extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'audit:ensure-indexes
                            {--drop : Elimina los índices administrados de auditoría antes de recrearlos}';

    /**
     * The console command description.
     */
    protected $description = 'Crea o valida los índices de MongoDB requeridos para el sistema de auditoría universal.';

    public function handle(AuditMongoIndexManager $indexManager): int
    {
        $collection = $indexManager->collectionName();
        $this->info("Administrando índices de auditoría en MongoDB (colección: {$collection})...");

        try {
            if ((bool) $this->option('drop')) {
                $dropped = $indexManager->dropManagedIndexes();
                $this->comment('Índices eliminados: ' . ($dropped === [] ? 'ninguno' : implode(', ', $dropped)));
            }

            $ensured = $indexManager->ensureIndexes();

            foreach ($ensured as $indexName) {
                $this->line("  [OK] {$indexName}");
            }

            $this->info('Índices de auditoría verificados correctamente (' . count($ensured) . ').');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Error al administrar índices en MongoDB: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
