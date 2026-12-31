# RingCode (`ringcode/core`): implementación, operación e inmutabilidad

Este documento concentra las instrucciones específicas del paquete `packages/ringcode` sobre el framework anfitrión **Mañutí** (`Laravel 13`).

RingCode es un paquete Laravel desacoplado que provee el sistema de intercomunicación QR y WebRTC (timbres individuales y de condominio, geovalla, invitaciones por correo y código de 8 dígitos, llamadas con bloqueo atómico, señalización WebRTC sobre Reverb, push FCM HTTP v1, vista pública de visitantes y panel web administrativo). El framework anfitrión Mañutí proporciona la autenticación base, usuarios (`App\Models\Usuario`), roles, permisos, layouts, assets y cola base.

## Homologación con el Manual de Sincronización e Inmutabilidad

El flujo de sincronización con Mañutí y la frontera de inmutabilidad siguen el mismo estándar homologado de Simpledoc:

- [ficha-entorno-ringcode.md](../../docs/ficha-entorno-ringcode.md)

Variables homologadas para este repositorio:

```text
PROJECT_DIR=/var/www/RingCode
SOURCE_REMOTE=upstream       (https://github.com/activemediacdmx/Framedev12.git)
SOURCE_BRANCH=main
PUBLISH_REMOTE=origin        (https://github.com/manuelemiliano/ringcode-server.git)
BASE_BRANCH=framework-base
WORKING_BRANCH=inmutabilidad
PACKAGE_DIR=packages/ringcode
PACKAGE_NAME=ringcode/core
GUARD_SCRIPT=packages/ringcode/scripts/guardia-inmutabilidad.sh
VALIDATE_COMPOSER_JSON=1
PHPSTAN_CONFIG=packages/ringcode/phpstan.neon
PHPUNIT_CONFIG=packages/ringcode/phpunit.xml
TEST_PATH=packages/ringcode/tests
```

### Guardia de inmutabilidad

Antes de confirmar o publicar cambios, verifica siempre que no existan modificaciones fuera de la frontera permitida (`composer.json`, `composer.lock`, `packages/ringcode/*`, `.github/*`, `docs/*`, `public/ayuda/*`):

```bash
# Incluir cambios confirmados, working tree y archivos sin seguimiento
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base local

# Validar únicamente commits confirmados entre framework-base y HEAD
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base confirmed
```

Con `VALIDATE_COMPOSER_JSON=1`, el único cambio semántico permitido en el `composer.json` raíz respecto a `framework-base:composer.json` es el repositorio path `packages/ringcode` y la dependencia `"ringcode/core": "@dev"`.

---

## Alcance del paquete y arquitectura desacoplada

