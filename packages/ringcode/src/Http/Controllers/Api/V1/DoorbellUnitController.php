<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;

class DoorbellUnitController extends Controller
{
    /**
     * GET /api/v1/doorbells/{uuid}/units
     */
    public function index(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $condominium = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $condominium->isCondominium()) {
            return response()->json(['message' => 'Este timbre no es de tipo condominio.'], 422);
        }

        if (! $condominium->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este condominio.'], 403);
        }

        $units = $condominium->units()->with('owner')->get()->map(static fn (Doorbell $unit): array => [
            'unit_uuid' => $unit->uuid,
            'unit_label' => $unit->unit_label,
            'name' => $unit->name,
            'owner_email' => $unit->owner->correo,
            'is_paused' => $unit->isPaused(),
            'created_at' => $unit->created_at?->toIso8601String(),
        ])->values()->all();

        return response()->json($units, 200);
    }

    /**
     * POST /api/v1/doorbells/{uuid}/units
     */
    public function store(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $condominium = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $condominium->isCondominium()) {
            return response()->json(['message' => 'Solo los timbres tipo condominio admiten unidades interiores.'], 422);
        }

        if (! $condominium->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario del condominio puede agregar unidades.'], 403);
        }

        /** @var array{unit_label: string, owner_email: string} $validated */
        $validated = $request->validate([
            'unit_label' => ['required', 'string', 'min:1', 'max:100'],
            'owner_email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $unitLabel = trim($validated['unit_label']);
        $ownerEmail = strtolower(trim($validated['owner_email']));

        $unitOwner = Usuario::query()->where('correo', $ownerEmail)->first();
        if (! $unitOwner instanceof Usuario) {
            return response()->json([
                'message' => 'No existe una cuenta registrada con el correo proporcionado.',
            ], 422);
        }

        $duplicate = $condominium->units()
            ->where('unit_label', $unitLabel)
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'Ya existe una unidad con esa etiqueta en este condominio.',
            ], 409);
        }

        $unit = Doorbell::query()->create([
            'owner_id' => $unitOwner->id,
            'parent_doorbell_id' => $condominium->id,
            'unit_label' => $unitLabel,
            'name' => "{$condominium->name} - {$unitLabel}",
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'apartment',
            'geofence_enabled' => $condominium->geofence_enabled,
            'lat' => $condominium->lat,
            'lng' => $condominium->lng,
            'radius_meters' => $condominium->radius_meters,
        ]);

        DoorbellMember::query()->create([
            'doorbell_id' => $unit->id,
            'user_id' => $unitOwner->id,
            'role' => DoorbellMember::ROLE_OWNER,
            'created_at' => now(),
        ]);

        return response()->json([
            'unit_uuid' => $unit->uuid,
            'unit_label' => $unit->unit_label,
            'name' => $unit->name,
            'owner_email' => $unitOwner->correo,
            'qr_hash' => $unit->qr_hash,
            'qr_url' => $unit->qrUrl(),
        ], 201);
    }

    /**
     * DELETE /api/v1/doorbells/{uuid}/units/{unit_uuid}
     */
    public function destroy(Request $request, string $uuid, string $unitUuid): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $condominium = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $condominium->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario del condominio puede desvincular unidades.'], 403);
        }

        $unit = $condominium->units()
            ->where('uuid', $unitUuid)
            ->firstOrFail();

        $unit->delete();

        return response()->noContent();
    }
}
