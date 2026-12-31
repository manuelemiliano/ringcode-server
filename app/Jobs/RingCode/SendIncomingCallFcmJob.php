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
use Illuminate\Support\Facades\Log;

class SendIncomingCallFcmJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    /**
     * @param  list<int>  $targetUserIds
     * @param  array<string, string>  $payload
     */
    public function __construct(
        public readonly array $targetUserIds,
        public readonly array $payload,
    ) {
        $this->onQueue('high');
    }

    public function handle(FcmService $fcmService): void
    {
        if ($this->targetUserIds === []) {
            return;
        }

        /** @var list<string> $tokens */
        $tokens = UserDevice::query()
            ->whereIn('user_id', $this->targetUserIds)
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->pluck('fcm_token')
            ->filter(static fn (mixed $token): bool => is_string($token) && trim($token) !== '')
            ->values()
            ->all();

        if ($tokens === []) {
            Log::warning('[RingCode FCM] Sin tokens FCM activos para llamada entrante.', [
                'target_user_ids' => $this->targetUserIds,
                'call_uuid' => $this->payload['call_uuid'] ?? null,
            ]);

            return;
        }

        $fcmService->sendIncomingCall($tokens, $this->payload);
    }
}
