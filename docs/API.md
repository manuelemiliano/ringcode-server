Definición de Endpoints API (REST) y WebSockets

- **Prefijo base:** `/api/v1`
    
- **Autenticación:** Bearer Token (Laravel Sanctum) en `Authorization: Bearer {token}`.
    
- **WebSockets (Reverb):** Autenticación en `POST /broadcasting/auth`.
    

### A. Autenticación y Dispositivo

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`POST`|`/auth/register`|Registro de cuenta. Envía código de verificación al correo vía Horizon.|`email`, `password`, `name`|`201 Created` (Pendiente de verificación)|
|`POST`|`/auth/verify-email`|Valida el correo y activa la cuenta.|`email`, `code`, `device_id`, `fcm_token`|`200 OK` (`access_token`, objeto `user`)|
|`POST`|`/auth/resend-verification`|Reenvía el código de verificación al correo.|`email`|`200 OK`|
|`POST`|`/auth/login`|Inicio de sesión y registro de token FCM.|`email`, `password`, `device_id`, `fcm_token`|`200 OK` (`access_token`, objeto `user`)|
|`POST`|`/auth/forgot-password`|Envía código de recuperación de contraseña al correo.|`email`|`200 OK`|
|`POST`|`/auth/reset-password`|Restablece la contraseña validando el código enviado.|`email`, `code`, `password`|`200 OK`|
|`POST`|`/auth/logout`|Revoca token actual y desvincula `fcm_token`.|_(Vacío)_|`204 No Content`|
|`PUT`|`/user/fcm-token`|Actualiza token FCM cuando Android lo renueva.|`device_id`, `fcm_token`|`200 OK`|
|`GET`|`/user/profile`|Datos del usuario autenticado.|_(Vacío)_|`200 OK` (Objeto `user`)|

### B. Gestión de Timbres, QR, Geovalla y Pausa

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`GET`|`/doorbells`|Lista timbres propios y donde el usuario es miembro.|Query opcional: `?role=owner\|member`|`200 OK` (Array de timbres)|
|`POST`|`/doorbells`|Crea un timbre nuevo.|`name`, `type` (`individual`\|`condominium`), `asset_category`, `geofence_enabled`, `lat`, `lng`, `radius_meters`, `qr_style_config` (JSON)|`201 Created` (Timbre + `qr_hash` + `qr_url`)|
|`GET`|`/doorbells/{uuid}`|Detalle de un timbre.|_(Vacío)_|`200 OK`|
|`PUT`|`/doorbells/{uuid}`|Edita configuración, geovalla o diseño QR (solo propietario).|Campos modificables de `POST /doorbells`|`200 OK`|
|`DELETE`|`/doorbells/{uuid}`|Elimina timbre y revoca QR (solo propietario).|_(Vacío)_|`204 No Content`|
|`POST`|`/doorbells/{uuid}/pause`|Activa modo pausa y mensaje.|`duration_preset` (`2h`\|`8h`\|`1w`\|`indefinite`\|`custom`), `paused_until`, `pause_message`|`200 OK`|
|`DELETE`|`/doorbells/{uuid}/pause`|Reactiva el timbre.|_(Vacío)_|`200 OK`|

### C. Condominios (Unidades Interiores)

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`GET`|`/doorbells/{uuid}/units`|Lista unidades vinculadas al QR maestro.|_(Vacío)_|`200 OK` (`unit_uuid`, `unit_label`, `owner_email`)|
|`POST`|`/doorbells/{uuid}/units`|Crea número interior y lo asigna a una cuenta por correo.|`unit_label`, `owner_email`|`201 Created`|
|`DELETE`|`/doorbells/{uuid}/units/{unit_uuid}`|Desvincula unidad interior.|_(Vacío)_|`204 No Content`|

### D. Miembros e Invitaciones

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`GET`|`/doorbells/{uuid}/members`|Lista miembros con acceso al timbre.|_(Vacío)_|`200 OK`|
|`POST`|`/doorbells/{uuid}/members/invite-email`|Invita a un usuario registrado mediante su correo electrónico.|`email`|`201 Created`|
|`POST`|`/doorbells/{uuid}/members/invite-code`|Genera código temporal de 8 dígitos (Redis con TTL).|_(Vacío)_|`201 Created` (`code`, `expires_at`)|
|`POST`|`/invitations/redeem-code`|Vincula al usuario mediante código de 8 dígitos.|`code`|`200 OK` (Objeto timbre)|
|`GET`|`/invitations`|Lista invitaciones pendientes recibidas.|_(Vacío)_|`200 OK`|
|`POST`|`/invitations/{id}/accept`|Acepta invitación por correo.|_(Vacío)_|`200 OK`|
|`POST`|`/invitations/{id}/reject`|Rechaza invitación por correo.|_(Vacío)_|`204 No Content`|
|`DELETE`|`/doorbells/{uuid}/members/{user_id}`|Expulsa a un miembro o abandona el timbre.|_(Vacío)_|`204 No Content`|

### E. Llamadas y Señalización WebRTC (Residente)

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`GET`|`/calls/ice-servers`|Credenciales efímeras STUN/TURN.|_(Vacío)_|`200 OK` (Array `iceServers`)|
|`POST`|`/calls/{call_uuid}/answer`|Toma la llamada mediante bloqueo atómico en Redis.|_(Vacío)_|`200 OK` / `409 Conflict`|
|`POST`|`/calls/{call_uuid}/reject`|Rechaza localmente sin cancelar en otros dispositivos.|_(Vacío)_|`204 No Content`|
|`POST`|`/calls/{call_uuid}/signal`|Envía SDP Answer e ICE Candidates.|`type` (`answer`\|`ice-candidate`), `payload`|`202 Accepted`|
|`POST`|`/calls/{call_uuid}/end`|Finaliza llamada activa.|_(Vacío)_|`200 OK`|
|`GET`|`/doorbells/{uuid}/logs`|Historial de llamadas para sincronización inicial.|Query: `?page=1`|`200 OK`|

### F. Endpoints Públicos (Visitante: Chrome o Modo Visitante App)

|**Método**|**Endpoint**|**Propósito**|**Payload Principal (Request)**|**Respuesta Clave**|
|---|---|---|---|---|
|`GET`|`/public/qr/{qr_hash}`|Resuelve QR (pausa, geovalla, lista de unidades si es condominio).|_(Vacío)_|`200 OK`|
|`POST`|`/public/calls/initiate`|Valida geovalla, guarda foto inicial, dispara FCM y Reverb.|`multipart/form-data`: `qr_hash`, `unit_uuid`, `lat`, `lng`, `snapshot`|`201 Created` (`call_uuid`, `visitor_token`, `ice_servers`) / `403` / `423`|
|`POST`|`/public/calls/{call_uuid}/signal`|Envía SDP Offer e ICE Candidates (requiere `X-Visitor-Token`).|`type` (`offer`\|`ice-candidate`), `payload`|`202 Accepted`|
|`POST`|`/public/calls/{call_uuid}/cancel`|Cancela timbrado si el visitante abandona.|_(Vacío)_|`204 No Content`|
