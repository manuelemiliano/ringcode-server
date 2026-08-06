<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserSessionTerminated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    // Nivel 6: Definimos el tipo de la propiedad directamente
    public int|string $userId;

    /**
     * Recibimos el ID del usuario al que vamos a expulsar.
     * Nivel 6: El parámetro DEBE tener el tipo en la firma del método.
     */
    public function __construct(int|string $userId)
    {
        $this->userId = $userId;
    }

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.'.$this->userId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'session.terminated';
    }
}