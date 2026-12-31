<?php

declare(strict_types=1);

namespace RingCode\Http\Resources;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RingCode\Models\DoorbellMember;

/**
 * @mixin \RingCode\Models\Doorbell
 */
class DoorbellResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $role = null;

        if ($user instanceof Usuario) {
            $role = $this->isOwner($user)
                ? DoorbellMember::ROLE_OWNER
                : DoorbellMember::ROLE_MEMBER;
        }

        $unitsCount = is_numeric($this->getAttribute('units_count'))
            ? (int) $this->getAttribute('units_count')
            : $this->units()->count();

        $membersCount = is_numeric($this->getAttribute('member_records_count'))
            ? (int) $this->getAttribute('member_records_count')
            : max(1, $this->memberRecords()->count());

        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'type' => $this->type,
            'asset_category' => $this->asset_category,
            'unit_label' => $this->unit_label,
            'parent_doorbell_uuid' => $this->whenLoaded(
                'parentDoorbell',
                fn (): ?string => $this->parentDoorbell?->uuid
            ),
            'role' => $role ?? DoorbellMember::ROLE_OWNER,
            'qr_hash' => $this->qr_hash,
            'qr_url' => $this->qrUrl(),
            'qr_svg_url' => url("/api/v1/doorbells/{$this->uuid}/qr"),
            'qr_style_config' => $this->qr_style_config,
            'geofence_enabled' => (bool) $this->geofence_enabled,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'radius_meters' => $this->radius_meters,
            'is_paused' => $this->isPaused(),
            'is_indefinitely_paused' => (bool) $this->is_indefinitely_paused,
            'paused_until' => $this->paused_until?->toIso8601String(),
            'pause_message' => $this->pause_message,
            'units_count' => $unitsCount,
            'members_count' => $membersCount,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
