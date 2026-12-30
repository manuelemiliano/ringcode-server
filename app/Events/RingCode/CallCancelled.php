<?php

declare(strict_types=1);

namespace App\Events\RingCode;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CallCancelled implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  list<int>  $targetUserIds
     */
    public function __construct(
        public readonly array $targetUserIds,
        public readonly string $callUuid,
        public readonly string $reason,
        public readonly ?int $answeredByUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            static fn (int $userId): PrivateChannel => new PrivateChannel("user.{$userId}"),
            $this->targetUserIds
        );
    }

    public function broadcastAs(): string
    {
        return 'call.cancelled';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'call_uuid' => $this->callUuid,
            'reason' => $this->reason,
            'answered_by_user_id' => $this->answeredByUserId,
        ];
    }
}
