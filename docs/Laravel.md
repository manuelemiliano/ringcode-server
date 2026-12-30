
### G. Canales WebSocket (Laravel Reverb)

- **`private-user.{user_id}`:** Eventos `call.incoming`, `call.cancelled`, `invitation.received`.
    
- **`private-call.{call_uuid}`:** Eventos `webrtc.offer`, `webrtc.answer`, `webrtc.ice-candidate`, `call.ended`.
    

## 3. Requerimientos del Servidor Web (Laravel 13)

### Stack y Servicios

- **Framework:** Laravel 13 + Sanctum + Reverb + Horizon + Redis.
    
- **Base de Datos:** MySQL / PostgreSQL.
    
- **Servicios Externos:**
    
    - **Servidor SMTP** (propio, Mailgun, AWS SES o Postmark): Envío de códigos de verificación de cuenta y recuperación de contraseña. _(Se elimina cualquier proveedor de SMS)._
        
    - **FCM HTTP v1 API:** Despertar dispositivos Android en reposo.
        
    - **Servidor STUN/TURN (Coturn):** Retransmisión WebRTC con autenticación por secreto compartido (`static-auth-secret`).
        

### Esquema de Base de Datos (Ajustado a Correo)

- **`users`:** `id`, `name`, `email` (único, indexado), `password`, `email_verified_at`, `timestamps`.
    
- **`user_devices`:** `id`, `user_id`, `device_id`, `fcm_token`, `platform`, `last_active_at`.
    
- **`doorbells`:** `id`, `uuid`, `owner_id`, `parent_doorbell_id`, `unit_label`, `name`, `type`, `asset_category`, `qr_hash` (único), `qr_style_config` (JSON), `geofence_enabled`, `lat`, `lng`, `radius_meters`, `paused_until`, `pause_message`, `is_indefinitely_paused`.
    
- **`doorbell_members`:** `doorbell_id`, `user_id`, `role`, `created_at`.
    
- **`invitations`:** `id`, `doorbell_id`, `inviter_id`, `invitee_email` (indexado), `status`, `timestamps`.
    
- **`call_logs`:** `id`, `uuid`, `doorbell_id`, `status`, `answered_by_user_id`, `snapshot_path`, `started_at`, `answered_at`, `ended_at`.
    

### Responsabilidades por Componente del Servidor

1. **Redis:**
    
    - **Bloqueos atómicos (`Cache::lock`):** Garantiza exclusividad en `POST /calls/{call_uuid}/answer`.
        
    - **Códigos temporales con TTL:** Códigos de verificación de correo (6 dígitos, 15 min), códigos de recuperación de contraseña (6 dígitos, 15 min), códigos de invitación a timbre (8 dígitos, 15 min, un solo uso) y `visitor_token` (2 horas).
        
    - **Rate Limiting:** Protección de endpoints `/public/*` y de los endpoints de envío de correos (`/auth/register`, `/auth/resend-verification`, `/auth/forgot-password`).
        
2. **Laravel Horizon (Colas Aisladas):**
    
    - **`high` (Latencia < 1s):** `SendIncomingCallFcmJob`, `SendCallCancelledFcmJob`.
        
    - **`default`:** `SendVerificationEmailJob`, `SendPasswordResetEmailJob`, `SendInvitationNotificationJob`.
        
    - **`low`:** `CleanupCallSnapshotsJob` (borrado programado de fotos temporales tras 24–48h).
        
3. **Laravel Reverb:**
    
    - Autenticación dual en `/broadcasting/auth`: Sanctum para residentes y validación de `X-Visitor-Token` contra Redis para visitantes en el canal `private-call.{call_uuid}`.
        
4. **Módulo Web Público (`GET /q/{qr_hash}`):**
    
    - Interfaz ligera servida bajo **HTTPS obligatorio** (requisito de Chrome para acceso a cámara, micrófono y GPS).
        
    - Gestiona vista de pausa, selector de condominio, opción de descarga de app o llamada en Chrome, captura de foto inicial en `<canvas>` y negociación WebRTC.