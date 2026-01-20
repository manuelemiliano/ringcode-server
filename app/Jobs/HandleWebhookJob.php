<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class HandleWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $payload;
    public $eventType;

    public function __construct(array $payload, string $eventType)
    {
        $this->payload = $payload;
        $this->eventType = $eventType;
    }

    public function handle(): void
    {
        // AQUÍ VA LA LÓGICA DE NEGOCIO PESADA
        
        Log::info("Procesando Webhook Evento: {$this->eventType}");
        
        // Ejemplo: Switch para manejar eventos
        switch ($this->eventType) {
            case 'payment.success':
                // LogicPayment::process($this->payload);
                break;
            case 'user.updated':
                // LogicUser::sync($this->payload);
                break;
            default:
                Log::info("Evento de webhook no manejado: {$this->eventType}");
        }

        // Como ya tenemos Auditoría en Mongo, aquí podrías agregar lógica extra si se requiere
    }
}