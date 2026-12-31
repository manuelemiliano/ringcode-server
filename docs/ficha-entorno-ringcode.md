# Ficha de Entorno — RingCode (`ringcode/core`) sobre Mañutí

> Documento homologado con el Manual de Sincronización e Inmutabilidad de **Simpledoc** (`/var/www/simpledoc`).
> Esta ruta (`docs/*`) forma parte de la frontera permitida por `guardia-inmutabilidad.sh`.

## 1. Variables Homologadas del Repositorio

| Variable | Valor | Notas |
|---|---|---|
| `PROJECT_DIR` | `/var/www/RingCode` | Directorio raíz del proyecto |
| `REFERENCE_PROJECT_DIR` | `/var/www/simpledoc` | Referencia de arquitectura (solo lectura) |
| `SOURCE_REMOTE` | `upstream` | `https://github.com/activemediacdmx/Framedev12.git` |
| `SOURCE_BRANCH` | `main` | Rama oficial del framework Mañutí |
| `PUBLISH_REMOTE` | `origin` | `https://github.com/manuelemiliano/ringcode-server.git` |
| `BASE_BRANCH` | `framework-base` | Instantánea limpia de Mañutí sin código de RingCode |
| `WORKING_BRANCH` | `inmutabilidad` | Rama de trabajo para el desacoplamiento e integración |
| `PACKAGE_DIR` | `packages/ringcode` | Raíz del paquete desacoplado |
| `PACKAGE_NAME` | `ringcode/core` | Nombre Composer (`"ringcode/core": "@dev"`) |
| `PACKAGE_NAMESPACE` | `RingCode\\` | PSR-4 → `packages/ringcode/src/` |
| `TEST_NAMESPACE` | `RingCode\\Tests\\` | PSR-4 dev → `packages/ringcode/tests/` |
| `SERVICE_PROVIDER` | `RingCode\\RingCodeServiceProvider` | Registrado por autodiscovery Composer/Laravel |
| `GUARD_SCRIPT` | `packages/ringcode/scripts/guardia-inmutabilidad.sh` | Validador de frontera de inmutabilidad |
| `VALIDATE_COMPOSER_JSON` | `1` | Validación semántica estricta de `composer.json` raíz |
| `PHPSTAN_CONFIG` | `packages/ringcode/phpstan.neon` | Larastan Nivel 9 sobre `src/` |
| `PHPUNIT_CONFIG` | `packages/ringcode/phpunit.xml` | Suites `RingCode Unit` y `RingCode Feature` |
| `TEST_PATH` | `packages/ringcode/tests` | Ubicación de pruebas del paquete |

> **Nota sobre remotos locales:** En el entorno actual solo está configurado `origin`. Para habilitar sincronizaciones futuras con el repositorio oficial de Mañutí, registrar `upstream`:
> ```bash
> git remote add upstream https://github.com/activemediacdmx/Framedev12.git
> ```

---

## 2. Entorno de Ejecución

- **Runtime:** PHP `8.5.4` (requisito del paquete: `^8.4`)
- **Framework anfitrión:** Laravel `13` (Mañutí)
- **Análisis estático:** PHPStan `2.2.8` + Larastan `3.8` (Nivel `9`)
- **Pruebas:** PHPUnit `12.5.33`
- **Servicios asociados:** Nginx, PHP-FPM (`php8.5-fpm`), MariaDB, Redis, MongoDB, Supervisor (Horizon + Reverb), Coturn (opcional para STUN/TURN WebRTC), MinIO (opcional), Cloudflare Tunnel (opcional).
- **Invocación de binarios:** `vendor/bin/*` no cuenta con bit `+x` directo; ejecutar siempre con `php vendor/bin/phpstan` y `php vendor/bin/phpunit`.

---

## 3. Frontera de Inmutabilidad

La guardia `packages/ringcode/scripts/guardia-inmutabilidad.sh` exige que cualquier diferencia entre `framework-base` y la rama de trabajo pertenezca exclusivamente a:

```text
composer.json      (solo añadir repo path packages/ringcode y require ringcode/core: @dev)
composer.lock
packages/ringcode/*
.github/*
docs/*
public/ayuda/*
```

Cualquier modificación fuera de esas rutas (incluyendo `app/`, `bootstrap/`, `config/`, `database/`, `resources/`, `routes/`, `scripts/`, `tests/`, `.env.example`, `.gitignore`, `phpunit.xml`, `README.md`, `package-lock.json`) hace fallar la guardia con código de salida `1`.

