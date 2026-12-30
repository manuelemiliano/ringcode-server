# Manual de Implementación e Instalación — Ring Code

Este manual documenta **exactamente qué servicios, paquetes y configuraciones se instalaron** para operar **Ring Code** sobre el **Mañutí Framework (Laravel 13)**, cómo se implementó y configuró **WebRTC** de extremo a extremo, y cómo realizar una instalación limpia (desde cero o a partir de una instalación base del framework) usando los scripts de la carpeta `scripts/`.

---

## 1. Inventario de lo instalado y arquitectura del servidor

### 1.1 Servicios de sistema operativo (Ubuntu 24.04 / 26.04)

| Componente | Versión / Paquete | Puerto / Socket | Archivo de configuración principal | Función en Ring Code |
|---|---|---|---|---|
| **Nginx** | `nginx` (1.28.x) | `80/tcp`, `443/tcp` | `/etc/nginx/sites-available/manuti` | Servidor web, terminación TLS/HTTPS, redirección `/q/*` a HTTPS y proxy inverso WebSocket (`/app`, `/apps`) hacia Reverb. |
| **PHP-FPM** | `php8.5-fpm` + CLI + extensiones | `/run/php/php8.5-fpm.sock` | `/etc/php/8.5/fpm/php.ini` | Ejecución del backend Laravel 13, API REST `/api/v1`, panel web y broadcasting. |
| **MariaDB** | `mariadb-server` | `127.0.0.1:3306` | `/etc/mysql/mariadb.conf.d/` | Base de datos relacional (`usuarios`, `roles`, `permissions`, `doorbells`, `doorbell_members`, `invitations`, `call_logs`, `user_devices`). |
| **Redis** | `redis-server` | `127.0.0.1:6379` | `/etc/redis/redis.conf` | Sesiones, caché, códigos temporales con TTL, `visitor_token`, bloqueos atómicos `Cache::lock`, colas Horizon y Pub/Sub de escalamiento Reverb. |
| **MongoDB** | `mongodb-org` | `127.0.0.1:27017` | `/etc/mongod.conf` | Bitácora de auditoría (`audit_logs`) y registro de errores/trazas (`system_errors`). |
| **MinIO** | `minio` + `mc` | `9000/tcp`, `9001/tcp` | `/etc/default/minio` | Almacenamiento S3 (respaldos de BD, identidad gráfica, avatares y snapshots opcionales). |
| **Supervisor** | `supervisor` | — | `/etc/supervisor/conf.d/horizon.conf`, `/etc/supervisor/conf.d/reverb.conf` | Mantiene activos permanentemente **Laravel Horizon** y **Laravel Reverb**. |
| **Node.js / Vite** | Node 22 + `npm` | — (build estático) | `vite.config.js`, `resources/js/echo.js` | Compilación de assets frontend (`public/build/`) incluyendo Laravel Echo / Pusher JS. |
| **OpenSSL** | `openssl` (3.x) | — | `/etc/nginx/ssl/` | Generación de CA raíz local y certificado X.509 v3 con SAN para HTTPS en red local. |
| **Cron (Scheduler)** | `cron` | — | `/etc/cron.d/ringcode-scheduler` | Ejecuta `php artisan schedule:run` cada minuto (limpieza horaria de snapshots temporales). |
| **Coturn** *(opcional/prod)* | `coturn` | `3478/udp,tcp`, `49152-65535/udp` | `/etc/turnserver.conf` | Servidor STUN/TURN para retransmitir media WebRTC fuera de LAN (4G/5G y NAT simétrico). |

### 1.2 Paquetes PHP (Composer) clave para Ring Code

Declarados en `composer.json`:
- `laravel/framework: ^13.0` — Núcleo de la aplicación.
- `laravel/sanctum: ^4.0` — Autenticación Bearer Token para la app Android (`/api/v1/*` y `/broadcasting/auth`).
- `laravel/reverb: ^1.0` — Servidor WebSocket compatible con protocolo Pusher v7 para timbrado en vivo y señalización WebRTC.
- `laravel/horizon: ^5.42` — Gestor de colas Redis aisladas (`high`, `default`, `low`, `auditoria`).
- `bacon/bacon-qr-code: ^3.0` — Generación nativa de códigos QR en formato SVG (`QrCodeService`).
- `mongodb/laravel-mongodb: ^5.5` — Registro de auditoría y errores en MongoDB.

