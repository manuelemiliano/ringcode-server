# Características de la Implementación — RingCode (Backend Laravel 13)

Este documento describe de forma técnica y operativa todas las características implementadas para **RingCode** sobre el framework base en `/var/www/RingCode`, cubriendo los requerimientos de `docs/API.md`, `docs/Laravel.md` y `docs/Movil.md`.

---

## 1. Arquitectura General

- **Stack:** Laravel 13 + Laravel Sanctum + Laravel Reverb + Laravel Horizon + Redis + MySQL/PostgreSQL + `bacon/bacon-qr-code`.
- **Identidad de usuarios:** Reutiliza la tabla `usuarios` (`App\Models\Usuario`) del framework base sin duplicar tablas de autenticación, exponiendo el perfil estandarizado (`id`, `uuid`, `name`, `email`, `email_verified_at`, `created_at`) mediante `App\Http\Resources\RingCode\RingCodeUserResource`.
- **Aislamiento del framework base:** Las rutas propias del módulo público y de broadcasting dual viven en `routes/app.php`, los endpoints REST en `routes/api.php` bajo `/api/v1` y los controladores en `App\Http\Controllers\Api\V1\`, manteniendo intacto `routes/framework.php` y la retrocompatibilidad completa del sistema.

---

## 2. Esquema de Base de Datos y Modelos Eloquent

Migración: `database/migrations/2026_12_30_000001_create_ringcode_tables.php`.

| Tabla | Modelo Eloquent | Responsabilidad y columnas clave |
|---|---|---|
| `user_devices` | `App\Models\UserDevice` | Dispositivos registrados por usuario (`user_id`, `device_id`, `fcm_token`, `platform`, `last_active_at`). Índice único `(user_id, device_id)`. |
| `doorbells` | `App\Models\Doorbell` | Timbres individuales, condominios maestros y unidades interiores (`uuid`, `owner_id`, `parent_doorbell_id`, `unit_label`, `name`, `type`, `asset_category`, `qr_hash` único, `qr_style_config` JSON, `geofence_enabled`, `lat`, `lng`, `radius_meters`, `paused_until`, `pause_message`, `is_indefinitely_paused`). Genera automáticamente `uuid` y `qr_hash` aleatorio único. |
| `doorbell_members` | `App\Models\DoorbellMember` | Control de acceso y rol por timbre (`doorbell_id`, `user_id`, `role`: `owner` \| `member`, `created_at`). Índice único `(doorbell_id, user_id)`. |
| `invitations` | `App\Models\Invitation` | Invitaciones enviadas por correo (`doorbell_id`, `inviter_id`, `invitee_email` indexado, `status`: `pending` \| `accepted` \| `rejected` \| `cancelled`). |
| `call_logs` | `App\Models\CallLog` | Bitácora de llamadas y capturas temporales (`uuid`, `doorbell_id`, `status`: `ringing` \| `answered` \| `ended` \| `missed` \| `cancelled`, `answered_by_user_id`, `snapshot_path`, `started_at`, `answered_at`, `ended_at`). |

Relaciones agregadas a `App\Models\Usuario`: `devices()`, `ownedDoorbells()` y `memberDoorbells()`.

---

## 3. Servicios Core (`App\Services\RingCode\`)

1. **`TemporaryCodeService`**
   - Almacena códigos y tokens efímeros con TTL en caché/Redis (hash SHA-256 con comparación en tiempo constante `hash_equals`):
     - Verificación de correo: 6 dígitos, TTL configurable (`900 s` / 15 min).
     - Recuperación de contraseña: 6 dígitos, TTL configurable (`900 s` / 15 min).
     - Código de invitación a timbre: 8 dígitos, TTL configurable (`900 s` / 15 min), consumo atómico de un solo uso con `Cache::lock` + `Cache::pull`.
     - `visitor_token`: token aleatorio de 64 caracteres, TTL configurable (`7200 s` / 2 h), revocado al cancelar o finalizar la llamada.
2. **`GeofenceService`**
   - Implementa la fórmula de Haversine para calcular distancia en metros entre el visitante y las coordenadas del timbre.
   - Resuelve geovalla efectiva heredada desde el condominio maestro cuando una unidad interior no define la propia.
   - Devuelve `{ allowed, required, distance_meters, radius_meters }`.
3. **`IceServerService`**
   - Genera arreglo `RTCIceServer[]` con servidores STUN y credenciales efímeras TURN compatibles con Coturn REST API (`static-auth-secret`):
     - `username = "{timestamp_expiracion}:{identificador}"`
     - `credential = base64(HMAC-SHA1(username, static_auth_secret))`
4. **`FcmService`**
   - Cliente ligero para **Firebase Cloud Messaging HTTP v1 API**.
   - Firma JWT RS256 con cuenta de servicio de Google para obtener y cachear tokens OAuth2 (o admite token estático en pruebas).
   - Envía mensajes *data-only* con prioridad Android `HIGH` y `ttl: 30s` para despertar dispositivos en reposo (`TelecomManager` / `ConnectionService`).
   - Limpia automáticamente en `user_devices` cualquier `fcm_token` cuando Firebase responde `404` / `UNREGISTERED`.
5. **`QrCodeService`**
   - Utiliza `bacon/bacon-qr-code` (`SvgImageBackEnd`) para generar el QR en formato SVG aplicando `qr_style_config` (`foreground_color`, `background_color`, `size`, `margin`).

---

## 4. API REST (`/api/v1`)

Todas las rutas protegidas requieren `Authorization: Bearer {token}` (Laravel Sanctum).

### A. Autenticación y Dispositivo (`RingCodeAuthController`)

| Método | Endpoint | Protección / Límite | Comportamiento |
|---|---|---|---|
| `POST` | `/api/v1/auth/register` | Público + `throttle:ringcode-auth-email` | Crea usuario sin verificar (`email_verified_at = null`), genera código de 6 dígitos en Redis y encola `SendVerificationEmailJob` (`default`). Respuesta `201`. |
| `POST` | `/api/v1/auth/verify-email` | Público + `throttle:30,1` | Valida código de 6 dígitos, activa cuenta, registra/actualiza `user_devices` (`device_id`, `fcm_token`) y emite Bearer Token (`200`). |
| `POST` | `/api/v1/auth/resend-verification` | Público + `throttle:ringcode-auth-email` | Regenera código de verificación y reencola `SendVerificationEmailJob` (`200`). |
| `POST` | `/api/v1/auth/login` | Público + `throttle:30,1` | Valida credenciales, correo verificado (`403` si pendiente) y estatus activo; actualiza `user_devices` y emite Bearer Token (`200`). |
| `POST` | `/api/v1/auth/forgot-password` | Público + `throttle:ringcode-auth-email` | Genera código de recuperación de 6 dígitos en Redis y encola `SendPasswordResetEmailJob` (`200`). |
| `POST` | `/api/v1/auth/reset-password` | Público + `throttle:20,1` | Valida código de 6 dígitos, actualiza contraseña y revoca todos los tokens Sanctum previos (`200`). |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum` | Revoca el token actual y desvincula (`null`) el `fcm_token` del dispositivo asociado (`204 No Content`). |
| `PUT` | `/api/v1/user/fcm-token` | `auth:sanctum` | Actualiza `fcm_token` y `last_active_at` para el `device_id` indicado (`200`). |
| `GET` | `/api/v1/user/profile` | `auth:sanctum` | Retorna el objeto `user` del usuario autenticado (`200`). |

