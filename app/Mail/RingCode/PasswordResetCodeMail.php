<?php

declare(strict_types=1);

namespace App\Mail\RingCode;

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
            ->view('emails.ringcode.password_reset_code');
    }
}