---

## 2. Scripts de instalación disponibles en `scripts/`

| Script / Plantilla | Cuándo usarlo |
|---|---|
| `scripts/install/install.sh` | **Instalación limpia desde cero** en Ubuntu 24.04 / 26.04. Instala toda la pila del framework base Mañutí **y** ejecuta automáticamente el módulo `scripts/install/modules/ringcode.sh`. |
| `scripts/install/manuti-install.conf.example` | Plantilla completa de variables para instalación desatendida (`--non-interactive`) de Mañutí + Ring Code. |
| `scripts/install/modules/ringcode.sh` | Módulo reutilizable que configura `.env` de Ring Code, Coturn opcional, migraciones, permisos/rol `Usuario RingCode`, cron del scheduler, HTTPS y reinicio de Horizon/Reverb. |
| `scripts/install-ringcode.sh` | **Instalación sobre el framework base ya instalado.** Configura todo lo específico de Ring Code sin reinstalar MariaDB/MongoDB/Redis/MinIO. |
| `scripts/ringcode-install.conf.example` | Plantilla de configuración para `scripts/install-ringcode.sh`. |
| `scripts/enable-https-selfsigned.sh` | Genera/reutiliza la CA raíz local + certificado X.509 v3 con SAN y alterna Nginx entre modo `--hybrid` y `--strict`. |

---

## 3. Camino A — Instalación limpia desde cero (Ubuntu nuevo)

### Paso 1. Preparar la configuración
Copia la plantilla actualizada y edita tus contraseñas, IP/dominio y opciones de Ring Code:

```bash
cp scripts/install/manuti-install.conf.example scripts/install/manuti-install.conf
nano scripts/install/manuti-install.conf
```

Variables clave a revisar en `scripts/install/manuti-install.conf`:
- `APP_DIR=/var/www/RingCode` y `APP_USER=<tu_usuario_linux>`
- `APP_DOMAIN=<IP_O_DOMINIO>` y `APP_URL=http://<IP_O_DOMINIO>` *(o `https://...` si usas `RINGCODE_HTTPS_MODE=strict`)*
- `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, `REVERB_SCHEME=http` *(comunicación interna PHP → Reverb)*
- `VITE_REVERB_HOST=<IP_O_DOMINIO>`, `VITE_REVERB_PORT=80` *(en modo `hybrid`)* o `443` *(en modo `strict`)*
- `RINGCODE_HTTPS_MODE=hybrid` *(o `strict` con dominio/certificado de confianza)*
- `COTURN_INSTALL=false` *(cambiar a `true` para producción / llamadas fuera de la red local)*
- `FCM_ENABLED=false` *(cambiar a `true` al cargar el JSON de cuenta de servicio de Firebase)*

### Paso 2. Ejecutar el instalador universal
Modo desatendido con tu archivo de configuración:

```bash
sudo bash scripts/install/install.sh \
  --config scripts/install/manuti-install.conf \
  --non-interactive
```

*(O en modo interactivo guiado: `sudo bash scripts/install/install.sh`.)*

El instalador ejecuta automáticamente en orden:
1. Paquetes base, MariaDB, MongoDB, Redis y MinIO.
2. PHP 8.5-FPM, Composer y Node.js 22.
3. Despliegue de Laravel, `.env`, `composer install`, `npm install && npm run build`, `migrate:fresh --seed`.
4. Supervisor para **Horizon** (`/etc/supervisor/conf.d/horizon.conf`) y **Reverb** (`/etc/supervisor/conf.d/reverb.conf`).
5. Virtual host de **Nginx** (`/etc/nginx/sites-available/manuti`).
6. Módulo **`ringcode.sh`**: Coturn (si aplica), variables Ring Code en `.env`, seeder `RingCodePermissionsSeeder`, cron `/etc/cron.d/ringcode-scheduler`, HTTPS en Nginx (`--hybrid` o `--strict`) y recarga final de Horizon/Reverb.

---

## 4. Camino B — Instalación a partir de la instalación base del framework

Si ya tienes el **Mañutí Framework** corriendo en `/var/www/RingCode` (con MariaDB, Redis, MongoDB, PHP 8.5-FPM, Nginx, Horizon y Reverb):

### Opción automatizada (recomendada)

```bash
cd /var/www/RingCode
cp scripts/ringcode-install.conf.example scripts/ringcode-install.conf
nano scripts/ringcode-install.conf

