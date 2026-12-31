<?php

declare(strict_types=1);

namespace RingCode\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $ttlMinutes = 15,
    ) {}

    public function build(): self
    {
        return $this->subject('Recuperación de contraseña - RingCode')
            ->view('ringcode::emails.password_reset_code');
    }
}
