<?php

declare(strict_types=1);

namespace RingCode\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RingCode\Models\CallLog;

/**
 * Elimina fotografías temporales de visitantes después del período de retención (24-48h).
 */
class CleanupCallSnapshotsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public readonly ?int $retentionHoursOverride = null,
    ) {
        $this->onQueue('low');
    }

    public function handle(): void
    {
        $rawHours = config('ringcode.snapshots.retention_hours', 24);
        $hours = $this->retentionHoursOverride ?? max(1, is_numeric($rawHours) ? (int) $rawHours : 24);
        $cutoff = now()->subHours($hours);
        $rawDisk = config('ringcode.snapshots.disk', 'local');
        $diskName = is_string($rawDisk) && $rawDisk !== '' ? $rawDisk : 'local';
        $disk = Storage::disk($diskName);

        $deleted = 0;

        CallLog::query()
            ->whereNotNull('snapshot_path')
            ->where('snapshot_path', '!=', '')
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, static function ($calls) use ($disk, &$deleted): void {
                foreach ($calls as $call) {
                    $path = $call->snapshot_path;
                    if (is_string($path) && $path !== '' && $disk->exists($path)) {
                        $disk->delete($path);
                    }

                    $call->forceFill(['snapshot_path' => null])->save();
                    $deleted++;
                }
            });

        if ($deleted > 0) {
            Log::info('[RingCode] CleanupCallSnapshotsJob completado.', [
                'deleted_snapshots' => $deleted,
                'retention_hours' => $hours,
            ]);
        }
    }
}
