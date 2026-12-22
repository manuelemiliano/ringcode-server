<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserConfigUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @var int|string
     */
    public $userId;

    /**
     * @var string
     */
    public $message;

    /**
     * @param int|string $userId
     * @param string $message
     */
    public function __construct($userId, string $message = 'Tu perfil ha sido actualizado.')
    {
        $this->userId = $userId;
        $this->message = $message;
    }

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        // Reutilizamos el canal privado aislado por aplicativo que ya existe para el Kill Switch
        return [
            new PrivateChannel(UserSessionTerminated::channelName($this->userId)),
        ];
    }

    /**
     * @return string
     */
    public function broadcastAs(): string
    {
        return 'user.updated';
    }
}