### B. Timbres, QR, Geovalla y Modo Pausa (`DoorbellController`)

| Método | Endpoint | Comportamiento |
|---|---|---|
| `GET` | `/api/v1/doorbells` | Lista timbres propios y compartidos. Soporta filtro opcional `?role=owner\|member`. |
| `POST` | `/api/v1/doorbells` | Crea timbre (`individual` o `condominium`), registra al propietario en `doorbell_members` y retorna `qr_hash`, `qr_url` y `qr_svg_url` (`201`). |
| `GET` | `/api/v1/doorbells/{uuid}` | Detalle completo del timbre (propietario o miembro). |
| `PUT` | `/api/v1/doorbells/{uuid}` | Edita nombre, categoría, geovalla o `qr_style_config` (solo propietario). |
| `DELETE` | `/api/v1/doorbells/{uuid}` | Elimina el timbre en cascada y revoca su QR (solo propietario, `204`). |
| `POST` | `/api/v1/doorbells/{uuid}/pause` | Activa modo pausa con presets `2h`, `8h`, `1w`, `indefinite` o `custom` (`paused_until`) y mensaje visible `pause_message`. |
| `DELETE` | `/api/v1/doorbells/{uuid}/pause` | Desactiva el modo pausa inmediatamente. |
| `GET` | `/api/v1/doorbells/{uuid}/qr` | Devuelve el código QR personalizado en formato `image/svg+xml` para descarga/impresión (RF-04). |

### C. Condominios — Unidades Interiores (`DoorbellUnitController`)

