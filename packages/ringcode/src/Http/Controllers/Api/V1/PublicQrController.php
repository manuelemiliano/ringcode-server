<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RingCode\Models\Doorbell;
use RingCode\Services\GeofenceService;
use RingCode\Services\VisitorBlockingService;

class PublicQrController extends Controller
{
    public function __construct(
        private readonly GeofenceService $geofenceService,
        private readonly VisitorBlockingService $blockingService,
    ) {}

    /**
     * GET /api/v1/public/qr/{qr_hash}
     * Resuelve información pública del QR sin exponer datos personales.
     */
    public function show(Request $request, string $qrHash): JsonResponse
    {
        $doorbell = Doorbell::query()
            ->with(['parentDoorbell', 'units'])
            ->where('qr_hash', $qrHash)
            ->firstOrFail();

        $effectiveGeo = $this->geofenceService->resolveEffectiveDoorbell($doorbell);
        $resolvedVisitor = $this->blockingService->resolveOrCreateVisitorDeviceId($request);
        $visitorCookie = $this->blockingService->makeVisitorCookie($request, $resolvedVisitor['visitor_device_id']);

        $data = [
            'qr_hash' => $doorbell->qr_hash,
            'name' => $doorbell->name,
            'type' => $doorbell->type,
            'asset_category' => $doorbell->asset_category,
            'unit_label' => $doorbell->unit_label,
            'visitor_device_id' => $resolvedVisitor['visitor_device_id'],
            'is_paused' => $doorbell->isPaused(),
            'pause_message' => $doorbell->activePauseMessage(),
            'paused_until' => $doorbell->isPaused() ? $doorbell->paused_until?->toIso8601String() : null,
            'is_indefinitely_paused' => (bool) $doorbell->is_indefinitely_paused,
            'geofence_enabled' => (bool) $effectiveGeo->geofence_enabled,
            'radius_meters' => $effectiveGeo->geofence_enabled ? $effectiveGeo->radius_meters : null,
        ];

        if ($doorbell->isCondominium()) {
            // RF-03: Directorio de unidades SOLO con etiquetas y UUID, sin datos personales
            $data['units'] = $doorbell->units->map(static fn (Doorbell $unit): array => [
                'unit_uuid' => $unit->uuid,
                'unit_label' => $unit->unit_label,
                'is_paused' => $unit->isPaused(),
            ])->values()->all();
        }

        return response()->json($data, 200)->withCookie($visitorCookie);
    }
}
