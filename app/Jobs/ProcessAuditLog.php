<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\AuditLog; // Importante importar el modelo

class ProcessAuditLog implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Propiedad para guardar los datos que vienen del Middleware.
     * Es vital que sea pública para que Laravel la serialice.
     */
    public $data;

    /**
     * Create a new job instance.
     * Aquí recibimos el array $data y lo guardamos en la propiedad de la clase.
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Insertamos en MongoDB usando el modelo
        AuditLog::create($this->data);
    }

    /**
     * Etiquetas para buscar en Horizon.
     */
    public function tags(): array
    {
        // Usamos '??' para evitar errores si el usuario_id viene nulo (invitado)
        return [
            'auditoria', 
            'user:' . ($this->data['usuario_id'] ?? 'invitado'), 
            'accion:' . $this->data['permiso']
        ];
    }
}