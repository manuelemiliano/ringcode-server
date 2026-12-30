# Análisis del Framework Base frente a los Requerimientos de RingCode

Este documento detalla la evaluación realizada sobre el framework base de Laravel 13 instalado en `/var/www/RingCode` frente a las especificaciones definidas en `docs/API.md`, `docs/Laravel.md` y `docs/Movil.md`, identificando qué capacidades ya existían, cuáles requerían adaptación parcial y cuáles debían construirse desde cero.

---

## 1. Resumen Ejecutivo (Matriz de Brechas)

| Componente / Requisito | Estado en el Framework Base | Hallazgo Principal |
|---|---|---|
| **Laravel 13 + PHP 8.4+** | Cumplido | `laravel/framework ^13.0` (`13.24.0`) y PHP `8.5`, con PHPStan nivel 9 y PHPUnit 12 (371 pruebas base). |
| **Autenticación Stateless (Laravel Sanctum)** | Cumplido (base) | `laravel/sanctum ^4.0`, tabla `personal_access_tokens`, guard `api => sanctum` y trait `HasApiTokens` en `App\Models\Usuario`. |
| **Base de Datos Relacional (MySQL / PostgreSQL)** | Parcial | Conexiones MySQL/PostgreSQL/SQLite operativas y tabla `usuarios` con `correo` único y `email_verified_at`. Faltaban las tablas de dominio RingCode (`user_devices`, `doorbells`, `doorbell_members`, `invitations`, `call_logs`). |
| **Redis (Caché, Colas, Bloqueos y Rate Limiting)** | Cumplido (base) | `phpredis` configurado para `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` y `SESSION_DRIVER=redis`. Faltaba la capa de códigos temporales con TTL, `visitor_token`, bloqueos atómicos de llamadas (`Cache::lock`) y rate limiters específicos de RingCode. |
| **Laravel Horizon** | Parcial | Instalado (`laravel/horizon ^5.42`) con supervisores para `default`, `auditoria`, `sso-inbound` y `sso-outbound`. Faltaban colas aisladas `high` (<1 s para FCM) y `low` (limpieza de snapshots). |
| **Laravel Reverb (WebSockets)** | Parcial | Instalado (`laravel/reverb ^1.0`) con escalado Redis y dashboard administrativo. Faltaban los canales `private-user.{user_id}` y `private-call.{call_uuid}`, los 7 eventos de RingCode y la autenticación dual (`Sanctum` + `X-Visitor-Token`) en `POST /broadcasting/auth`. |
| **Generación de Códigos QR** | Cumplido (librería) | `bacon/bacon-qr-code ^3.0` ya estaba instalado en `composer.json`, pero sin servicio de renderizado configurable (`qr_style_config`). |
| **Envío de Correos (SMTP)** | Parcial | Configuración SMTP y mailables base disponibles (`ResetPasswordMail` web). Faltaban correos con códigos numéricos de 6 dígitos (verificación de correo y recuperación de contraseña) y notificaciones de invitación. |
| **HTTPS y Cabeceras de Seguridad** | Parcial | `AppServiceProvider` fuerza esquema `https` según `APP_URL`, pero `SecurityHeaders` fijaba globalmente `Permissions-Policy: geolocation=(), microphone=(), camera=()`, lo que impedía el funcionamiento del módulo web público `/q/{qr_hash}` en Chrome. |
| **Endpoints API `/api/v1` de RingCode** | Parcial / Faltante | Solo existían `POST /auth/login` (formato legado `login`/`device_name`), `GET /auth/me`, `POST /auth/logout`, `POST /auth/logout-all`, `GET /health` y catálogos. Faltaban el registro/verificación por correo, FCM, CRUD de timbres/pausa/geovalla, condominios, miembros/invitaciones, llamadas/WebRTC y endpoints `/public/*`. |
| **FCM HTTP v1 API** | Faltante | No existía integración con Firebase Cloud Messaging para despertar dispositivos Android en reposo. |
| **STUN / TURN (Coturn)** | Faltante | No existía generación de credenciales efímeras HMAC-SHA1 (`static-auth-secret`) para negociación WebRTC. |
| **Módulo Web Público (`GET /q/{qr_hash}`)** | Faltante | No existía vista ligera para visitantes con manejo de pausa, selector de condominio sin datos personales, captura de fotografía en `<canvas>`, geolocalización y cliente WebRTC conectado a Reverb. |

---

## 2. Análisis Detallado por Capa del Framework Base

### 2.1. Modelo de Usuarios y Autenticación
- **Lo que ya existía:**
  - El modelo autenticable configurado en `config/auth.php` es `App\Models\Usuario` sobre la tabla `usuarios` (en lugar de la tabla estándar `users`).
  - La tabla `usuarios` ya incluía `id`, `uuid`, `usuario` (único), `nombres`, `apellido_paterno`, `apellido_materno`, `correo` (único), `email_verified_at`, `password`, `cat_status` (FK a `catalogos`), `timestamps` y `softDeletes`.
  - `App\Http\Controllers\Api\AuthController` ofrecía login/logout/me para un cliente móvil legado con pruebas unitarias existentes (`Tests\Unit\Http\Controllers\ApiAndSsoControllersTest`).
- **Brechas detectadas:**
  - Faltaba registro público con verificación obligatoria de correo vía código temporal de 6 dígitos en Redis, reenvío de verificación, recuperación de contraseña por código de 6 dígitos, vinculación de `device_id`/`fcm_token` en `user_devices`, desvinculación de `fcm_token` al cerrar sesión (`204 No Content`), `PUT /api/v1/user/fcm-token` y `GET /api/v1/user/profile`.
