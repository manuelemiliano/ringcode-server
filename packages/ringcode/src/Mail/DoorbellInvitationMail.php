<?php

declare(strict_types=1);

namespace RingCode\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DoorbellInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $inviteeName,
        public readonly string $inviterName,
        public readonly string $doorbellName,
    ) {}

    public function build(): self
    {
        return $this->subject("Te invitaron al timbre {$this->doorbellName}")
            ->view('ringcode::emails.doorbell_invitation');
    }
}