# Ejecución desatendida:
sudo bash scripts/install-ringcode.sh \
  --config scripts/ringcode-install.conf \
  --non-interactive
```

*(También puedes ejecutarlo de forma interactiva con `sudo bash scripts/install-ringcode.sh`.)*

### Equivalente manual paso a paso (qué hace exactamente el script)
1. **Dependencias:** `composer install --no-interaction --optimize-autoloader --no-scripts && php artisan package:discover`
2. **Migraciones de Ring Code:** `php artisan migrate --force` (crea `user_devices`, `doorbells`, `doorbell_members`, `invitations`, `call_logs`).
3. **Permisos y rol por defecto:** `php artisan db:seed --class=RingCodePermissionsSeeder --force` (crea los 6 permisos `ringcode.*`, el rol `Usuario RingCode` y sincroniza permisos en `Super Admin`).
4. **Variables en `.env`:** configura `RINGCODE_*`, `SECURITY_HSTS_ENABLED`, `FCM_*` y `COTURN_*`.
5. **Cron del Scheduler:** crea `/etc/cron.d/ringcode-scheduler` para ejecutar `php artisan schedule:run` cada minuto.
6. **HTTPS en Nginx + build de Vite:** ejecuta `sudo bash scripts/enable-https-selfsigned.sh <IP_O_DOMINIO> --hybrid` (o `--strict`).
7. **Recarga de workers:** ejecuta `php artisan horizon:terminate` (Supervisor reinicia Horizon cargando los supervisores `ringcode-high-supervisor` y `ringcode-low-supervisor`) y `sudo supervisorctl restart reverb`.

---

## 5. Cómo se instaló y configuró WebRTC

### 5.1 Arquitectura WebRTC en Ring Code

Ring Code utiliza **WebRTC Peer-to-Peer (P2P) directo** entre el navegador del visitante (Chrome en `GET /q/{qr_hash}`) y el SDK WebRTC de la app Android del residente. **No se instala un servidor de medios (SFU/MCU)**; el audio y video fluyen directamente cifrados (DTLS-SRTP) entre ambos dispositivos, apoyados por 3 componentes en el servidor:

```text
  [Visitante Chrome HTTPS /q/{hash}]             [App Android Residente]
                 │                                          │
    1. POST /api/v1/public/calls/initiate                   │
                 ├──────────────► [Laravel API] ────────────┤
                 │                     │                    │
                 │        (call.incoming en private-user.X) │
                 │                     ├─────► [Reverb] ───►│ 2. Timbra + foto
                 │                     │                    │
                 │                     │◄── POST /answer ───┤ 3. Contesta
                 │                     │◄── GET /ice-servers┤
                 │                     │◄── /broadcasting/auth (private-call.{uuid})
                 │                     │                    │
                 │◄── call.answered ───┴───── [Reverb]      │
                 │                                          │
    4. POST /public/calls/{uuid}/signal (offer + ICE)       │
                 ├──────────────► [Laravel API] ──► [Reverb]─► 5. webrtc.offer + ICE
                 │                                          │
                 │◄── webrtc.answer + ICE ◄── [Reverb] ◄────┤ 6. POST /calls/{uuid}/signal
                 │                                          │
                 │══════════════ Audio + Video P2P ═════════╡
                 │         (STUN directo en LAN o TURN      │
                 │          Coturn en redes externas)       │
