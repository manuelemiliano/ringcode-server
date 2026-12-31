<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use RingCode\Http\Resources\DoorbellResource;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use RingCode\Services\QrCodeService;

class DoorbellController extends Controller
{
    public function __construct(
        private readonly QrCodeService $qrCodeService,
    ) {}

    /**
     * GET /api/v1/doorbells?role=owner|member
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $role = $request->query('role');
        $query = Doorbell::query()
            ->with('parentDoorbell')
            ->withCount(['units', 'memberRecords']);

        if ($role === DoorbellMember::ROLE_OWNER) {
            $query->where('owner_id', $user->id);
        } elseif ($role === DoorbellMember::ROLE_MEMBER) {
            $query->where('owner_id', '!=', $user->id)
                ->whereHas('memberRecords', static function ($q) use ($user): void {
                    $q->where('user_id', $user->id);
                });
        } else {
            $query->where(static function ($q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('memberRecords', static function ($sub) use ($user): void {
                        $sub->where('user_id', $user->id);
                    });
            });
        }

        $doorbells = $query->orderByDesc('created_at')->get();

        return response()->json(
            DoorbellResource::collection($doorbells)->resolve($request),
            200
        );
    }

    /**
     * POST /api/v1/doorbells
     */
    public function store(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $rawMin = config('ringcode.geofence.min_radius_meters', 10);
        $rawMax = config('ringcode.geofence.max_radius_meters', 5000);
        $minRadius = max(1, is_numeric($rawMin) ? (int) $rawMin : 10);
        $maxRadius = max($minRadius, is_numeric($rawMax) ? (int) $rawMax : 5000);
        $rawDef = config('ringcode.geofence.default_radius_meters', 100);
        $defaultRadius = is_numeric($rawDef) ? (int) $rawDef : 100;

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'type' => ['required', 'string', Rule::in([Doorbell::TYPE_INDIVIDUAL, Doorbell::TYPE_CONDOMINIUM])],
            'asset_category' => ['nullable', 'string', 'max:64'],
            'geofence_enabled' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'required_if:geofence_enabled,true,1', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_if:geofence_enabled,true,1', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', "min:{$minRadius}", "max:{$maxRadius}"],
            'qr_style_config' => ['nullable', 'array'],
        ]);

        $doorbell = Doorbell::query()->create([
            'owner_id' => $user->id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'asset_category' => is_string($validated['asset_category'] ?? null) ? $validated['asset_category'] : 'home',
            'geofence_enabled' => (bool) ($validated['geofence_enabled'] ?? false),
            'lat' => isset($validated['lat']) && is_numeric($validated['lat']) ? (float) $validated['lat'] : null,
            'lng' => isset($validated['lng']) && is_numeric($validated['lng']) ? (float) $validated['lng'] : null,
            'radius_meters' => isset($validated['radius_meters']) && is_numeric($validated['radius_meters'])
                ? (int) $validated['radius_meters']
                : $defaultRadius,
            'qr_style_config' => is_array($validated['qr_style_config'] ?? null) ? $validated['qr_style_config'] : null,
        ]);

        DoorbellMember::query()->create([
            'doorbell_id' => $doorbell->id,
            'user_id' => $user->id,
            'role' => DoorbellMember::ROLE_OWNER,
            'created_at' => now(),
        ]);

        $doorbell->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            201
        );
    }

    /**
     * GET /api/v1/doorbells/{uuid}
     */
    public function show(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()
            ->where('uuid', $uuid)
            ->with('parentDoorbell')
            ->withCount(['units', 'memberRecords'])
            ->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            200
        );
    }

    /**
     * PUT /api/v1/doorbells/{uuid}
     */
    public function update(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario puede editar este timbre.'], 403);
        }

        $rawMin = config('ringcode.geofence.min_radius_meters', 10);
        $rawMax = config('ringcode.geofence.max_radius_meters', 5000);
        $minRadius = max(1, is_numeric($rawMin) ? (int) $rawMin : 10);
        $maxRadius = max($minRadius, is_numeric($rawMax) ? (int) $rawMax : 5000);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:1', 'max:150'],
            'type' => ['sometimes', 'string', Rule::in([Doorbell::TYPE_INDIVIDUAL, Doorbell::TYPE_CONDOMINIUM])],
            'asset_category' => ['sometimes', 'string', 'max:64'],
            'geofence_enabled' => ['sometimes', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['sometimes', 'integer', "min:{$minRadius}", "max:{$maxRadius}"],
            'qr_style_config' => ['nullable', 'array'],
        ]);

        $geofenceEnabled = array_key_exists('geofence_enabled', $validated)
            ? (bool) $validated['geofence_enabled']
            : (bool) $doorbell->geofence_enabled;
        $lat = array_key_exists('lat', $validated) ? $validated['lat'] : $doorbell->lat;
        $lng = array_key_exists('lng', $validated) ? $validated['lng'] : $doorbell->lng;

        if ($geofenceEnabled && ($lat === null || $lng === null)) {
            return response()->json([
                'message' => 'Las coordenadas lat y lng son obligatorias cuando la geovalla está activa.',
            ], 422);
        }

        $doorbell->fill($validated);
        $doorbell->save();
        $doorbell->load('parentDoorbell')->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            200
        );
    }

    /**
     * DELETE /api/v1/doorbells/{uuid}
     */
    public function destroy(Request $request, string $uuid): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario puede eliminar este timbre.'], 403);
        }

        $doorbell->delete();

        return response()->noContent();
    }

    /**
     * POST /api/v1/doorbells/{uuid}/pause
     */
    public function pause(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        /** @var array{duration_preset: string, paused_until?: string|null, pause_message?: string|null} $validated */
        $validated = $request->validate([
            'duration_preset' => ['required', 'string', Rule::in(['2h', '8h', '1w', 'indefinite', 'custom'])],
            'paused_until' => ['nullable', 'required_if:duration_preset,custom', 'date', 'after:now'],
            'pause_message' => ['nullable', 'string', 'max:500'],
        ]);

        $preset = $validated['duration_preset'];
        $now = CarbonImmutable::now();

        $isIndefinite = $preset === 'indefinite';
        $pausedUntil = match ($preset) {
            '2h' => $now->addHours(2),
            '8h' => $now->addHours(8),
            '1w' => $now->addWeek(),
            'custom' => isset($validated['paused_until']) ? CarbonImmutable::parse($validated['paused_until']) : null,
            default => null,
        };

        $doorbell->forceFill([
            'is_indefinitely_paused' => $isIndefinite,
            'paused_until' => $pausedUntil,
            'pause_message' => $validated['pause_message'] ?? $doorbell->pause_message,
        ])->save();

        $doorbell->load('parentDoorbell')->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            200
        );
    }

    /**
     * DELETE /api/v1/doorbells/{uuid}/pause
     */
    public function resume(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $doorbell->forceFill([
            'is_indefinitely_paused' => false,
            'paused_until' => null,
            'pause_message' => null,
        ])->save();

        $doorbell->load('parentDoorbell')->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            200
        );
    }

    /**
     * GET /api/v1/doorbells/{uuid}/qr
     */
    public function qrSvg(Request $request, string $uuid): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $svg = $this->qrCodeService->renderSvg($doorbell);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="ringcode-'.$doorbell->uuid.'.svg"',
        ]);
    }
}