| Método | Endpoint | Comportamiento |
|---|---|---|
| `GET` | `/api/v1/doorbells/{uuid}/units` | Lista unidades interiores vinculadas al QR maestro del condominio (`unit_uuid`, `unit_label`, `owner_email`, `is_paused`). |
| `POST` | `/api/v1/doorbells/{uuid}/units` | Crea unidad interior y la asigna a una cuenta existente por `owner_email` (solo propietario del condominio, `201`). |
| `DELETE` | `/api/v1/doorbells/{uuid}/units/{unit_uuid}` | Desvincula/elimina la unidad interior (`204`). |

### D. Miembros e Invitaciones (`DoorbellMemberController` e `InvitationController`)

| Método | Endpoint | Comportamiento |
|---|---|---|
| `GET` | `/api/v1/doorbells/{uuid}/members` | Lista miembros con acceso al timbre y su rol. |
| `POST` | `/api/v1/doorbells/{uuid}/members/invite-email` | Invita por correo a un usuario registrado (solo propietario), crea `Invitation` y encola `SendInvitationNotificationJob` (`201`). |
| `POST` | `/api/v1/doorbells/{uuid}/members/invite-code` | Genera código temporal de 8 dígitos en Redis con expiración (`201`). |
| `POST` | `/api/v1/invitations/redeem-code` | Canjea atómicamente el código de 8 dígitos (un solo uso) y vincula al usuario como miembro (`200`). |
| `GET` | `/api/v1/invitations` | Bandeja de invitaciones pendientes recibidas por el usuario autenticado. |
| `POST` | `/api/v1/invitations/{id}/accept` | Acepta la invitación y agrega al usuario a `doorbell_members` (`200`). |
| `POST` | `/api/v1/invitations/{id}/reject` | Rechaza la invitación (`204`). |
| `DELETE` | `/api/v1/doorbells/{uuid}/members/{user_id}` | Permite al propietario expulsar a un miembro o a un miembro abandonar el timbre (`204`). |

### E. Llamadas y Señalización WebRTC — Residente (`CallController`)

| Método | Endpoint | Comportamiento |
|---|---|---|
| `GET` | `/api/v1/calls/ice-servers` | Retorna credenciales efímeras STUN/TURN (`iceServers`). |
| `POST` | `/api/v1/calls/{call_uuid}/answer` | Adquiere bloqueo atómico en Redis (`Cache::lock("ringcode:call:answer:{uuid}")`). Si la llamada sigue en `ringing`, la toma en exclusiva (`200`), dispara `CallCancelled` por Reverb a los demás usuarios y encola `SendCallCancelledFcmJob` (`high`). Si ya fue tomada o finalizada, responde `409 Conflict`. |
| `POST` | `/api/v1/calls/{call_uuid}/reject` | Rechazo local (`204`) sin cancelar el timbrado en otros dispositivos. |
| `POST` | `/api/v1/calls/{call_uuid}/signal` | Envía `answer` o `ice-candidate` por Reverb al canal `private-call.{call_uuid}` (`202 Accepted`; solo quien contestó la llamada). |
| `POST` | `/api/v1/calls/{call_uuid}/end` | Finaliza llamada activa, emite `call.ended` (y `call.cancelled` + FCM si seguía timbrando) y revoca `visitor_token`. |
| `GET` | `/api/v1/doorbells/{uuid}/logs` | Historial paginado de llamadas (`?page=1&per_page=20`) con estado, quién contestó y `snapshot_url`. |
| `GET` | `/api/v1/calls/{call_uuid}/snapshot` | Descarga autenticada de la fotografía capturada del visitante para previsualización o respaldo local (RF-08 / RF-11). |

### F. Endpoints Públicos — Visitante (`PublicQrController` y `PublicCallController`)

Protegidos con `throttle:ringcode-public` (y `throttle:ringcode-public-call-initiate` en inicio de llamada).

| Método | Endpoint | Comportamiento |
|---|---|---|
| `GET` | `/api/v1/public/qr/{qr_hash}` | Resuelve datos públicos del QR (estado de pausa, geovalla y, en condominios, directorio de `units` **únicamente con `unit_uuid` y `unit_label`**, sin datos personales). |
| `POST` | `/api/v1/public/calls/initiate` | Acepta `multipart/form-data` (`qr_hash`, `unit_uuid`, `lat`, `lng`, `snapshot`). Valida modo pausa (`423 Locked`) y geovalla (`403 Forbidden`), guarda la foto temporal, crea `CallLog`, emite `visitor_token` en Redis (2 h), dispara `CallIncoming` por Reverb y encola `SendIncomingCallFcmJob` (`high`). Retorna `201 Created` con `call_uuid`, `visitor_token` e `ice_servers`. |
| `POST` | `/api/v1/public/calls/{call_uuid}/signal` | Requiere header `X-Visitor-Token`. Envía `offer` o `ice-candidate` al canal `private-call.{call_uuid}` (`202 Accepted`). |
| `POST` | `/api/v1/public/calls/{call_uuid}/cancel` | Requiere header `X-Visitor-Token`. Cancela el timbrado (o finaliza llamada), notifica a residentes vía Reverb y FCM (`high`), revoca `visitor_token` y responde `204`. |