```

### 5.2 Capa 1: Señalización en tiempo real (Laravel Reverb + Nginx + Redis)

1. **Proceso Reverb en Supervisor (`/etc/supervisor/conf.d/reverb.conf`):**
   ```ini
   [program:reverb]
   process_name=%(program_name)s
   command=/usr/bin/php /var/www/RingCode/artisan reverb:start --host=127.0.0.1 --port=8080
   autostart=true
   autorestart=true
   user=manuelaguado
   redirect_stderr=true
   stdout_logfile=/var/www/RingCode/storage/logs/reverb.log
   ```
   - Reverb escucha en `127.0.0.1:8080` (enlace interno PHP → Reverb en `.env`: `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`).
   - El escalamiento por Redis Pub/Sub está activo (`REVERB_SCALING_ENABLED=true`, canal `reverb`).

2. **Proxy WebSocket en Nginx (`/etc/nginx/sites-available/manuti`):**
   Tanto en el bloque `listen 80;` (modo híbrido para `ws://`) como en `listen 443 ssl;` (para `wss://`), Nginx reenvía `/app` y `/apps` a Reverb preservando `Upgrade` y `Connection`:
   ```nginx
   location ~ ^/(app|apps)/ {
       proxy_pass http://127.0.0.1:8080;
       proxy_http_version 1.1;
       proxy_set_header Upgrade $http_upgrade;
       proxy_set_header Connection "Upgrade";
       proxy_set_header Host $host;
       proxy_set_header X-Real-IP $remote_addr;
       proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
       proxy_set_header X-Forwarded-Proto $scheme;
       proxy_read_timeout 60s;
       proxy_connect_timeout 60s;
   }
   ```

3. **Autenticación dual en `POST /broadcasting/auth` (`BroadcastingAuthController`):**
   - Excluida de CSRF en `bootstrap/app.php`.
   - Visitante: valida header `X-Visitor-Token` contra Redis para autorizar únicamente `private-call.{call_uuid}`.
   - Residente Android: autentica con `Authorization: Bearer {token}` (Sanctum) y valida las reglas de `routes/channels.php` (`private-user.{user_id}` y `private-call.{call_uuid}`).

4. **Correcciones críticas de señalización WebRTC implementadas en el backend y visitante web:**
   - **Sincronización con `call.answered` (`App\Events\RingCode\CallAnswered`):** El visitante en Chrome genera y guarda en memoria el SDP `offer` y sus `ice-candidate`, pero **espera a recibir `call.answered`** (emitido por `CallController::answer` y reafirmado por `BroadcastingAuthController` con `resident_channel_ready: true` cuando Android autentica `private-call.{uuid}`). Así se evita que el `offer` se pierda antes de que el residente conteste, con reintento automático del `offer` cada 3 s (máx. 3 intentos) hasta recibir `webrtc.answer`.
   - **Normalización CRLF (`\r\n`) del SDP:** El middleware global `TrimStrings` de Laravel elimina el `\r\n` final de cadenas entrantes; Google Chrome exige estrictamente `\r\n` en cada línea del SDP (incluida la última) y rechazaba `setRemoteDescription` con `Invalid SDP line`. Tanto `PublicCallController::signal` como `CallController::signal` y `visitor.blade.php` normalizan todos los saltos de línea a `\r\n` y garantizan el `\r\n` final.
   - **Keepalive WebSocket (`pusher:ping`):** `visitor.blade.php` envía `{"event":"pusher:ping","data":{}}` cada 25 s para impedir que Nginx cierre la conexión por `proxy_read_timeout 60s`.
   - **Contratos de eventos en `private-call.{call_uuid}`:**
     - `call.answered` → `{"call_uuid", "answered_by_user_id", "resident_channel_ready"}`
     - `webrtc.offer` → `{"call_uuid", "sender": "visitor", "payload": {"type": "offer", "sdp": "..."}}`
     - `webrtc.answer` → `{"call_uuid", "sender": "resident", "user_id", "payload": {"type": "answer", "sdp": "..."}}`
     - `webrtc.ice-candidate` → `{"call_uuid", "sender": "visitor"|"resident", "payload": {"candidate", "sdpMid", "sdpMLineIndex"}}`
     - `call.ended` → `{"call_uuid", "ended_by", "reason"}`
   - **Requisito en Android:** `PeerConnection.RTCConfiguration` debe configurar `sdpSemantics = PeerConnection.SdpSemantics.UNIFIED_PLAN` para interoperar con el SDP Unified Plan de Chrome.

