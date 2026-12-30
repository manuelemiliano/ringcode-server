<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .btn { display: inline-block; background-color: #2563EB; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold; margin-top: 20px; }
        .footer { margin-top: 30px; font-size: 12px; color: #888; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Hola, {{ $nombres }}</h2>
        <p>Recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>
        <p>Haz clic en el siguiente botón para crear una nueva contraseña:</p>
        
        <center>
            <a href="{{ url('reset-password/'.$token) }}" class="btn">Restablecer Contraseña</a>
        </center>

        <p style="margin-top: 30px;">Si tú no solicitaste este cambio, puedes ignorar este correo.</p>
        <p>Este enlace expirará en 60 minutos.</p>
        
        <div class="footer">
            &copy; {{ date('Y') }} {{ $config['system_app_name'] ?? config('app.name') }}. Todos los derechos reservados.
        </div>
    </div>
</body>
</html>