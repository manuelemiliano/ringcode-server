<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessAuditLog implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Este código se ejecuta en segundo plano
        // Simplemente inserta en MongoDB
        \App\Models\AuditLog::create($this->data);
    }

    public function tags()
    {
        // Esto te permitirá buscar en Horizon por el nombre del usuario o el permiso
        return ['auditoria', 'user:'.$this->data['usuario_id'], $this->data['permiso']];
    }
}
