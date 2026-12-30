<?php

namespace App\Jobs;

use App\Services\DatabaseBackupService;
use App\Services\DatabaseBackupIntegrityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RestoreDatabaseBackup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly string $backupId,
        public readonly bool $allowIntegrityWarnings = false,
    )
    {
        $connection = config('database_backups.queue_connection', 'redis');
        $queue = config('database_backups.queue', 'default');
        $this->onConnection(is_string($connection) ? $connection : 'redis');
        $this->onQueue(is_string($queue) ? $queue : 'default');
    }

    public function handle(
        DatabaseBackupService $service,
        DatabaseBackupIntegrityService $integrity,
    ): void
    {
        $result = $integrity->validate($this->backupId);

        if (($result['status'] ?? null) === DatabaseBackupIntegrityService::STATUS_BLOCKED) {
            throw new \RuntimeException(
                'La restauración fue bloqueada por dependencias referenciales faltantes.'
            );
        }

        if (
            ($result['status'] ?? null) === DatabaseBackupIntegrityService::STATUS_WARNING
            && ! $this->allowIntegrityWarnings
        ) {
            throw new \RuntimeException(
                'La restauración requiere aceptar las advertencias de integridad.'
            );
        }

        $service->runRestore($this->backupId);
    }
}
