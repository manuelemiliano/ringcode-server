<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast; // <--- IMPORTANTE
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Debe implementar ShouldBroadcast para ir a Reverb
class UserSessionTerminated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $userId;

    /**
     * Recibimos el ID del usuario al que vamos a expulsar
     */
    public function __construct($userId)
    {
        $this->userId = $userId;
    }

    /**
     * Definimos el canal privado. Solo este usuario podrá escuchar este evento.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.' . $this->userId),
        ];
    }
    
    /**
     * Nombre del evento para escuchar en JS (Opcional, por defecto es el nombre de la clase)
     */
    public function broadcastAs()
    {
        return 'session.terminated';
    }
}