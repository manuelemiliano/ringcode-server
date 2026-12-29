# Automatización de Despliegue de Mañutí v13 desde GHCR (`ghcr.io`)

Script autónomo para instalar y levantar el stack completo de **Mañutí v13 (PHP 8.5 / Laravel 13)** en un servidor **Ubuntu limpio** a partir de las imágenes precompiladas publicadas en GitHub Container Registry (`ghcr.io/activemediacdmx/manuti` y `ghcr.io/activemediacdmx/manuti-minio`), vinculadas al repositorio `https://github.com/activemediacdmx/Manuti-docker`.

A diferencia de `scripts/install-docker/`, este instalador **no clona el código fuente, no ejecuta `composer install` y no compila Vite/npm en el servidor destino**: descarga directamente las imágenes self-contained listas para producción.

## Requisito de infraestructura: usar una VM

**Este stack debe desplegarse en una Máquina Virtual (VM KVM/QEMU) con Ubuntu 24.04 / 26.04.1.**

- Una VM dedicada proporciona kernel propio, AppArmor nativo sin excepciones y soporte completo de `overlay2`/volúmenes.
- Si el repositorio oficial de Docker aún no publica paquetes para el codename de Ubuntu 26.04 (`resolute`), el script hace fallback automático a `docker.io` + `docker-compose-v2`.

## Imágenes utilizadas

| Servicio | Imagen | Origen |
| :--- | :--- | :--- |
| `web01..webNN`, `reverb`, `worker` | `ghcr.io/activemediacdmx/manuti:v13.00.00` (o `:latest`) | GitHub Container Registry |
| `minio`, `minio-init` | `ghcr.io/activemediacdmx/manuti-minio:2025-09-07` | GitHub Container Registry |
| `lb` | `nginx:alpine` | Docker Hub |
| `mariadb` | `mariadb:11.4` | Docker Hub |
| `redis` | `redis:7-alpine` | Docker Hub |
| `mongo` (opcional) | `mongo:8` | Docker Hub |

## Arquitectura y mapa de comunicaciones

```mermaid
flowchart TB
    GHCR["GitHub Container Registry (ghcr.io)<br/>manuti:v13.00.00 & manuti-minio"]
    CLIENT["Cliente / Navegador"]

    subgraph HOST["VM Ubuntu 24.04 / 26.04.1 (Docker Host)"]
        subgraph FRONT["Red: frontend_net (bridge)"]
            LB["lb (nginx:alpine) :80<br/>healthcheck /up"]
        end

        subgraph HYBRID["Capa de Aplicación (frontend_net + backend_net)"]
            WEB1["web01 (manuti:v13.00.00)<br/>SYNC_PUBLIC_ASSETS=true :9000"]
            WEB2["web02 (manuti:v13.00.00) :9000"]
            WEB3["web03 (manuti:v13.00.00) :9000"]
            REVERB["reverb (WebSockets) :8080"]
        end

        subgraph BACK["Red: backend_net (bridge)"]
            WORKER["worker (Horizon) - colas Redis"]
            MARIA[("mariadb:11.4 :3306")]
            REDIS[("redis:7-alpine :6379")]
            MONGO[("mongo:8 (opcional) :27017")]
            MINIO[("manuti-minio (S3) :9000 / :9001")]
            MINIO_INIT["minio-init (mc) - one-shot"]
        end

        VOL_ASSETS[("Volumen assets_data<br/>/var/www/html/public")]
        VOL_STORAGE[("Volumen app_storage<br/>/var/www/html/storage")]
    end

    GHCR -.->|"docker compose pull"| WEB1 & MINIO
    CLIENT -->|"HTTP / WS :80"| LB
    CLIENT -->|"S3 público :9000 / Consola :9001"| MINIO

    WEB1 -->|"Sincroniza assets (rw)"| VOL_ASSETS
    LB & WEB2 & WEB3 & REVERB & WORKER -->|"Lee estáticos (ro)"| VOL_ASSETS
    WEB1 & WEB2 & WEB3 & REVERB & WORKER -->|"Logs / temporales (rw)"| VOL_STORAGE

    LB -->|"FastCGI :9000 (least_conn)"| WEB1 & WEB2 & WEB3
    LB -->|"Proxy /app y /apps (:8080)"| REVERB

    WEB1 & WEB2 & WEB3 -->|"SQL / Redis / Mongo / S3"| MARIA & REDIS & MONGO & MINIO
    REVERB -->|"PubSub / SQL"| REDIS & MARIA
    WORKER -->|"Colas / SQL / Mongo / Backups S3"| REDIS & MARIA & MONGO & MINIO
    MINIO_INIT -->|"Crea bucket y políticas (:9000)"| MINIO
```

