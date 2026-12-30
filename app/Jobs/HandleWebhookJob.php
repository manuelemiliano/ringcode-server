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

    /**
     * @var array<string, mixed>
     */
    public array $payload;

    public string $eventType;

    /**
     * Create a new job instance.
     *
     * ESTE BLOQUE ES EL QUE SOLUCIONA EL ERROR DE LA LÍNEA 29:
     * @param array<string, mixed> $payload
     * @param string $eventType
     */
    public function __construct(array $payload, string $eventType)
    {
        $this->payload = $payload;
        $this->eventType = $eventType;
    }

    public function handle(): void
    {
        // Lógica de negocio
        Log::info("Procesando Webhook Evento: {$this->eventType}");
        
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
    }
}