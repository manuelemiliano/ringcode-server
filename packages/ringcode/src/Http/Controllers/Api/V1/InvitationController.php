<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RingCode\Http\Resources\DoorbellResource;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use RingCode\Models\Invitation;
use RingCode\Services\TemporaryCodeService;

class InvitationController extends Controller
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    /**
     * GET /api/v1/invitations
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $invitations = Invitation::query()
            ->with(['doorbell', 'inviter'])
            ->where('invitee_email', strtolower(trim($user->correo)))
            ->where('status', Invitation::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->get()
            ->map(static fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'status' => $invitation->status,
                'doorbell' => [
                    'uuid' => $invitation->doorbell->uuid,
                    'name' => $invitation->doorbell->name,
                    'type' => $invitation->doorbell->type,
                    'asset_category' => $invitation->doorbell->asset_category,
                ],
                'inviter' => [
                    'id' => $invitation->inviter->id,
                    'name' => $invitation->inviter->firmaActorNombre(),
                    'email' => $invitation->inviter->correo,
                ],
                'created_at' => $invitation->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json($invitations, 200);
    }

    /**
     * POST /api/v1/invitations/redeem-code
     */
    public function redeemCode(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var array{code: string} $validated */
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:8'],
        ]);

        $payload = $this->codeService->consumeDoorbellInviteCode($validated['code']);
        if ($payload === null) {
            return response()->json([
                'message' => 'Código de invitación inválido, expirado o ya utilizado.',
            ], 422);
        }

        $doorbell = Doorbell::query()->find($payload['doorbell_id']);
        if (! $doorbell instanceof Doorbell) {
            return response()->json([
                'message' => 'El timbre asociado al código ya no existe.',
            ], 404);
        }

        if (! $doorbell->hasAccess($user)) {
            DoorbellMember::query()->firstOrCreate(
                [
                    'doorbell_id' => $doorbell->id,
                    'user_id' => $user->id,
                ],
                [
                    'role' => DoorbellMember::ROLE_MEMBER,
                    'created_at' => now(),
                ]
            );
        }

        $doorbell->load('parentDoorbell')->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($doorbell)->resolve($request),
            200
        );
    }

    /**
     * POST /api/v1/invitations/{id}/accept
     */
    public function accept(Request $request, int $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $invitation = Invitation::query()
            ->with('doorbell')
            ->findOrFail($id);

        if (strtolower(trim($invitation->invitee_email)) !== strtolower(trim($user->correo))) {
            return response()->json(['message' => 'Esta invitación no corresponde a tu cuenta.'], 403);
        }

        if (! $invitation->isPending()) {
            return response()->json(['message' => 'Esta invitación ya fue procesada.'], 409);
        }

        $invitation->forceFill(['status' => Invitation::STATUS_ACCEPTED])->save();

        DoorbellMember::query()->firstOrCreate(
            [
                'doorbell_id' => $invitation->doorbell_id,
                'user_id' => $user->id,
            ],
            [
                'role' => DoorbellMember::ROLE_MEMBER,
                'created_at' => now(),
            ]
        );

        $invitation->doorbell->load('parentDoorbell')->loadCount(['units', 'memberRecords']);

        return response()->json(
            DoorbellResource::make($invitation->doorbell)->resolve($request),
            200
        );
    }

    /**
     * POST /api/v1/invitations/{id}/reject
     */
    public function reject(Request $request, int $id): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $invitation = Invitation::query()->findOrFail($id);

        if (strtolower(trim($invitation->invitee_email)) !== strtolower(trim($user->correo))) {
            return response()->json(['message' => 'Esta invitación no corresponde a tu cuenta.'], 403);
        }

        if (! $invitation->isPending()) {
            return response()->json(['message' => 'Esta invitación ya fue procesada.'], 409);
        }

        $invitation->forceFill(['status' => Invitation::STATUS_REJECTED])->save();

        return response()->noContent();
    }
}
