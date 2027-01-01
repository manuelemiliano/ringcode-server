<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RingCode\Models\Doorbell;
use RingCode\Services\GeofenceService;
use RingCode\Services\VisitorBlockingService;

class PublicDoorbellWebController extends Controller
{
    public function __construct(
        private readonly GeofenceService $geofenceService,
        private readonly VisitorBlockingService $blockingService,
    ) {}

    /**
     * GET /q/{qr_hash}
     * Interfaz ligera para visitantes (Chrome / navegador móvil).
     */
    public function show(Request $request, string $qrHash): Response
    {
        $doorbell = Doorbell::query()
            ->with(['parentDoorbell', 'units'])
            ->where('qr_hash', $qrHash)
            ->firstOrFail();

        $effectiveGeo = $this->geofenceService->resolveEffectiveDoorbell($doorbell);

        $units = $doorbell->isCondominium()
            ? $doorbell->units->map(static fn (Doorbell $unit): array => [
                'unit_uuid' => $unit->uuid,
                'unit_label' => $unit->unit_label ?? '',
                'is_paused' => $unit->isPaused(),
                'pause_message' => $unit->activePauseMessage(),
                'paused_until' => $unit->isPaused() ? $unit->paused_until?->toIso8601String() : null,
            ])->values()->all()
            : [];

        $rawKey = config('ringcode.reverb_public.key')
            ?: config('broadcasting.connections.reverb.key')
            ?? config('reverb.apps.apps.0.key');
        $rawHost = config('ringcode.reverb_public.host');
        $rawPort = config('ringcode.reverb_public.port');
        $rawScheme = config('ringcode.reverb_public.scheme');
        $rawAndroidUrl = config('ringcode.android_app_url', '');

        $isSecure = $request->isSecure();
        $scheme = is_string($rawScheme) && $rawScheme !== '' ? $rawScheme : ($isSecure ? 'https' : 'http');
        if ($isSecure && $scheme === 'http') {
            $scheme = 'https';
        }

        $port = is_numeric($rawPort) ? (int) $rawPort : ($scheme === 'https' ? 443 : 80);
        if ($isSecure && $port === 80) {
            $port = 443;
        }

        $reverbConfig = [
            'key' => is_string($rawKey) ? $rawKey : '',
            'host' => is_string($rawHost) && $rawHost !== '' ? $rawHost : $request->getHost(),
            'port' => $port,
            'scheme' => $scheme,
        ];

        $resolvedVisitor = $this->blockingService->resolveOrCreateVisitorDeviceId($request);
        $visitorCookie = $this->blockingService->makeVisitorCookie($request, $resolvedVisitor['visitor_device_id']);

        return response()
            ->view('ringcode::visitor', [
                'doorbell' => $doorbell,
                'isPaused' => $doorbell->isPaused(),
                'pauseMessage' => $doorbell->activePauseMessage(),
                'pausedUntil' => $doorbell->isPaused() ? $doorbell->paused_until?->toIso8601String() : null,
                'geofenceEnabled' => (bool) $effectiveGeo->geofence_enabled,
                'radiusMeters' => $effectiveGeo->radius_meters,
                'units' => $units,
                'androidAppUrl' => is_string($rawAndroidUrl) ? trim($rawAndroidUrl) : '',
                'reverbConfig' => $reverbConfig,
                'visitorDeviceId' => $resolvedVisitor['visitor_device_id'],
                'visitorCookieName' => $this->blockingService->cookieName(),
            ])
            ->withCookie($visitorCookie);
    }
}
