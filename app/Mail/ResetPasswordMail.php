<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public $token;

    public $nombres;

    public function __construct($token, $nombres)
    {
        $this->token = $token;
        $this->nombres = $nombres;
    }

    public function build()
    {
        // Asunto y Vista del correo
        return $this->subject('Recuperación de Contraseña')
            ->view('emails.reset_password'); // Crearemos esta vista en el paso 5
    }
}
