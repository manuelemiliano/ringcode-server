@component('mail::message')
# Hola, {{ $user->nombres }}

Tu archivo de exportación de datos personales ha sido generado exitosamente.

Por seguridad, este enlace es único y **expirará en 24 horas**.

@component('mail::button', ['url' => $url])
Descargar Archivo JSON
@endcomponent

Si tú no solicitaste esta descarga, por favor cambia tu contraseña inmediatamente.

Atentamente,<br>
{{ config('app.name') }}
@endcomponent