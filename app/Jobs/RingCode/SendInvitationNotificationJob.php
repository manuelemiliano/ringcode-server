<?php

declare(strict_types=1);

namespace App\Jobs\RingCode;

use App\Events\RingCode\InvitationReceived;
use App\Mail\RingCode\DoorbellInvitationMail;
use App\Models\Invitation;
use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendInvitationNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $invitationId,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $invitation = Invitation::query()
            ->with(['doorbell', 'inviter'])
            ->find($this->invitationId);

        if (! $invitation instanceof Invitation || ! $invitation->isPending()) {
            return;
        }

        $invitee = Usuario::query()
            ->where('correo', $invitation->invitee_email)
            ->first();

        if (! $invitee instanceof Usuario) {
            return;
        }

        $inviterName = $invitation->inviter->firmaActorNombre() ?: $invitation->inviter->correo;
        $inviteeName = $invitee->firmaActorNombre() ?: $invitee->correo;
        $doorbellName = $invitation->doorbell->name;

        event(new InvitationReceived($invitee->id, [
            'id' => $invitation->id,
            'doorbell_uuid' => $invitation->doorbell->uuid,
            'doorbell_name' => $doorbellName,
            'inviter_name' => $inviterName,
            'inviter_email' => $invitation->inviter->correo,
            'status' => $invitation->status,
            'created_at' => $invitation->created_at?->toIso8601String(),
        ]));

        Mail::to($invitee->correo)->send(
            new DoorbellInvitationMail($inviteeName, $inviterName, $doorbellName)
        );
    }
}
