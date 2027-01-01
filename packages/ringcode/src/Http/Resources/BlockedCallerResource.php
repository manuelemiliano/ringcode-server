<?php

declare(strict_types=1);

namespace RingCode\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RingCode\Models\BlockedCaller;

/**
 * @mixin BlockedCaller
 */
class BlockedCallerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlockedCaller $block */
        $block = $this->resource;

        return [
            'id' => $block->id,
            'doorbell_uuid' => $block->doorbell?->uuid,
            'doorbell_name' => $block->doorbell?->name,
            'caller_id' => $block->caller_id,
            'fingerprint_hash' => $block->fingerprint_hash,
            'has_fingerprint' => $block->fingerprint_hash !== null && $block->fingerprint_hash !== '',
            'fingerprint_active' => $block->isFingerprintActive(),
            'caller_label' => $block->caller_label,
            'reason' => $block->reason,
            'source_call_uuid' => $block->source_call_uuid,
            'blocked_by_user_id' => $block->blocked_by_user_id,
            'blocked_by_name' => $block->blockedBy->firmaActorNombre(),
            'expires_at' => $block->expires_at?->toIso8601String(),
            'fingerprint_expires_at' => $block->fingerprint_expires_at?->toIso8601String(),
            'is_active' => $block->isActive(),
            'blocked_attempts_count' => $block->blocked_attempts_count,
            'last_blocked_at' => $block->last_blocked_at?->toIso8601String(),
            'created_at' => $block->created_at?->toIso8601String(),
            'updated_at' => $block->updated_at?->toIso8601String(),
        ];
    }
}
