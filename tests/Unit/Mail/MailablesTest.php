<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Mail\ResetPasswordMail;
use App\Mail\UserDataExportReady;
use App\Models\Usuario;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MailablesTest extends TestCase
{
    #[Test]
    public function reset_password_mail_configura_asunto_vista_y_datos(): void
    {
        $mail = new ResetPasswordMail('token-abc-123', 'Laura');
        $mail->build();

        $this->assertSame('token-abc-123', $mail->token);
        $this->assertSame('Laura', $mail->nombres);
        $this->assertSame('Recuperación de Contraseña', $mail->subject);
        $this->assertSame('emails.reset_password', $mail->view);
    }

    #[Test]
    public function user_data_export_ready_configura_asunto_markdown_y_url(): void
    {
        $user = new Usuario(['nombres' => 'Pedro', 'correo' => 'pedro@ejemplo.com']);
        $mail = new UserDataExportReady($user, 'https://s3.local/export.json?sig=1');
        $mail->build();

        $this->assertSame($user, $mail->user);
        $this->assertSame('https://s3.local/export.json?sig=1', $mail->url);
        $this->assertSame('Tus datos personales están listos para descargar', $mail->subject);
        $this->assertSame('emails.data-export', $mail->markdown);
    }
}