### 5.3 Capa 2: Contexto seguro HTTPS y `Permissions-Policy` para Chrome

Google Chrome bloquea `navigator.mediaDevices.getUserMedia` (cámara/micrófono) y `navigator.geolocation` (GPS) si la página no se carga bajo **HTTPS**.

1. **Certificado autofirmado X.509 v3 con SAN (`scripts/enable-https-selfsigned.sh`):**
   - Genera una **CA raíz local** (`/etc/nginx/ssl/ringcode-root-ca.crt` + `.key`, 10 años) y un certificado de servidor (`/etc/nginx/ssl/ringcode.crt`, `/etc/nginx/ssl/ringcode-fullchain.crt`, `/etc/nginx/ssl/ringcode.key`, 365 días) con extensión `subjectAltName = IP:<IP>,IP:127.0.0.1,DNS:localhost` (obligatoria en Chrome moderno).
2. **Dos modos de operación soportados:**
   - **Modo Híbrido (`--hybrid`, ideal para pruebas LAN sin modificar SSL en Android):**
     ```bash
     sudo bash scripts/enable-https-selfsigned.sh 192.168.16.197 --hybrid
     ```
     - Puerto `80` (HTTP): atiende `/api/*`, `/broadcasting/auth`, `ws://.../app/*` y panel web; **redirige `301` solo `location ^~ /q/` hacia `https://`**.
     - Puerto `443` (HTTPS): atiende `/q/*`, `/api/v1/public/*`, `/broadcasting/auth` y `wss://.../app/*`.
     - `.env`: `APP_URL=http://<IP>`, `VITE_REVERB_PORT=80`, `VITE_REVERB_SCHEME=http`, `SECURITY_HSTS_ENABLED=false`.
     - `PublicDoorbellWebController`, `visitor.blade.php` y `echo.js` promueven automáticamente a `wss://...:443` cuando la página se abre en `https://`, mientras `CallLog::snapshotUrl()` usa `APP_URL` (`http://`) para que Android descargue los snapshots sin errores de certificado.
   - **Modo Estricto (`--strict`, recomendado en producción con dominio real + Let's Encrypt/Cloudflare, o con la CA local instalada en Android):**
     ```bash
     sudo bash scripts/enable-https-selfsigned.sh <DOMINIO_O_IP> --strict
     ```
     - Redirige todo el tráfico `80 → 443`, configura `APP_URL=https://...`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https`.
     - Si se usa certificado autofirmado en modo `--strict` con Android, la app debe incluir `/etc/nginx/ssl/ringcode-root-ca.crt` en `app/src/main/res/raw/ringcode_root_ca.crt` y declararlo en `network_security_config.xml`.
3. **Cabecera `Permissions-Policy` (`app/Http/Middleware/SecurityHeaders.php`):**
   - En rutas `/q/*` emite `Permissions-Policy: geolocation=(self), microphone=(self), camera=(self)`.
   - En el resto del sistema mantiene bloqueados esos permisos (`geolocation=(), microphone=(), camera=()`).
   - `SECURITY_HSTS_ENABLED=false` desactiva `Strict-Transport-Security` en entorno local autofirmado para que Chrome permita pulsar *"Configuración avanzada → Acceder (sitio no seguro)"*; en producción con certificado válido debe ponerse en `true`.

### 5.4 Capa 3: Servidores STUN / TURN (Coturn)

- **En red local (misma Wi-Fi):** basta con STUN público (`COTURN_STUN_URLS=stun:stun.l.google.com:19302`) porque ambos equipos intercambian candidatos UDP `host` directos (ej. `192.168.16.168 ↔ 192.168.16.101`).
- **En producción / redes distintas (4G/5G, Wi-Fi corporativo o NAT simétrico):** se requiere **Coturn**.
  - `IceServerService` (`GET /api/v1/calls/ice-servers` y `POST /api/v1/public/calls/initiate`) genera credenciales efímeras REST compatibles con Coturn:
    - `username = "{timestamp_expiracion}:{id_usuario}"`
    - `credential = base64(HMAC-SHA1(username, COTURN_STATIC_AUTH_SECRET))`
  - Para instalar y configurar Coturn automáticamente en el servidor:
    1. En `scripts/ringcode-install.conf` (o `manuti-install.conf`), definir:
       ```ini
       COTURN_INSTALL=true
       COTURN_REALM=tu-dominio.com
       COTURN_PUBLIC_HOST=tu-dominio.com
       COTURN_EXTERNAL_IP=IP_PUBLICA/IP_PRIVADA   # si hay NAT; vacío si tiene IP pública directa
       COTURN_PORT=3478
       COTURN_MIN_PORT=49152
       COTURN_MAX_PORT=65535
       ```
    2. Ejecutar `sudo bash scripts/install-ringcode.sh --config scripts/ringcode-install.conf --non-interactive`.
    3. Asegurar apertura en el firewall perimetral/cloud de los puertos **`3478/udp`**, **`3478/tcp`** y el rango de media **`49152-65535/udp`**.

---

## 6. Colas Horizon, Scheduler y Notificaciones Push (FCM HTTP v1)

### 6.1 Horizon (`config/horizon.php`)
Ring Code utiliza 3 niveles de colas aisladas en Redis:
- **`high`** (`ringcode-high-supervisor`, timeout 15 s, 3 reintentos): `SendIncomingCallFcmJob`, `SendCallCancelledFcmJob`.
- **`default`** (`supervisor-1`): `SendVerificationEmailJob`, `SendPasswordResetEmailJob`, `SendInvitationNotificationJob`.
- **`low`** (`ringcode-low-supervisor`, timeout 120 s): `CleanupCallSnapshotsJob`.

> **Importante:** Cada vez que se modifique `config/horizon.php` o `.env`, recarga Horizon con:
> ```bash
> php artisan horizon:terminate
> ```
> Supervisor relanzará el proceso automáticamente con las colas actualizadas.

### 6.2 Laravel Scheduler (`/etc/cron.d/ringcode-scheduler`)
Ejecuta `CleanupCallSnapshotsJob` cada hora (`routes/console.php`, `->onOneServer()`) para borrar fotografías de visitantes con antigüedad mayor a `RINGCODE_SNAPSHOT_RETENTION_HOURS` (por defecto 24 h).

### 6.3 Configuración de Firebase Cloud Messaging (HTTP v1)
Sin FCM, la app Android solo timbra cuando está abierta y conectada a Reverb por WebSocket. Para despertar el teléfono con la app cerrada o pantalla apagada:
1. En Firebase Console → *Configuración del proyecto → Cuentas de servicio*, genera una clave privada JSON.
2. Guárdala fuera de `public/`, por ejemplo en `/var/www/RingCode/storage/app/private/firebase-service-account.json` con permisos `640` (`chown manuelaguado:www-data`).
3. Configura en `.env`:
   ```env
   FCM_ENABLED=true
   FCM_PROJECT_ID=tu-firebase-project-id
   FCM_CREDENTIALS_PATH=/var/www/RingCode/storage/app/private/firebase-service-account.json
   FCM_TIMEOUT=5
   ```
4. Recarga caché y Horizon:
   ```bash
   php artisan config:clear && php artisan horizon:terminate
   ```
5. En la app Android, asegúrate de enviar el token real de Firebase Messaging en `POST /api/v1/auth/login`, `POST /api/v1/auth/verify-email` o `PUT /api/v1/user/fcm-token` (no placeholders como `pending_fcm_token`).

---

## 7. Roles, Permisos y Panel Web de Ring Code

- **Seeder:** `Database\Seeders\RingCodePermissionsSeeder` (incluido en `AclFullPermissionsSeeder` y `DatabaseSeeder`).
- **Rol por defecto para usuarios registrados desde la app:** **`Usuario RingCode`** (asignado automáticamente en `RingCodeAuthController::register`, con respaldo defensivo en `verifyEmail` y `login`).
- **Permisos asignados a `Usuario RingCode`:**
  - `ringcode.doorbells.view`
  - `ringcode.doorbells.manage`
  - `ringcode.members.manage`
  - `ringcode.invitations.manage`
  - `ringcode.calls.manage`
  - `ringcode.devices.manage`
  - `edicion.perfil`
- **Sección en el menú lateral (`App\View\Components\Backend\Sidebar`):** debajo de **Framework** aparece la sección **Ring Code** con:
  - **Mis Timbres** (`/ringcode/timbres`) — CRUD, QR SVG, geovalla, modo pausa, miembros, códigos de 8 dígitos y unidades de condominio.
  - **Invitaciones** (`/ringcode/invitaciones`) — Canje de código de 8 dígitos, aceptar/rechazar pendientes e historial.
  - **Bitácora de Llamadas** (`/ringcode/llamadas`) — Filtros por timbre/estado y visor de snapshots.
  - **Mis Dispositivos** (`/ringcode/dispositivos`) — Dispositivos vinculados y estado de token FCM.

---

## 8. Verificación post-instalación y solución de problemas

### 8.1 Comandos de verificación rápida

```bash
# 1. Servicios del sistema
sudo systemctl status nginx php8.5-fpm mariadb redis-server mongod supervisor --no-pager

# 2. Workers Horizon y Reverb
sudo supervisorctl status
ps aux | grep -E "ringcode-high-supervisor|reverb:start" | grep -v grep

# 3. Endpoints HTTP / HTTPS y redirección QR
curl -i http://<IP>/api/v1/health
curl -kI https://<IP>/up
curl -I http://<IP>/q/test   # Debe responder 301 -> https://<IP>/q/test

# 4. Suite de pruebas automatizadas de Ring Code
cd /var/www/RingCode && php artisan test tests/Feature/RingCode/
```

### 8.2 Problemas frecuentes y solución

| Síntoma | Causa | Solución |
|---|---|---|
| Chrome muestra `Cannot read properties of undefined (reading 'getUserMedia')` | Se accedió por `http://` sobre una IP de red local | Ejecutar `sudo bash scripts/enable-https-selfsigned.sh <IP> --hybrid` y abrir por `https://`. |
| Android muestra `CertPathValidatorException: Trust anchor for certification path not found` | La app apunta a `https://` con certificado autofirmado sin CA de confianza | En pruebas LAN usar modo `--hybrid` y apuntar API Android a `http://<IP>`; en HTTPS estricto incluir `ringcode-root-ca.crt` en `network_security_config.xml` o usar certificado público (Let's Encrypt). |
| La app móvil no suena al timbrar con la app abierta | Android no suscrito a `private-user.{id}` o no escucha `"call.incoming"` | Verificar canales activos en Reverb y confirmar en Android que parsea el JSON string de `data` y tolera `unit_label: null`. |
| La app móvil no suena con la app cerrada / en segundo plano | `FCM_ENABLED=false`, Horizon sin cola `high`, o `fcm_token` placeholder | Configurar credenciales Firebase en `.env`, ejecutar `php artisan horizon:terminate` y registrar token FCM real desde Android. |
| Se queda en `"Conectando..."` o `"Negociando WebRTC"` sin video | 1) Android sin `SdpSemantics.UNIFIED_PLAN`; 2) SDP sin `\r\n` final; 3) Llamada entre redes distintas sin TURN | Verificar `UNIFIED_PLAN` en Android, mantener actualizada la normalización `\r\n` del backend y habilitar Coturn (`COTURN_INSTALL=true`) para redes externas. |
| `403 Forbidden` en API `/api/v1/doorbells` o `/ringcode/*` | Usuario creado manualmente sin rol asignado | Asignar el rol `Usuario RingCode` (o ejecutar `php artisan db:seed --class=RingCodePermissionsSeeder`). |
