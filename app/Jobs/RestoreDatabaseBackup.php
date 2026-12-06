<?php

namespace App\Jobs;

use App\Services\DatabaseBackupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RestoreDatabaseBackup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly string $backupId)
    {
        $this->onConnection((string) config('database_backups.queue_connection', 'redis'));
        $this->onQueue((string) config('database_backups.queue', 'default'));
    }

    public function handle(DatabaseBackupService $service): void
    {
        $service->runRestore($this->backupId);
    }
}
