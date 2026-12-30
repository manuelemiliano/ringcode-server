<?php

declare(strict_types=1);

namespace App\Mail\RingCode;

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
            ->view('emails.ringcode.doorbell_invitation');
    }
}
