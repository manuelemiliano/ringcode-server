# Automatización Docker de Mañutí v13 (PHP 8.5 / Laravel 13)

Script autónomo para levantar el stack completo de **Mañutí** con Docker Compose: balanceador Nginx, N réplicas PHP 8.5-FPM, Reverb, Horizon, MariaDB, Redis, MongoDB (opcional) y MinIO con inicialización automática de bucket y políticas.

## Requisito de infraestructura: usar una VM

**Este stack debe desplegarse en una Máquina Virtual (VM KVM/QEMU) con Ubuntu 24.04 / 26.04.1.**

- Una VM dedicada proporciona kernel propio, AppArmor nativo sin excepciones y soporte completo de `overlay2`/volúmenes.
- Si el repositorio oficial de Docker aún no publica paquetes para el codename de Ubuntu 26.04 (`resolute`), el script hace fallback automático a `docker.io` + `docker-compose-v2`.

## Arquitectura y mapa de comunicaciones

```mermaid
flowchart TB
    CLIENT["Cliente / Navegador"]

    subgraph HOST["VM Ubuntu 24.04 / 26.04.1 (Docker Host)"]
        subgraph FRONT["Red: frontend_net (bridge)"]
            LB["lb (nginx:alpine) :80"]
        end

        subgraph HYBRID["Capa de Aplicación (frontend_net + backend_net)"]
            WEB1["web01 (php:8.5-fpm) :9000"]
            WEB2["web02 (php:8.5-fpm) :9000"]
            WEB3["web03 (php:8.5-fpm) :9000"]
            REVERB["reverb (WebSockets) :8080"]
        end

        subgraph BACK["Red: backend_net (bridge)"]
            WORKER["worker (Horizon) - colas Redis"]
            MARIA[("mariadb:11.4 :3306")]
            REDIS[("redis:7-alpine :6379")]
            MONGO[("mongo:8 (opcional) :27017")]
            MINIO[("minio (S3) :9000 / Consola :9001")]
            MINIO_INIT["minio-init (mc) - one-shot"]
        end
    end

    %% Tráfico externo
    CLIENT -->|"HTTP / WS :80"| LB
    CLIENT -->|"S3 público :9000 / Consola :9001"| MINIO

    %% Balanceo desde Nginx
    LB -->|"FastCGI :9000 (least_conn)"| WEB1
    LB -->|"FastCGI :9000 (least_conn)"| WEB2
    LB -->|"FastCGI :9000 (least_conn)"| WEB3
    LB -->|"Proxy /app y /apps (:8080)"| REVERB

    %% Comunicación App -> Datos
    WEB1 & WEB2 & WEB3 -->|"SQL :3306"| MARIA
    WEB1 & WEB2 & WEB3 -->|"Sesiones / Caché / Colas :6379"| REDIS
    WEB1 & WEB2 & WEB3 -->|"Logs :27017"| MONGO
    WEB1 & WEB2 & WEB3 -->|"S3 :9000"| MINIO
    WEB1 & WEB2 & WEB3 -->|"Eventos :8080"| REVERB

    %% Reverb -> Datos
    REVERB -->|"Scaling / PubSub :6379"| REDIS
    REVERB -->|"SQL :3306"| MARIA

    %% Horizon -> Datos
    WORKER -->|"Colas :6379"| REDIS
    WORKER -->|"SQL / Backups :3306"| MARIA
    WORKER -->|"Logs :27017"| MONGO
    WORKER -->|"S3 / Backups :9000"| MINIO

    %% Inicialización de MinIO
    MINIO_INIT -->|"Crea bucket y políticas (:9000)"| MINIO
```

> **Aislamiento de red:** `lb` solo está en `frontend_net` (no alcanza `mariadb`, `redis`, `mongo` ni `minio` internamente). `worker` solo está en `backend_net` (no recibe tráfico HTTP externo). Los puertos `3306`, `6379` y `27017` permanecen cerrados al host por defecto (`EXPOSE_DATA_PORTS="false"`).

## Uso rápido (happy path)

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

### 3. Dry-run (solo generar archivos sin instalar Docker)
```bash
bash scripts/install-docker/deploy-docker.sh \
  --config scripts/install-docker/docker-install.conf.example \
  --dry-run
```

## Estructura generada en `STACK_DIR` (por defecto `/opt/manuti-docker`)

- `Dockerfile`: imagen PHP 8.5-FPM con Node.js 22, Composer, Graphviz/Python y extensiones requeridas (`pdo_mysql`, `pdo_sqlite`, `mbstring`, `exif`, `pcntl`, `sockets`, `bcmath`, `gd`, `zip`, `soap`, `intl`, `redis`, `mongodb`) y `mariadb-client`.
- `php/custom.ini`: `upload_max_filesize`, `post_max_size`, `memory_limit` y `date.timezone`.
- `nginx/default.conf`: balanceador `least_conn` con proxy WebSocket `/app` y `/apps` y caché de estáticos.
- `docker-compose.yml`: redes aisladas `frontend_net` y `backend_net`, volúmenes persistentes y `minio-init` (lectura pública solo en `avatars`, `branding` y `architecture`).
- `src/`: código de la aplicación y `.env` generado.

## Mantenimiento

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
