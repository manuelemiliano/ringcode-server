<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @var string */
    public $token;

    /** @var string */
    public $nombres;

    /**
     * @param string $token
     * @param string $nombres
     */
    public function __construct(string $token, string $nombres)
    {
        $this->token = $token;
        $this->nombres = $nombres;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build(): self
    {
        return $this->subject('Recuperación de Contraseña')
            ->view('emails.reset_password');
    }
}