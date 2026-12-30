<?php

declare(strict_types=1);

namespace App\Events\RingCode;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CallAnswered implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $callUuid,
        public readonly int $answeredByUserId,
        public readonly bool $residentChannelReady = false,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("call.{$this->callUuid}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'call.answered';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'call_uuid' => $this->callUuid,
            'answered_by_user_id' => $this->answeredByUserId,
            'resident_channel_ready' => $this->residentChannelReady,
        ];
    }
}
