<?php

declare(strict_types=1);

namespace RingCode\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EmailVerificationCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $ttlMinutes = 15,
    ) {}

    public function build(): self
    {
        return $this->subject('Verifica tu correo en RingCode')
            ->view('ringcode::emails.verification_code');
    }
}
