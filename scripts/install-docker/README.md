# Automatización Docker de Mañutí v13 (PHP 8.5 / Laravel 13)

Script autónomo para levantar el stack completo de **Mañutí** en Docker Compose (Load Balancer Nginx, N réplicas PHP 8.5-FPM, Reverb, Horizon, MariaDB, Redis, MongoDB opcional y MinIO + inicializador de bucket/políticas).

## ¿LXC basado en Ubuntu 26.04.1 o VM?

**Sí se puede ejecutar Docker dentro de un LXC en Ubuntu 26.04.1**, pero con condiciones importantes:

### Si usas LXC (ej. Proxmox)
En el **sehell del host Proxmox - no en el contenedor**, antes de correr este script debes habilitar asumiendo 112 como ID:

```bash
# 1. Habilitar nesting y keyctl en el contenedor
pct set 112 -features nesting=1,keyctl=1

# 1.1 confirmar
pct config 112 | grep features

# 2. En /etc/pve/lxc/<CTID>.conf (necesario si Docker falla por AppArmor)
echo "lxc.apparmor.profile: unconfined" >> /etc/pve/lxc/112.conf

# 2.1 verificacion
tail -n 5 /etc/pve/lxc/112.conf

# 3. Reiniciar el contenedor
pct reboot 112
```

> **Advertencia de seguridad:** `lxc.apparmor.profile: unconfined` reduce el aislamiento entre el LXC y el host. Además, si el repo oficial de Docker aún no publica paquetes para el codename de Ubuntu 26.04 (`resolute`), el script hace fallback automático a `docker.io` + `docker-compose-v2` de Ubuntu.

### ¿Cuándo usar VM en lugar de LXC?
- **Recomendación para producción:** una **VM (KVM/QEMU)** dedicada ofrece kernel propio, AppArmor nativo sin excepciones, mejor soporte de overlay2/volúmenes, actualizaciones de kernel independientes y cero fricción con actualizaciones de Proxmox.
- **LXC** es viable y muy eficiente en RAM/CPU para **laboratorio, staging o entornos controlados** donde tú administras el host Proxmox.

---

## Cambios aplicados respecto a la documentación antigua (`docs/03. Manuti Docker/`)

La documentación previa estaba pensada para Framedev v12 / PHP 8.3–8.4 y tenía varias desactualizaciones ya corregidas en este script:

| Área | Documentación antigua | Configuración actual (`deploy-docker.sh`) |
| :--- | :--- | :--- |
| **PHP** | `php:8.3` / `php:8.4-fpm` | **`php:8.5-fpm`** (alineado con `scripts/install/modules/php.sh`) |
| **Node.js** | Node 20 | **Node 22 LTS** (para Vite 7 / Tailwind 4) |
| **Extensiones PHP** | Duplicadas, faltaba `pdo_sqlite` / `intl` / `soap` en pasos | `pdo_mysql`, `pdo_sqlite`, `mbstring`, `exif`, `pcntl`, `sockets`, `bcmath`, `gd`, `zip`, `soap`, `intl` + PECL `redis` y `mongodb` |
| **Python / Graphviz** | `pip --break-system-packages`, sin fuentes | Paquetes apt `python3-pathspec`, `python3-graphviz`, `python3-pyparsing`, `graphviz`, `fonts-liberation`, `fontconfig`, `fc-cache -f && dot -c` |
| **Composer** | Ejecutaba scripts post-install (`sudo apt` fallaba en container) | `composer install --no-scripts && php artisan package:discover --ansi` |
| **Database Backup** | Sin binarios cliente | Incluye `mariadb-client` (`mysqldump`/`mysql`) y variables `DATABASE_BACKUP_*` en `.env` |
| **Variables MongoDB** | `MONGO_DB_HOST` (incorrecta) | `DB_MONGO_CONNECTION=mongodb`, `MONGODB_DSN`, `DB_MONGO_HOST=mongo`, `DB_MONGO_PORT`, `DB_MONGO_DATABASE`, `DB_MONGO_USERNAME`, `DB_MONGO_PASSWORD`, `DB_MONGO_AUTH_DATABASE` |
| **Variables Reverb / Vite** | Solo `/app/` en Nginx, sin `scaling` | Proxy Nginx para **`/app` y `/apps`**, `REVERB_SCALING_ENABLED=true`, `REVERB_SCALING_DRIVER=redis`, `VITE_REVERB_HOST/PORT/SCHEME` |
| **Redis** | Sin `--requirepass` por defecto | Aplica `--requirepass` cuando `REDIS_PASSWORD` no está vacío |
| **MinIO** | `minio/minio` sin tag, solo `avatars` y `architecture` | Tags fijos configurables + contenedor `minio-init` que crea el bucket y aplica `download` solo en `avatars`, `branding` y `architecture` (deja `database-backups` privado) |
| **Seguridad de red** | Puertos de BD/Redis/Mongo expuestos siempre | `EXPOSE_DATA_PORTS="false"` por defecto; solo `lb` y `minio` se exponen |

---

## Estructura generada en `STACK_DIR` (por defecto `/opt/manuti-docker`)

- `Dockerfile`: imagen única PHP 8.5-FPM reutilizada por `web01..webNN`, `reverb` y `worker` (Horizon).
- `php/custom.ini`: `upload_max_filesize`, `post_max_size`, `memory_limit`, `date.timezone`.
- `nginx/default.conf`: balanceador `least_conn` con proxy WebSocket `/app` y `/apps` y caché de estáticos.
- `docker-compose.yml`: redes aisladas `frontend_net` y `backend_net` + volúmenes persistentes.
- `src/`: código de la aplicación y `.env` generado.

---

## Uso

### 1. Modo interactivo
```bash
sudo bash scripts/install-docker/deploy-docker.sh
```

### 2. Modo desatendido
```bash
cp scripts/install-docker/docker-install.conf.example scripts/install-docker/docker-install.conf
# Edita docker-install.conf con tus valores
sudo bash scripts/install-docker/deploy-docker.sh \
  --config scripts/install-docker/docker-install.conf \
  --non-interactive
```

### 3. Dry-run (solo generar archivos para revisar, sin instalar Docker)
```bash
bash scripts/install-docker/deploy-docker.sh \
  --config scripts/install-docker/docker-install.conf.example \
  --dry-run
```

---

## Comandos útiles de mantenimiento

```bash
cd /opt/manuti-docker

# Ver estado y logs
docker compose ps
docker compose logs -f lb reverb worker

# Reconstruir imagen PHP 8.5
docker compose --profile build-only build app-build
docker compose up -d --force-recreate

# Reiniciar Horizon tras actualizar código/Jobs
docker compose exec -u www-data web01 php artisan horizon:terminate

# Recompilar assets frontend
docker compose exec -u www-data web01 npm run build
docker compose exec -u www-data web01 php artisan optimize:clear
```

## Logs
- Instalación real: `/var/log/manuti-docker-install-YYYYMMDD-HHMMSS.log`
- Dry-run: `scripts/install-docker/logs/dry-run-YYYYMMDD-HHMMSS/`
