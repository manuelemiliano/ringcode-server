<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Verificación de correo</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2>Hola {{ $name }},</h2>
    <p>Usa el siguiente código de verificación para activar tu cuenta:</p>
    <p style="font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 18px; background: #f3f4f6; display: inline-block; border-radius: 8px;">
        {{ $code }}
    </p>
    <p>Este código expirará en {{ $ttlMinutes }} minutos.</p>
    <p>Si no solicitaste este registro, puedes ignorar este mensaje.</p>
</body>
</html>