Toda la lógica propia de RingCode reside bajo `packages/ringcode/` (namespace PSR-4 `RingCode\` y pruebas `RingCode\Tests\`):

```text
packages/ringcode/
├── .env.ringcode.example     Plantilla de variables de entorno del paquete
├── .gitignore                Reglas locales (.phpstan-cache, ringcode-install.conf)
├── composer.json             Paquete ringcode/core con autodiscovery de Laravel
├── phpstan.neon              Larastan nivel 9 sobre src/
├── phpunit.xml               Suite Unit + Feature del paquete
├── config/ringcode.php       Configuración de negocio, HTTP proxies, HSTS y Horizon
├── database/migrations/      Migraciones del dominio RingCode
├── resources/views/          Vistas Blade bajo el namespace ringcode::
├── routes/
│   ├── api.php               Endpoints /api/v1/* (públicos y protegidos con Sanctum)
│   ├── channels.php          Canales privados user.{user_id} y call.{call_uuid}
│   └── web.php               /broadcasting/auth, /{prefix}/{qr_hash}, /ringcode/*
├── scripts/                  Guardia de inmutabilidad y scripts operativos
├── src/
│   ├── RingCodeServiceProvider.php
│   ├── Console/Commands/     SeedRingCodeCommand (php artisan ringcode:seed)
│   ├── Database/Seeders/     RingCodePermissionsSeeder, RingCodeSeeder
│   ├── Events/               Eventos de llamadas, invitaciones y señalización WebRTC
│   ├── Http/Controllers/     API v1, BroadcastingAuth, visitante público y panel web
│   ├── Http/Middleware/      RingCodeSecurityHeaders
│   ├── Http/Resources/       API Resources (DoorbellResource, RingCodeUserResource)
│   ├── Jobs/                 Notificaciones FCM, correos y limpieza de snapshots
│   ├── Mail/                 Mailables de verificación, recuperación e invitación
│   ├── Models/               CallLog, Doorbell, DoorbellMember, Invitation, UserDevice
│   ├── Services/             Fcm, Geofence, IceServer, QrCode, TemporaryCode
│   ├── Support/              RingCodeMenu, RingCodePermissionDefinitions
│   └── View/                 PackageSidebar
└── tests/                    Suites Unit y Feature del paquete
```

### Integración sin modificar el framework (`RingCodeServiceProvider`)

El `RingCodeServiceProvider` desacopla por completo los puntos de extensión que antes modificaban archivos de Mañutí:

- **Horizon supervisors:** `register()` inyecta de forma idempotente `ringcode-high-supervisor` (cola `high`) y `ringcode-low-supervisor` (cola `low`) en `horizon.environments.production` y `horizon.environments.local` desde `config/ringcode.php`, por lo que persisten incluso con `php artisan config:cache`.
- **TrustProxies:** `boot()` configura `TrustProxies::at(...)` y `TrustProxies::withHeaders(...)` leyendo `TRUST_PROXIES` y `TRUST_PROXY_HEADERS` vía `config('ringcode.http.*')`.
- **RingCodeSecurityHeaders:** registrado como middleware global *prepend* (`prependMiddleware`) para ejecutarse en fase de respuesta después del `SecurityHeaders` del framework; relaja `Permissions-Policy` (`geolocation=(self), microphone=(self), camera=(self)`) únicamente en `/{public_qr_prefix}/*` y elimina `Strict-Transport-Security` cuando `SECURITY_HSTS_ENABLED=false`.
- **Broadcasting dual sin CSRF:** excluye `broadcasting/auth` mediante `ValidateCsrfToken::except(['broadcasting/auth'])`, carga `routes/channels.php` y registra `GET|POST /broadcasting/auth` con middleware `web` sin CSRF apuntando a `RingCode\Http\Controllers\Api\V1\BroadcastingAuthController` (soporta Sanctum y `X-Visitor-Token`).
- **Rate Limiting:** registra los limitadores `ringcode-auth-email`, `ringcode-public` y `ringcode-public-call-initiate`.
- **PackageSidebar:** reemplaza el componente Blade `backend.sidebar` con `RingCode\View\PackageSidebar`, anexando la sección **Ring Code** definida en `RingCode\Support\RingCodeMenu`.
- **Scheduler:** mediante `callAfterResolving(Schedule::class, ...)`, programa `CleanupCallSnapshotsJob` en la cola `low` cada hora (`ringcode-cleanup-call-snapshots`, `onOneServer()`).
- **Rutas API, Web y Channels:** cargadas desde `packages/ringcode/routes/{api,web,channels}.php` (prefijo `/api` + middleware `api` para `api.php`).

### Permisos canónicos

Definidos en `packages/ringcode/src/Support/RingCodePermissionDefinitions.php`:

```text
ringcode.doorbells.view
ringcode.doorbells.manage
ringcode.members.manage
ringcode.invitations.manage
ringcode.calls.manage
ringcode.devices.manage
```

El menú del panel web (`/ringcode/*`) expone: **Mis Timbres**, **Invitaciones**, **Bitácora de Llamadas** y **Mis Dispositivos**, visibles según los permisos anteriores.

---

## Variables de entorno

Las variables específicas de RingCode se documentan en la plantilla del paquete:

```text
packages/ringcode/.env.ringcode.example
```

Copia ese bloque al `.env` raíz de la aplicación y ajusta los valores según tu entorno (no guardes secretos reales en el repositorio):

- **Negocio y TTLs:** `RINGCODE_DEFAULT_APP_ROLE`, `RINGCODE_PUBLIC_QR_PREFIX`, `RINGCODE_ANDROID_APP_URL`, `RINGCODE_*_TTL`, `RINGCODE_GEOFENCE_*`, `RINGCODE_SNAPSHOT_*`, `RINGCODE_RATE_LIMIT_*`.
- **Seguridad y Proxies:** `SECURITY_HSTS_ENABLED`, `TRUST_PROXIES`, `TRUST_PROXY_HEADERS`.
- **Firebase Cloud Messaging (HTTP v1):** `FCM_ENABLED`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS_PATH`, `FCM_CREDENTIALS_JSON`, `FCM_STATIC_ACCESS_TOKEN`, `FCM_ENDPOINT_TEMPLATE`, `FCM_OAUTH_TOKEN_URI`, `FCM_TIMEOUT`.
- **WebRTC / Coturn (STUN/TURN):** `COTURN_STUN_URLS`, `COTURN_TURN_URLS`, `COTURN_STATIC_AUTH_SECRET`, `COTURN_CREDENTIAL_TTL`.
- **Reverb público:** `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME`.

---

## Migraciones y Seeders de RingCode

### Migraciones

Las migraciones del paquete se encuentran en:

```text
packages/ringcode/database/migrations
```

Se cargan automáticamente mediante `loadMigrationsFrom(...)`. Para ejecutar todas las migraciones pendientes o únicamente las del paquete:

```bash
# Todas las pendientes (recomendado en producción)
php artisan migrate --force

# Solo las migraciones del paquete RingCode
php artisan migrate --path=packages/ringcode/database/migrations
```

### Seeders

El comando oficial del paquete es:

```bash
php artisan ringcode:seed
```

Este comando ejecuta de forma idempotente `RingCode\Database\Seeders\RingCodeSeeder` (que invoca `RingCodePermissionsSeeder`) y:

1. Registra los 6 permisos definidos en `RingCodePermissionDefinitions`.
2. Crea o actualiza el rol predeterminado (`Usuario RingCode`) con los permisos correspondientes.
3. Asigna los permisos de RingCode al rol `Super Admin` cuando existe.

También puede ejecutarse directamente el seeder agrupador:

```bash
php artisan db:seed --class="RingCode\\Database\\Seeders\\RingCodeSeeder" --force
```

### Importante sobre `DatabaseSeeder` y `migrate:fresh --seed`

El `DatabaseSeeder` raíz del framework Mañutí se mantiene intacto y **no invoca automáticamente** `RingCodeSeeder`. Por ello, después de una reconstrucción completa en desarrollo o pruebas con `migrate:fresh --seed`, es obligatorio ejecutar explícitamente:

```bash
php artisan ringcode:seed
php artisan optimize:clear
```

(O equivalentemente `php artisan db:seed --class="RingCode\\Database\\Seeders\\RingCodeSeeder" --force`).

Si se omite este paso, las tablas existirán pero faltarán los permisos y el rol `Usuario RingCode`, impidiendo el acceso a las vistas y acciones protegidas de RingCode.

---

## Despliegue normal en producción

Procedimiento recomendado para publicar una actualización sin eliminar datos existentes:

```bash
cd /var/www/RingCode

git fetch origin
git pull --ff-only

composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan ringcode:seed

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Después recarga los servicios en ejecución (ajusta la versión de PHP-FPM si aplica):

```bash
sudo systemctl reload php8.5-fpm
php artisan horizon:terminate
sudo supervisorctl restart reverb
```

### Orden recomendado

```text
1. Actualizar el código y validar la guardia de inmutabilidad.
2. Instalar dependencias Composer.
3. Ejecutar migraciones pendientes (migrate --force).
4. Ejecutar php artisan ringcode:seed (idempotente).
5. Limpiar y reconstruir cachés (config, route, view).
6. Recargar PHP-FPM, Horizon y Reverb.
7. Verificar salud HTTP/HTTPS, rutas, scheduler, llamadas y permisos.
```

### Precauciones de producción

No ejecutar nunca en producción con datos reales:

```bash
php artisan migrate:fresh --seed
```

---

## Scripts operativos (`packages/ringcode/scripts/`)

Todos los scripts específicos de RingCode se encuentran consolidados dentro del paquete:

| Script | Propósito |
|---|---|
| `packages/ringcode/scripts/guardia-inmutabilidad.sh` | Verifica que no existan cambios fuera de la frontera permitida respecto a `framework-base`. |
| `packages/ringcode/scripts/install-ringcode.sh` | Configura RingCode sobre una instalación base de Mañutí (`.env`, migraciones, `ringcode:seed`, scheduler, Coturn opcional, HTTPS y recarga de Horizon/Reverb). |
| `packages/ringcode/scripts/ringcode-install.conf.example` | Plantilla de configuración para `--config` en `install-ringcode.sh` (copiar a `packages/ringcode/scripts/ringcode-install.conf`, ignorado en Git). |
| `packages/ringcode/scripts/modules/ringcode.sh` | Módulo reutilizable invocado por `install-ringcode.sh` (usa librerías base de `scripts/install/lib/common.sh` del framework). |
| `packages/ringcode/scripts/enable-https-selfsigned.sh` | Genera CA local + certificado X.509 v3 y configura Nginx en modo `--hybrid` (LAN API HTTP + `/q/*` HTTPS) o `--strict` (todo HTTPS). |
| `packages/ringcode/scripts/apply-cloudflare-tunnel.sh` | Configura Nginx y MinIO para exponer RingCode detrás de Cloudflare Tunnel (`https://ringcode.ulew.mx` → `:80`) y acceso LAN. |

Ejemplos de uso:

```bash
# Instalación asistida / no interactiva sobre framework base Mañutí
cp packages/ringcode/scripts/ringcode-install.conf.example packages/ringcode/scripts/ringcode-install.conf
sudo bash packages/ringcode/scripts/install-ringcode.sh \
  --config packages/ringcode/scripts/ringcode-install.conf \
  --non-interactive

# Habilitar HTTPS autofirmado en modo híbrido (LAN)
sudo bash packages/ringcode/scripts/enable-https-selfsigned.sh 192.168.16.197 --hybrid

# Aplicar configuración detrás de Cloudflare Tunnel
sudo bash packages/ringcode/scripts/apply-cloudflare-tunnel.sh
```

---

## Protocolo de sincronización futura con Mañutí

Para incorporar actualizaciones oficiales del framework **Mañutí** sin perder ni mezclar código de RingCode:

```bash
cd /var/www/RingCode

# 1. Actualizar framework-base desde el remoto oficial de Mañutí (upstream)
git fetch upstream
git checkout framework-base
git merge --ff-only upstream/main

# 2. Integrar en la rama de trabajo de RingCode
git checkout inmutabilidad   # (o main una vez fusionada)
git merge framework-base

# 3. Instalar dependencias y validar inmutabilidad + calidad
composer install
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base local
php vendor/bin/phpstan analyse -c packages/ringcode/phpstan.neon --memory-limit=1G --no-progress
php vendor/bin/phpunit -c packages/ringcode/phpunit.xml --no-coverage
php vendor/bin/phpunit --no-coverage
```

> Si en el entorno aún no está registrado `upstream`, agrégalo con:
> `git remote add upstream https://github.com/activemediacdmx/Framedev12.git`

---

## Comandos de verificación y calidad

> **Nota sobre permisos:** En este entorno `vendor/bin/*` se invoca siempre a través de `php`.

```bash
# 1. Guardia de inmutabilidad (working tree + commits / solo commits)
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base local
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base confirmed

# 2. Análisis estático Larastan Nivel 9 (paquete RingCode)
php vendor/bin/phpstan analyse -c packages/ringcode/phpstan.neon --memory-limit=1G --no-progress

# 3. Pruebas PHPUnit del paquete RingCode (incluye GuardiaInmutabilidadTest)
php vendor/bin/phpunit -c packages/ringcode/phpunit.xml --no-coverage

# 4. Regresión completa del framework anfitrión Mañutí
php vendor/bin/phpunit --no-coverage

# 5. Verificación rápida de rutas, scheduler y migraciones
php artisan route:list --path=ringcode
php artisan route:list --path=api/v1
php artisan route:list --path=broadcasting/auth
php artisan schedule:list
php artisan migrate:status
```

### Checklist posterior al despliegue

```text
[ ] Login y registro / verificación de correo funcionan.
[ ] El sidebar muestra la sección Ring Code (Mis Timbres, Invitaciones, Bitácora, Mis Dispositivos).
[ ] /api/v1/health responde correctamente.
[ ] /broadcasting/auth autentica tanto usuarios Sanctum como visitantes con X-Visitor-Token sin error CSRF (419).
[ ] /q/{qr_hash} entrega la vista del visitante con Permissions-Policy habilitada para cámara, micrófono y GPS.
[ ] Horizon procesa colas high y low (ringcode-high-supervisor y ringcode-low-supervisor activos).
[ ] php artisan schedule:list muestra ringcode-cleanup-call-snapshots.
[ ] Reverb atiende suscripciones WebSocket correctamente.
[ ] bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base confirmed retorna EXIT 0.
```
