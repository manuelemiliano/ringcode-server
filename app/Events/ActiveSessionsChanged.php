<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ActiveSessionsChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var string */
    public $message;

    /** @var string */
    public $type; // 'login', 'logout', 'kill'

    /** @var int|null */ // <-- CORRECCIÓN: Permitir null en la propiedad
    public $userId;

    /**
     * @param string $type
     * @param string $message
     * @param int|null $userId
     */
    public function __construct(string $type, string $message, ?int $userId = null)
    {
        $this->type = $type;
        $this->message = $message;
        $this->userId = $userId;
    }

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.sessions'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'sessions.updated';
    }
}