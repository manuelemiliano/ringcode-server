<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserDataExportReady extends Mailable
{
    use Queueable, SerializesModels;

    // 1. Tipado estricto de propiedades (Nivel 8)
    public Usuario $user;
    public string $url;

    /**
     * Crea una nueva instancia del mensaje.
     * @param Usuario $user
     * @param string $url
     */
    public function __construct(Usuario $user, string $url)
    {
        $this->user = $user;
        $this->url = $url;
    }

    /**
     * Construye el mensaje.
     * @return self
     */
    public function build(): self
    {
        return $this->subject('Tus datos personales están listos para descargar')
                    ->markdown('emails.data-export');
    }
}