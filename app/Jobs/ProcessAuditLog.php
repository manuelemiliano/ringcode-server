<?php

namespace App\Jobs;

use App\Models\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAuditLog implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Propiedad para guardar los datos que vienen del Middleware.
     *
     * @var array<string, mixed>
     */
    public $data;

    /**
     * Create a new job instance.
     *
     * @param array<string, mixed> $data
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
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        // 1. Extraemos los valores mixed
        $rawUser = $this->data['usuario_id'] ?? 'invitado';
        $rawPermiso = $this->data['permiso'] ?? 'sin_permiso';

        // 2. Validación Nivel 9:
        // Verificamos si es escalar (string, int, bool) antes de convertir a string.
        // Si llegara un array u objeto raro, usamos el valor por defecto para no romper Horizon.
        $userTag = is_scalar($rawUser) ? (string) $rawUser : 'invitado';
        $accionTag = is_scalar($rawPermiso) ? (string) $rawPermiso : 'sin_permiso';

        return [
            'auditoria',
            'user:' . $userTag,
            'accion:' . $accionTag,
        ];
    }
}