- **Decisión de integración:**
  - Se conservó `usuarios` (`App\Models\Usuario`) como fuente única de identidad (evitando duplicar tablas de usuarios) y se dejó intacto `App\Http\Controllers\Api\AuthController` para no romper ninguna prueba del framework base, implementando los controladores de RingCode bajo `App\Http\Controllers\Api\V1\`.

### 2.2. Esquema de Base de Datos
- **Lo que ya existía:**
  - Migraciones de usuarios, roles/permisos (RBAC), catálogos, auditoría en MongoDB, organigrama, SSO, firma electrónica y `personal_access_tokens`.
- **Brechas detectadas:**
  - Ninguna entidad del dominio de timbres digitales existía en base de datos. Se requerían las 5 tablas especificadas en `docs/Laravel.md`: `user_devices`, `doorbells`, `doorbell_members`, `invitations` y `call_logs` con claves foráneas hacia `usuarios.id`.

### 2.3. Colas (Horizon), Redis y Tareas Programadas
- **Lo que ya existía:**
  - `config/horizon.php` operativo sobre conexión `redis`, propagación de `correlation_id` en payloads de cola y `routes/console.php` utilizando `->onOneServer()` para ejecución segura en clúster.
- **Brechas detectadas:**
  - No existían supervisores dedicados para las colas `high` (notificaciones FCM de llamada entrante/cancelada con latencia < 1 s) ni `low` (limpieza periódica de fotografías temporales de visitantes tras 24–48 h).
  - No había servicio centralizado para códigos temporales en Redis (6 dígitos, 8 dígitos de un solo uso y `visitor_token` de 2 h) ni rate limiters específicos para `/api/v1/public/*` y los endpoints de envío de correo.

### 2.4. WebSockets (Laravel Reverb) y Autenticación Dual
- **Lo que ya existía:**
  - `bootstrap/app.php` registraba `routes/channels.php` a través de `withRouting(channels: ...)`, exponiendo automáticamente `POST /broadcasting/auth` mediante el `BroadcastController` estándar (solo guard `web` + verificación CSRF).
  - Canales existentes: `{app}.user.{id}`, `admin.sessions` y `admin.reverb`.
- **Brechas detectadas:**
  - El `BroadcastController` por defecto no admitía autenticación dual:
    1. Visitantes anónimos autenticados por `X-Visitor-Token` (validado contra Redis) sobre `private-call.{call_uuid}`.
    2. Residentes móviles autenticados por `Authorization: Bearer {token}` (Sanctum) sobre `private-user.{user_id}` y `private-call.{call_uuid}`.
    3. Sesión web administrativa (preservando la compatibilidad con el dashboard de Reverb y `UserSessionTerminated`).
  - Faltaban los 7 eventos broadcast en tiempo real (`ShouldBroadcastNow`): `call.incoming`, `call.cancelled`, `invitation.received`, `webrtc.offer`, `webrtc.answer`, `webrtc.ice-candidate` y `call.ended`.

### 2.5. Seguridad HTTP, Enrutamiento Extensible y Módulo Web Público
- **Lo que ya existía:**
  - `routes/web.php` incluye un punto de extensión limpio (`if (file_exists(__DIR__ . '/app.php')) require __DIR__ . '/app.php';`) diseñado para agregar rutas propias del aplicativo sin alterar `routes/framework.php`.
  - `SecurityHeaders` incluía `connect-src 'self' ws: wss: http: https:;` en CSP (compatible con WebSockets/Reverb), pero bloqueaba hardware multimedia y ubicación con `Permissions-Policy: geolocation=(), microphone=(), camera=()`.
- **Brechas detectadas:**
  - Era necesario permitir `geolocation=(self), microphone=(self), camera=(self)` exclusivamente en las rutas `/q/*` para que Chrome habilite cámara, micrófono y GPS en el módulo web público de visitantes.
  - Faltaba la interfaz ligera `GET /q/{qr_hash}` para gestionar modo pausa, selector de condominio (exponiendo solo etiquetas de unidad sin datos personales), captura de foto inicial en `<canvas>`, aviso HTTPS y señalización WebRTC.

### 2.6. Servicios Externos (FCM HTTP v1 y Coturn)
- **Lo que ya existía:**
  - `config/services.php` solo contemplaba Postmark, Resend, SES y Slack.
- **Brechas detectadas:**
  - Faltaba cliente HTTP v1 para FCM con firma JWT RS256 de cuenta de servicio OAuth2 (y caché de token), manejo de prioridad `HIGH` en Android y depuración automática de tokens `UNREGISTERED`.
  - Faltaba generador de credenciales efímeras STUN/TURN compatible con Coturn REST API (`static-auth-secret` con HMAC-SHA1).

---

## 3. Criterios de Compatibilidad y Calidad Verificados

Al implementar las características de RingCode sobre este framework base se garantizaron los siguientes invariantes:
- **Cero regresiones del framework base:** se mantuvieron intactos `routes/framework.php`, el controlador legado `App\Http\Controllers\Api\AuthController`, la seguridad de cabeceras en rutas no públicas y las 371 pruebas originales del proyecto.
- **Cumplimiento estático estricto:** compatibilidad total con la configuración existente de PHPStan en nivel 9 (`phpstan.neon`).
- **Cobertura funcional completa:** validación automatizada de todos los flujos de `API.md`, `Laravel.md` y `Movil.md` (autenticación por correo, FCM, timbres, geovalla, pausa, condominios sin fuga de PII, invitaciones por correo y código de 8 dígitos, bloqueo atómico `409 Conflict`, señalización WebRTC, autenticación dual de Reverb, limpieza programada de snapshots y vista pública `/q/{qr_hash}`).
