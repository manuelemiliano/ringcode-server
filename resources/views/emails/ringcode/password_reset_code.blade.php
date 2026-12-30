<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recuperación de contraseña</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2>Hola {{ $name }},</h2>
    <p>Recibimos una solicitud para restablecer tu contraseña. Ingresa este código en la aplicación:</p>
    <p style="font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 18px; background: #f3f4f6; display: inline-block; border-radius: 8px;">
        {{ $code }}
    </p>
    <p>Este código expirará en {{ $ttlMinutes }} minutos.</p>
    <p>Si no solicitaste este cambio, ignora este correo.</p>
</body>
</html>
