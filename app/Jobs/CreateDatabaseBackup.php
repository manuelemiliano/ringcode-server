<?php

namespace App\Jobs;

use App\Services\DatabaseBackupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreateDatabaseBackup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly string $backupId)
    {
        $connection = config('database_backups.queue_connection', 'redis');
        $queue = config('database_backups.queue', 'default');
        $this->onConnection(is_string($connection) ? $connection : 'redis');
        $this->onQueue(is_string($queue) ? $queue : 'default');
    }

    public function handle(DatabaseBackupService $service): void
    {
        $service->runCreate($this->backupId);
    }
}
