<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use RingCode\Models\Invitation;
use RingCode\Services\TemporaryCodeService;

class InvitationWebController extends Controller
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Usuario $user */
        $user = $request->user();
        $email = strtolower(trim($user->correo));

        $pendingReceived = Invitation::query()
            ->with(['doorbell', 'inviter'])
            ->where('invitee_email', $email)
            ->where('status', Invitation::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->get();

        $historyReceived = Invitation::query()
            ->with(['doorbell', 'inviter'])
            ->where('invitee_email', $email)
            ->where('status', '!=', Invitation::STATUS_PENDING)
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        $sentInvitations = Invitation::query()
            ->with('doorbell')
            ->where('inviter_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return view('ringcode::admin.invitations.index', [
            'pageTitle' => 'Invitaciones — Ring Code',
            'pendingReceived' => $pendingReceived,
            'historyReceived' => $historyReceived,
            'sentInvitations' => $sentInvitations,
        ]);
    }

    public function redeemCode(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var array{code: string} $validated */
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:8'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $payload = $this->codeService->consumeDoorbellInviteCode($code);

        if ($payload === null) {
            return redirect()
                ->route('ringcode.invitations.index')
                ->with('error', 'Código de invitación inválido, expirado o ya utilizado.');
        }

        $doorbell = Doorbell::query()->find($payload['doorbell_id']);
        if (! $doorbell instanceof Doorbell) {
            return redirect()
                ->route('ringcode.invitations.index')
                ->with('error', 'El timbre asociado al código ya no existe.');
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

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', "Te has vinculado correctamente al timbre '{$doorbell->name}'.");
    }

    public function accept(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $invitation = Invitation::query()->with('doorbell')->findOrFail($id);

        if (strtolower(trim($invitation->invitee_email)) !== strtolower(trim($user->correo))) {
            abort(403, 'Esta invitación no corresponde a tu cuenta.');
        }

        if (! $invitation->isPending()) {
            return redirect()->back()->with('warning', 'Esta invitación ya fue procesada.');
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

        return redirect()
            ->route('ringcode.doorbells.show', $invitation->doorbell->uuid)
            ->with('success', "Invitación aceptada. Ya tienes acceso a '{$invitation->doorbell->name}'.");
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $invitation = Invitation::query()->findOrFail($id);

        if (strtolower(trim($invitation->invitee_email)) !== strtolower(trim($user->correo))) {
            abort(403, 'Esta invitación no corresponde a tu cuenta.');
        }

        if (! $invitation->isPending()) {
            return redirect()->back()->with('warning', 'Esta invitación ya fue procesada.');
        }

        $invitation->forceFill(['status' => Invitation::STATUS_REJECTED])->save();

        return redirect()
            ->route('ringcode.invitations.index')
            ->with('success', 'Invitación rechazada.');
    }
}