> **Aislamiento de red:** `lb` solo pertenece a `frontend_net`. `worker` solo pertenece a `backend_net`. Los puertos `3306`, `6379` y `27017` permanecen cerrados al host por defecto (`EXPOSE_DATA_PORTS="false"`).

## Uso rápido (happy path)

### 1. Modo interactivo
```bash
sudo bash scripts/install-ghrc/deploy-ghrc.sh
```

### 2. Modo desatendido
```bash
cp scripts/install-ghrc/ghrc-install.conf.example scripts/install-ghrc/ghrc-install.conf
# Edita ghrc-install.conf (SERVER_IP, APP_URL y credenciales GHCR si los paquetes son privados)
sudo bash scripts/install-ghrc/deploy-ghrc.sh \
  --config scripts/install-ghrc/ghrc-install.conf \
  --non-interactive
```

### 3. Dry-run (solo generar archivos sin instalar ni tocar Docker)
```bash
bash scripts/install-ghrc/deploy-ghrc.sh \
  --config scripts/install-ghrc/ghrc-install.conf.example \
  --dry-run
```

## Autenticación con GHCR (paquetes privados vs públicos)

- Si los paquetes en `ghcr.io/activemediacdmx/` son **públicos**, deja `GHCR_AUTH_REQUIRED="false"` (valor por defecto).
- Si son **privados**, configura `GHCR_AUTH_REQUIRED="true"`, `GHCR_USERNAME="<usuario>"` y `GHCR_TOKEN="<PAT con read:packages>"` en `ghrc-install.conf` (o ingrésalos durante el asistente interactivo).

## Estructura generada en `STACK_DIR` (por defecto `/opt/manuti-docker`)

- `docker-compose.yml`: stack completo con healthchecks, `depends_on: service_healthy`, volúmenes `assets_data`, `app_storage`, `mariadb_data`, `redis_data`, `mongo_data`, `minio_data` y `minio-init`.
- `.env` (permisos `600`): variables de infraestructura, tags de imágenes y contraseñas de servicios de datos.
- `.env.app` (permisos `640`, `1000:1000`): archivo `.env` de Laravel montado en modo solo lectura (`/var/www/html/.env:ro`) con `APP_KEY` y secretos generados automáticamente.
- `nginx/default.conf`: balanceador `least_conn`, caché de estáticos y proxy WebSocket `/app` y `/apps` hacia Reverb.
- `upgrade.sh`: script listo para actualizar el stack a un nuevo tag publicado en `ghcr.io`.

## Actualización y mantenimiento

```bash
cd /opt/manuti-docker

# Actualizar a una nueva versión publicada en ghcr.io (sincroniza assets y corre migraciones)
sudo ./upgrade.sh v13.00.01

# Ver estado y logs
docker compose ps
docker compose logs -f lb web01 reverb worker

# Reiniciar Horizon o Reverb tras editar .env.app
docker compose exec -T -u www-data web01 php artisan optimize:clear
docker compose restart reverb worker
```

## Logs
- Instalación real: `/var/log/manuti-ghrc-install-YYYYMMDD-HHMMSS.log`
- Dry-run: `scripts/install-ghrc/logs/dry-run-YYYYMMDD-HHMMSS/`