---

## 5. WebSockets (Laravel Reverb) y Autenticación Dual

### Autenticación dual en `POST /broadcasting/auth` (`BroadcastingAuthController`)
Registrada en `routes/app.php` (excluida de CSRF en `bootstrap/app.php`):
1. **Visitante (`X-Visitor-Token`):** autoriza únicamente `private-call.{call_uuid}` si el token coincide en Redis y la llamada está activa (`ringing` o `answered`).
2. **Residente móvil (`Authorization: Bearer {token}`):** autentica con el guard `sanctum` y evalúa las reglas de `routes/channels.php`. Cuando un residente que ya contestó (`status = answered`) autentica `private-call.{call_uuid}`, dispara `CallAnswered(..., residentChannelReady: true)` para sincronizar el envío del SDP `offer`.
3. **Panel administrativo (sesión web):** mantiene el flujo estándar con el guard `web` para compatibilidad con el dashboard de Reverb y eventos del framework.

### Canales y Eventos (`App\Events\RingCode\`, todos `ShouldBroadcastNow`)
- **`private-user.{user_id}`:**
  - `call.incoming` (`CallIncoming`)
  - `call.cancelled` (`CallCancelled`)
  - `invitation.received` (`InvitationReceived`)
- **`private-call.{call_uuid}`:**
  - `call.answered` (`CallAnswered`)
  - `webrtc.offer` (`WebRtcOfferSent`) — normaliza saltos de línea SDP a `\r\n`
  - `webrtc.answer` (`WebRtcAnswerSent`) — normaliza saltos de línea SDP a `\r\n`
  - `webrtc.ice-candidate` (`WebRtcIceCandidateSent`)
  - `call.ended` (`CallEnded`)

---

## 6. Colas Aisladas (Horizon), Correos y Scheduler

| Cola Horizon | Jobs | Propósito |
|---|---|---|
| `high` | `SendIncomingCallFcmJob`, `SendCallCancelledFcmJob` | Push FCM HTTP v1 de latencia mínima (< 1 s) para despertar/detener timbrado en Android. |
| `default` | `SendVerificationEmailJob`, `SendPasswordResetEmailJob`, `SendInvitationNotificationJob` | Envío SMTP de códigos de 6 dígitos (`EmailVerificationCodeMail`, `PasswordResetCodeMail`), correo de invitación (`DoorbellInvitationMail`) y evento `invitation.received`. |
| `low` | `CleanupCallSnapshotsJob` | Programado cada hora en `routes/console.php` con `->onOneServer()`. Elimina archivos de snapshots con antigüedad mayor a `RINGCODE_SNAPSHOT_RETENTION_HOURS` (24–48 h) y limpia `snapshot_path`. |

---

## 7. Módulo Web Público (`GET /q/{qr_hash}`)

- **Controlador y vista:** `App\Http\Controllers\PublicDoorbellWebController` y `resources/views/ringcode/visitor.blade.php`.
- **Funcionalidades implementadas:**
  - **Aviso HTTPS:** detecta contextos no seguros (`!window.isSecureContext`) y advierte que Chrome requiere HTTPS para cámara, micrófono y GPS.
  - **Vista de pausa:** muestra `pause_message` y `paused_until`, bloqueando el botón de timbrado.
  - **Selector de condominio:** despliega únicamente las etiquetas de unidad (`unit_label`) e informa si una unidad particular está en pausa.
  - **Opción de app móvil o llamada en Chrome:** muestra enlace configurable (`RINGCODE_ANDROID_APP_URL`) junto al botón de timbrado web.
  - **Captura de foto y GPS:** solicita permisos de ubicación (cuando `geofence_enabled` es `true`) y cámara/micrófono, captura la fotografía inicial en un `<canvas>` (`image/jpeg`) y la envía vía `multipart/form-data` a `POST /api/v1/public/calls/initiate`.
  - **Negociación WebRTC completa:** inicializa `RTCPeerConnection` con los `ice_servers` devueltos, conecta al WebSocket de Reverb autenticando `private-call.{call_uuid}` mediante `X-Visitor-Token`, envía `offer` y candidatos ICE, procesa `webrtc.answer`, `webrtc.ice-candidate` y `call.ended`, y ofrece controles de micrófono, cámara y cancelación/colgado.
