<?php

declare(strict_types=1);

namespace App\Events\RingCode;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WebRtcAnswerSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $callUuid,
        public readonly int $residentUserId,
        public readonly array $payload,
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
        return 'webrtc.answer';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'call_uuid' => $this->callUuid,
            'sender' => 'resident',
            'user_id' => $this->residentUserId,
            'payload' => $this->payload,
        ];
    }
}
