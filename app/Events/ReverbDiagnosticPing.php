<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReverbDiagnosticPing implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $pingId,
        public int $sentAtMs,
        public string $triggeredBy,
        public string $message = 'Ping de diagnóstico WebSocket (Reverb)',
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.reverb'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'reverb.ping';
    }

    /**
     * @return array{ping_id: string, sent_at_ms: int, triggered_by: string, message: string, server_time: string}
     */
    public function broadcastWith(): array
    {
        return [
            'ping_id' => $this->pingId,
            'sent_at_ms' => $this->sentAtMs,
            'triggered_by' => $this->triggeredBy,
            'message' => $this->message,
            'server_time' => now()->format('H:i:s.v'),
        ];
    }
}
