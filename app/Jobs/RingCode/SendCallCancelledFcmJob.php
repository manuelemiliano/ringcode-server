<?php

declare(strict_types=1);

namespace App\Jobs\RingCode;

use App\Models\UserDevice;
use App\Services\RingCode\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendCallCancelledFcmJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    /**
     * @param  list<int>  $targetUserIds
     */
    public function __construct(
        public readonly array $targetUserIds,
        public readonly string $callUuid,
        public readonly string $reason,
        public readonly ?string $excludeDeviceId = null,
    ) {
        $this->onQueue('high');
    }

    public function handle(FcmService $fcmService): void
    {
        if ($this->targetUserIds === []) {
            return;
        }

        $query = UserDevice::query()
            ->whereIn('user_id', $this->targetUserIds)
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '');

        if ($this->excludeDeviceId !== null && trim($this->excludeDeviceId) !== '') {
            $query->where('device_id', '!=', $this->excludeDeviceId);
        }

        /** @var list<string> $tokens */
        $tokens = $query
            ->pluck('fcm_token')
            ->filter(static fn (mixed $token): bool => is_string($token) && trim($token) !== '')
            ->values()
            ->all();

        $fcmService->sendHighPriorityData($tokens, [
            'event' => 'call.cancelled',
            'call_uuid' => $this->callUuid,
            'reason' => $this->reason,
        ]);
    }
}
