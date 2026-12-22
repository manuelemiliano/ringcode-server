<?php

declare(strict_types=1);

namespace App\Jobs\Sso;

use App\Services\Organigrama\OrganigramaReplicaSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class ProcessSsoOrganigramaSync implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $evento,
        public array $payload,
    ) {
        $this->onQueue('sso-inbound');
    }

    public function handle(OrganigramaReplicaSyncService $syncService): void
    {
        if (config('sso.mode') !== 'remote' || config('sso.organigrama_sync') !== true) {
            Log::channel('sso')->info('ProcessSsoOrganigramaSync ignorado: organigrama_sync deshabilitado', [
                'evento' => $this->evento,
            ]);

            return;
        }

        $resultado = match ($this->evento) {
            'sso.organigrama.assignment_updated' => $syncService->applyIncrementalAssignmentUpdate($this->payload),
            'sso.organigrama.version_emitted',
            'sso.organigrama.catalog_updated' => $syncService->pullSnapshot(false),
            default => ['status' => 'unhandled_event', 'evento' => $this->evento],
        };

        Log::channel('sso')->info('ProcessSsoOrganigramaSync completado', [
            'evento' => $this->evento,
            'resultado' => $resultado,
        ]);
    }
}
