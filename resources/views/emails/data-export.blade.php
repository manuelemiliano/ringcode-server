@component('mail::message')
# Hola, {{ $user->nombres }}

Tu archivo de exportación de datos personales ha sido generado exitosamente. Contiene tu información de perfil, configuraciones, historial legal y bitácora de actividad reciente.

Por seguridad, este enlace es único y **expirará en 24 horas**.

@component('mail::button', ['url' => $url])
Descargar Archivo JSON
@endcomponent

Si tienes problemas con el botón anterior, copia y pega la siguiente dirección URL en tu navegador web:

<span style="word-break: break-all; font-size: 12px; color: #74787e;">
{{ $url }}
</span>

---

Si tú no solicitaste esta descarga, por favor cambia tu contraseña inmediatamente y contacta al administrador.

Atentamente,<br>
{{ config('app.name') }}
@endcomponent