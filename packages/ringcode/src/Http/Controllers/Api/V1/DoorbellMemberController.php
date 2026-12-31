<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RingCode\Jobs\SendInvitationNotificationJob;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use RingCode\Models\Invitation;
use RingCode\Services\TemporaryCodeService;

class DoorbellMemberController extends Controller
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    /**
     * GET /api/v1/doorbells/{uuid}/members
     */
    public function index(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $members = $doorbell->memberRecords()
            ->with('user')
            ->orderBy('created_at')
            ->get()
            ->map(static fn (DoorbellMember $record): array => [
                'user_id' => $record->user_id,
                'name' => $record->user->firmaActorNombre(),
                'email' => $record->user->correo,
                'role' => $record->role,
                'joined_at' => $record->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json($members, 200);
    }

    /**
     * POST /api/v1/doorbells/{uuid}/members/invite-email
     */
    public function inviteEmail(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario puede invitar miembros.'], 403);
        }

        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $invitee = Usuario::query()->where('correo', $email)->first();

        if (! $invitee instanceof Usuario) {
            return response()->json([
                'message' => 'El usuario invitado debe tener una cuenta registrada.',
            ], 422);
        }

        if ($doorbell->hasAccess($invitee)) {
            return response()->json([
                'message' => 'Este usuario ya tiene acceso al timbre.',
            ], 409);
        }

        $existingPending = Invitation::query()
            ->where('doorbell_id', $doorbell->id)
            ->where('invitee_email', $email)
            ->where('status', Invitation::STATUS_PENDING)
            ->exists();

        if ($existingPending) {
            return response()->json([
                'message' => 'Ya existe una invitación pendiente para este correo.',
            ], 409);
        }

        $invitation = Invitation::query()->create([
            'doorbell_id' => $doorbell->id,
            'inviter_id' => $user->id,
            'invitee_email' => $email,
            'status' => Invitation::STATUS_PENDING,
        ]);

        SendInvitationNotificationJob::dispatch($invitation->id);

        return response()->json([
            'id' => $invitation->id,
            'doorbell_uuid' => $doorbell->uuid,
            'invitee_email' => $invitation->invitee_email,
            'status' => $invitation->status,
            'created_at' => $invitation->created_at?->toIso8601String(),
        ], 201);
    }

    /**
     * POST /api/v1/doorbells/{uuid}/members/invite-code
     */
    public function inviteCode(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->isOwner($user)) {
            return response()->json(['message' => 'Solo el propietario puede generar códigos de invitación.'], 403);
        }

        $issued = $this->codeService->issueDoorbellInviteCode($doorbell->id, $user->id);

        return response()->json([
            'code' => $issued['code'],
            'expires_at' => $issued['expires_at']->toIso8601String(),
        ], 201);
    }

    /**
     * DELETE /api/v1/doorbells/{uuid}/members/{user_id}
     */
    public function destroy(Request $request, string $uuid, int $userId): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        $isOwner = $doorbell->isOwner($user);
        $isSelf = (int) $user->id === $userId;

        if (! $isOwner && ! $isSelf) {
            return response()->json(['message' => 'No tienes permiso para expulsar a este miembro.'], 403);
        }

        if ($userId === (int) $doorbell->owner_id) {
            return response()->json(['message' => 'El propietario no puede ser expulsado del timbre.'], 422);
        }

        $deleted = DoorbellMember::query()
            ->where('doorbell_id', $doorbell->id)
            ->where('user_id', $userId)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'El miembro no pertenece a este timbre.'], 404);
        }

        return response()->noContent();
    }
}