---

## 4. Variables de Entorno de RingCode

Plantilla oficial: [packages/ringcode/.env.ringcode.example](../packages/ringcode/.env.ringcode.example).

Grupos principales:
- **Aplicación y rol:** `RINGCODE_DEFAULT_APP_ROLE`, `RINGCODE_PUBLIC_QR_PREFIX`, `RINGCODE_ANDROID_APP_URL`.
- **TTLs / Geovalla / Snapshots / Rate Limiting:** `RINGCODE_EMAIL_VERIFICATION_TTL`, `RINGCODE_PASSWORD_RESET_TTL`, `RINGCODE_INVITE_CODE_TTL`, `RINGCODE_VISITOR_TOKEN_TTL`, `RINGCODE_CALL_ANSWER_LOCK_TTL`, `RINGCODE_GEOFENCE_*`, `RINGCODE_SNAPSHOT_*`, `RINGCODE_RATE_LIMIT_*`.
- **Seguridad y proxies:** `SECURITY_HSTS_ENABLED`, `TRUST_PROXIES`, `TRUST_PROXY_HEADERS`.
- **Firebase Cloud Messaging (HTTP v1):** `FCM_ENABLED`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS_PATH`, `FCM_CREDENTIALS_JSON`, `FCM_STATIC_ACCESS_TOKEN`, `FCM_ENDPOINT_TEMPLATE`, `FCM_OAUTH_TOKEN_URI`, `FCM_TIMEOUT`.
- **WebRTC STUN/TURN (Coturn):** `COTURN_STUN_URLS`, `COTURN_TURN_URLS`, `COTURN_STATIC_AUTH_SECRET`, `COTURN_CREDENTIAL_TTL`.
- **Reverb público:** `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME`.

---

## 5. Comandos Oficiales

### Guardia de inmutabilidad

```bash
# Modo local (commits + working tree + untracked)
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base local

# Modo confirmed (solo commits entre framework-base y HEAD)
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base confirmed
```

### Calidad y pruebas

```bash
# Larastan Nivel 9 (solo paquete RingCode)
php vendor/bin/phpstan analyse -c packages/ringcode/phpstan.neon --memory-limit=1G --no-progress

# PHPUnit paquete RingCode (Unit + Feature + GuardiaInmutabilidadTest)
php vendor/bin/phpunit -c packages/ringcode/phpunit.xml --no-coverage

# PHPUnit framework anfitrión (regresión total)
php vendor/bin/phpunit --no-coverage
```

### Operación Artisan

```bash
# Migraciones
php artisan migrate --force
php artisan migrate --path=packages/ringcode/database/migrations

# Seeders (idempotente; obligatorio tras migrate:fresh --seed)
php artisan ringcode:seed
# Equivalente:
php artisan db:seed --class="RingCode\\Database\\Seeders\\RingCodeSeeder" --force

# Cachés de producción
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Diagnóstico de rutas y scheduler
php artisan route:list --path=ringcode
php artisan route:list --path=api/v1
php artisan route:list --path=broadcasting/auth
php artisan schedule:list
```

### Scripts operativos migrados

```text
packages/ringcode/scripts/install-ringcode.sh
packages/ringcode/scripts/ringcode-install.conf.example
packages/ringcode/scripts/modules/ringcode.sh
packages/ringcode/scripts/enable-https-selfsigned.sh
packages/ringcode/scripts/apply-cloudflare-tunnel.sh
packages/ringcode/scripts/guardia-inmutabilidad.sh
```

> Ver detalles completos de despliegue y operación en [packages/ringcode/README.md](../packages/ringcode/README.md).

---

## 6. Protocolo de Sincronización con Mañutí

```bash
cd /var/www/RingCode

# 1. Traer actualizaciones de Mañutí a framework-base
git fetch upstream
git checkout framework-base
git merge --ff-only upstream/main

# 2. Integrar en la rama de trabajo de RingCode
git checkout inmutabilidad   # (o main cuando sea fusionada)
git merge framework-base

# 3. Validar dependencias, frontera de inmutabilidad y pruebas
composer install
bash packages/ringcode/scripts/guardia-inmutabilidad.sh framework-base local
php vendor/bin/phpstan analyse -c packages/ringcode/phpstan.neon --memory-limit=1G --no-progress
php vendor/bin/phpunit -c packages/ringcode/phpunit.xml --no-coverage
php vendor/bin/phpunit --no-coverage
```