- **Permisos del navegador:** `SecurityHeaders` emite `Permissions-Policy: geolocation=(self), microphone=(self), camera=(self)` exclusivamente en `/q/*`.

---

## 8. Variables de Entorno de RingCode

Documentadas en `.env.example` y consumidas por `config/ringcode.php` y `config/app.php`:

```env
RINGCODE_DEFAULT_APP_ROLE="Usuario RingCode"
RINGCODE_ANDROID_APP_URL=
RINGCODE_SNAPSHOT_DISK=local
RINGCODE_SNAPSHOT_RETENTION_HOURS=24
RINGCODE_EMAIL_VERIFICATION_TTL=900
RINGCODE_PASSWORD_RESET_TTL=900
RINGCODE_INVITE_CODE_TTL=900
RINGCODE_VISITOR_TOKEN_TTL=7200
SECURITY_HSTS_ENABLED=true

FCM_ENABLED=false
FCM_PROJECT_ID=
FCM_CREDENTIALS_PATH=
FCM_CREDENTIALS_JSON=
FCM_TIMEOUT=5

COTURN_STUN_URLS=stun:stun.l.google.com:19302
COTURN_TURN_URLS=
COTURN_STATIC_AUTH_SECRET=
COTURN_CREDENTIAL_TTL=3600
```

---

## 9. Roles, Permisos y Panel Web de Administración (Sección Ring Code)

- **Seeder y ACL:** `Database\Seeders\RingCodePermissionsSeeder` (integrado en `AclFullPermissionsSeeder` y `DatabaseSeeder`) crea 6 permisos auditables (`ringcode.doorbells.view`, `ringcode.doorbells.manage`, `ringcode.members.manage`, `ringcode.invitations.manage`, `ringcode.calls.manage`, `ringcode.devices.manage`) y el rol por defecto **`Usuario RingCode`** (con los 6 permisos + `edicion.perfil`), asignado automáticamente al registrarse desde la app móvil.
- **Protección de endpoints:** Todas las rutas protegidas de `routes/api.php` y `routes/app.php` validan su permiso `can:ringcode.*` correspondiente.
- **Interfaz web Metronic/KT-UI (`App\View\Components\Backend\Sidebar`):** sección **Ring Code** debajo de **Framework** con vistas para **Mis Timbres** (`/ringcode/timbres`), **Invitaciones** (`/ringcode/invitaciones`), **Bitácora de Llamadas** (`/ringcode/llamadas`) y **Mis Dispositivos** (`/ringcode/dispositivos`).
- **Despliegue y manual operativo:** Ver `docs/ManualImplementacion.md` y los scripts en `scripts/install/` y `scripts/install-ringcode.sh`.

---

## 10. Verificación y Pruebas Automatizadas

- **Pruebas de integración creadas (`tests/Feature/RingCode/`):**
  - `RingCodeAuthTest.php`: registro, verificación de correo, reenvío, login, perfil, actualización FCM, logout (`204` + desvinculación FCM) y recuperación/restablecimiento de contraseña.
  - `RingCodeDoorbellsAndInvitationsTest.php`: CRUD de timbres, autorización de propietario, exportación SVG del QR, modos de pausa, unidades de condominio, invitaciones por correo (`SendInvitationNotificationJob` + `InvitationReceived` + email), códigos de 8 dígitos de un solo uso y gestión de miembros.
  - `RingCodeCallsAndWebVisitorTest.php`: consulta pública de QR (verificando ausencia de PII en condominios), bloqueos por pausa (`423`) y geovalla (`403`), captura de snapshot, inicio de llamada (`CallIncoming` + `SendIncomingCallFcmJob` en `high`), autenticación dual en `/broadcasting/auth` sobre driver Reverb, rechazo local (`204`), atención exclusiva (`200` / `409 Conflict` + `CallAnswered` + `CallCancelled` + FCM), señalización WebRTC bidireccional con normalización `\r\n`, cancelación del visitante, historial paginado, `CleanupCallSnapshotsJob`, limpieza de tokens FCM `UNREGISTERED` y vista web `GET /q/{qr_hash}` con `Permissions-Policy`.
  - `RingCodeWebPanelAndRoleTest.php`: asignación automática del rol `Usuario RingCode` en registro, validación `403` sin permisos en API y web, y flujo completo del panel web (timbres, condominios, QR, pausa, miembros, invitaciones, bitácora y dispositivos).
