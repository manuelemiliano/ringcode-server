#!/usr/bin/env bash
# =============================================================================
# Mañutí v13 - Automatización de Despliegue con Docker (PHP 8.5 / Laravel 13)
# Compatible con Ubuntu 24.04 / 26.04.1 (requiere VM KVM/QEMU; no se soporta LXC)
#
# Uso:
#   sudo bash scripts/install-docker/deploy-docker.sh
#   sudo bash scripts/install-docker/deploy-docker.sh --config scripts/install-docker/docker-install.conf
#   sudo bash scripts/install-docker/deploy-docker.sh --config scripts/install-docker/docker-install.conf --non-interactive
#   bash scripts/install-docker/deploy-docker.sh --config scripts/install-docker/docker-install.conf --dry-run
# =============================================================================

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

# Reutilizar helpers de logging y .env de scripts/install si existen
C_RESET='\033[0m'
C_BOLD='\033[1m'
C_BLUE='\033[1;34m'
C_GREEN='\033[1;32m'
C_YELLOW='\033[1;33m'
C_RED='\033[1;31m'

LOG_FILE=""
CONFIG_FILE=""
NON_INTERACTIVE="false"
DRY_RUN="false"
SAVE_CONFIG_PATH="${SCRIPT_DIR}/docker-install.conf"
IS_LXC="false"
OS_CODENAME="noble"
OS_PRETTY="Ubuntu"

log_section() { printf '\n%b==> %s%b\n' "$C_BLUE" "$*" "$C_RESET"; }
log_info()    { printf '%b[INFO]%b %s\n' "$C_BLUE" "$C_RESET" "$*"; }
log_ok()      { printf '%b[OK]%b   %s\n' "$C_GREEN" "$C_RESET" "$*"; }
log_warn()    { printf '%b[WARN]%b %s\n' "$C_YELLOW" "$C_RESET" "$*"; }
log_error()   { printf '%b[ERR]%b  %s\n' "$C_RED" "$C_RESET" "$*" >&2; }
die()         { log_error "$*"; exit 1; }

trap 'log_error "Error en línea $LINENO del comando: $BASH_COMMAND"' ERR

rand_secret() {
    local len="${1:-24}"
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 "$((len * 2))" | tr -dc 'A-Za-z0-9' | head -c "$len"
    else
        head -c 64 /dev/urandom | tr -dc 'A-Za-z0-9' | head -c "$len"
    fi
}

env_quote() {
    local v="$1"
    v="${v//\\/\\\\}"
    v="${v//\"/\\\"}"
    printf '"%s"' "$v"
}

set_env_var() {
    local file="$1" key="$2" value="$3"
    python3 - "$file" "$key" "$value" <<'PYEOF'
import sys, re

path, key, value = sys.argv[1], sys.argv[2], sys.argv[3]
with open(path, 'r', encoding='utf-8') as f:
    content = f.read()

pattern = re.compile(rf'^{re.escape(key)}=.*$', re.MULTILINE)
replacement = f'{key}={value}'
if pattern.search(content):
    content = pattern.sub(lambda _: replacement, content)
else:
    if content and not content.endswith('\n'):
        content += '\n'
    content += replacement + '\n'

with open(path, 'w', encoding='utf-8') as f:
    f.write(content)
PYEOF
}

detect_os_and_virt() {
    if [[ -f /etc/os-release ]]; then
        # shellcheck source=/dev/null
        source /etc/os-release
        OS_CODENAME="${VERSION_CODENAME:-noble}"
        OS_PRETTY="${PRETTY_NAME:-Ubuntu}"
    fi

    if command -v systemd-detect-virt >/dev/null 2>&1; then
        local virt
        virt="$(systemd-detect-virt --container 2>/dev/null || true)"
        [[ "$virt" == "lxc" || "$virt" == "lxc-libvirt" ]] && IS_LXC="true"
    fi
    if [[ "$IS_LXC" != "true" && -r /proc/1/environ ]]; then
        tr '\0' '\n' < /proc/1/environ 2>/dev/null | grep -q '^container=lxc' && IS_LXC="true" || true
    fi

    log_info "Sistema detectado: ${OS_PRETTY} (${OS_CODENAME})"
    if [[ "$IS_LXC" == "true" ]]; then
        log_warn "Se detectó ejecución dentro de un contenedor LXC."
        log_warn "Este stack requiere una Máquina Virtual (VM KVM/QEMU) dedicada."
        log_warn "Docker dentro de LXC suele fallar por restricciones de AppArmor (/sys/kernel/security/apparmor/profiles)."
    fi
}

detect_primary_ip() {
    local ip=""
    if command -v hostname >/dev/null 2>&1; then
        ip="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
    fi
    printf '%s' "${ip:-127.0.0.1}"
}

set_defaults() {
    local default_ip
    default_ip="$(detect_primary_ip)"

    STACK_DIR="${STACK_DIR:-/opt/manuti-docker}"
    DOCKER_PROJECT_NAME="${DOCKER_PROJECT_NAME:-manuti}"

    APP_IMAGE_NAME="${APP_IMAGE_NAME:-manuti-app}"
    APP_IMAGE_TAG="${APP_IMAGE_TAG:-8.5-v13}"
    PHP_VERSION="${PHP_VERSION:-8.5}"
    NODE_VERSION_MAJOR="${NODE_VERSION_MAJOR:-22}"

    SOURCE_MODE="${SOURCE_MODE:-clone}"
    LOCAL_APP_DIR="${LOCAL_APP_DIR:-$REPO_ROOT}"
    APP_REPO_URL="${APP_REPO_URL:-https://github.com/activemediacdmx/manuti.git}"
    APP_BRANCH="${APP_BRANCH:-main}"
    APP_REPO_PRIVATE="${APP_REPO_PRIVATE:-false}"
    APP_REPO_PAT="${APP_REPO_PAT:-}"

    SERVER_IP="${SERVER_IP:-$default_ip}"
    APP_NAME="${APP_NAME:-Mañutí v13}"
    APP_ENV="${APP_ENV:-production}"
    APP_DEBUG="${APP_DEBUG:-false}"
    APP_URL="${APP_URL:-http://${SERVER_IP}}"
    APP_TIMEZONE="${APP_TIMEZONE:-America/Mexico_City}"
    APP_KEY="${APP_KEY:-}"
    TRUST_PROXIES="${TRUST_PROXIES:-*}"

    UPLOAD_MAX_FILESIZE="${UPLOAD_MAX_FILESIZE:-10M}"
    POST_MAX_SIZE="${POST_MAX_SIZE:-12M}"
    CLIENT_MAX_BODY_SIZE="${CLIENT_MAX_BODY_SIZE:-16M}"

    HTTP_PORT="${HTTP_PORT:-80}"
    WEB_REPLICAS="${WEB_REPLICAS:-3}"
    EXPOSE_DATA_PORTS="${EXPOSE_DATA_PORTS:-false}"

    MARIADB_IMAGE="${MARIADB_IMAGE:-mariadb:11.4}"
    DB_DATABASE="${DB_DATABASE:-framedev_db}"
    DB_USERNAME="${DB_USERNAME:-framedev_user}"
    DB_PASSWORD="${DB_PASSWORD:-$(rand_secret 20)}"
    DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-$(rand_secret 24)}"
    DB_HOST_PORT="${DB_HOST_PORT:-3306}"

    REDIS_IMAGE="${REDIS_IMAGE:-redis:7-alpine}"
    REDIS_PASSWORD="${REDIS_PASSWORD:-$(rand_secret 20)}"
    REDIS_HOST_PORT="${REDIS_HOST_PORT:-6379}"

    ENABLE_MONGO="${ENABLE_MONGO:-true}"
    MONGO_IMAGE="${MONGO_IMAGE:-mongo:8}"
    MONGO_DATABASE="${MONGO_DATABASE:-framedev_logs}"
    MONGO_AUTH_ENABLED="${MONGO_AUTH_ENABLED:-true}"
    MONGO_USERNAME="${MONGO_USERNAME:-manuti_mongo}"
    MONGO_PASSWORD="${MONGO_PASSWORD:-$(rand_secret 20)}"
    MONGO_HOST_PORT="${MONGO_HOST_PORT:-27017}"

    MINIO_IMAGE="${MINIO_IMAGE:-manuti-minio:2025-09-07}"
    MINIO_MC_IMAGE="${MINIO_MC_IMAGE:-manuti-minio:2025-09-07}"
    MINIO_ROOT_USER="${MINIO_ROOT_USER:-minioadmin}"
    MINIO_ROOT_PASSWORD="${MINIO_ROOT_PASSWORD:-$(rand_secret 24)}"
    MINIO_BUCKET="${MINIO_BUCKET:-framedev-bucket}"
    MINIO_PORT="${MINIO_PORT:-9000}"
    MINIO_CONSOLE_PORT="${MINIO_CONSOLE_PORT:-9001}"
    MINIO_PUBLIC_URL="${MINIO_PUBLIC_URL:-http://${SERVER_IP}:${MINIO_PORT}/${MINIO_BUCKET}}"

    REVERB_APP_ID="${REVERB_APP_ID:-148200}"
    REVERB_APP_KEY="${REVERB_APP_KEY:-$(rand_secret 20)}"
    REVERB_APP_SECRET="${REVERB_APP_SECRET:-$(rand_secret 32)}"
    REVERB_PORT="${REVERB_PORT:-8080}"
    VITE_REVERB_HOST="${VITE_REVERB_HOST:-$SERVER_IP}"
    VITE_REVERB_PORT="${VITE_REVERB_PORT:-$HTTP_PORT}"
    VITE_REVERB_SCHEME="${VITE_REVERB_SCHEME:-http}"

    MAIL_MAILER="${MAIL_MAILER:-smtp}"
    MAIL_HOST="${MAIL_HOST:-sandbox.smtp.mailtrap.io}"
    MAIL_PORT="${MAIL_PORT:-2525}"
    MAIL_USERNAME="${MAIL_USERNAME:-}"
    MAIL_PASSWORD="${MAIL_PASSWORD:-}"
    MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-no-reply@framedev.com}"

    RUN_MIGRATIONS="${RUN_MIGRATIONS:-true}"
    RUN_SEEDER="${RUN_SEEDER:-true}"
    RUN_NPM_BUILD="${RUN_NPM_BUILD:-true}"
    BACKUP_PREFLIGHT_TEMP_DATABASE="${BACKUP_PREFLIGHT_TEMP_DATABASE:-false}"

    AUTH_MODE="${AUTH_MODE:-local}"
}

ask_input() {
    local var_name="$1" prompt="$2" default_val="${3:-}" reply=""
    if [[ -n "$default_val" ]]; then
        read -r -p "${prompt} [${default_val}]: " reply
        reply="${reply:-$default_val}"
    else
        read -r -p "${prompt}: " reply
    fi
    printf -v "$var_name" '%s' "$reply"
}

ask_yes_no() {
    local var_name="$1" prompt="$2" default_yn="${3:-y}" reply=""
    local hint="[S/n]"
    [[ "$default_yn" == "n" ]] && hint="[s/N]"
    read -r -p "${prompt} ${hint}: " reply
    reply="${reply:-$default_yn}"
    case "${reply,,}" in
        s|si|sí|y|yes) printf -v "$var_name" 'true' ;;
        *)             printf -v "$var_name" 'false' ;;
    esac
}

collect_configuration() {
    log_section "Asistente de configuración Docker para Mañutí v13 (PHP ${PHP_VERSION})"
    ask_input STACK_DIR "Directorio del stack Docker" "$STACK_DIR"
    ask_input DOCKER_PROJECT_NAME "Nombre del proyecto Docker Compose" "$DOCKER_PROJECT_NAME"
    ask_input SERVER_IP "IP o dominio público del servidor" "$SERVER_IP"
    APP_URL="http://${SERVER_IP}"
    [[ "$HTTP_PORT" != "80" ]] && APP_URL="http://${SERVER_IP}:${HTTP_PORT}"
    ask_input APP_URL "APP_URL" "$APP_URL"
    ask_input HTTP_PORT "Puerto HTTP público del Load Balancer Nginx" "$HTTP_PORT"
    ask_input WEB_REPLICAS "Número de réplicas PHP-FPM (web01..webNN)" "$WEB_REPLICAS"
    ask_input PHP_VERSION "Versión de PHP para la imagen Docker" "$PHP_VERSION"
    ask_input NODE_VERSION_MAJOR "Versión mayor de Node.js para Vite" "$NODE_VERSION_MAJOR"
    ask_input APP_ENV "Entorno Laravel (production/local)" "$APP_ENV"
    ask_yes_no APP_DEBUG "¿Activar APP_DEBUG?" "$([[ "$APP_ENV" == "local" ]] && echo y || echo n)"
    ask_input SOURCE_MODE "Origen del código ('clone' para Git o 'local' para copiar ruta local)" "$SOURCE_MODE"
    if [[ "$SOURCE_MODE" == "clone" ]]; then
        ask_input APP_REPO_URL "URL del repositorio Git" "$APP_REPO_URL"
        ask_input APP_BRANCH "Rama Git" "$APP_BRANCH"
        ask_yes_no APP_REPO_PRIVATE "¿El repositorio es privado (usar PAT)?" "n"
        if [[ "$APP_REPO_PRIVATE" == "true" ]]; then
            read -r -s -p "GitHub PAT: " APP_REPO_PAT
            echo
        fi
    else
        ask_input LOCAL_APP_DIR "Ruta local del proyecto Mañutí" "$LOCAL_APP_DIR"
    fi
    ask_yes_no ENABLE_MONGO "¿Levantar contenedor MongoDB?" "y"
    ask_yes_no EXPOSE_DATA_PORTS "¿Exponer puertos de BD/Redis/Mongo al host (solo desarrollo)?" "n"
    ask_yes_no RUN_MIGRATIONS "¿Ejecutar migraciones al levantar el stack?" "y"
    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        ask_yes_no RUN_SEEDER "¿Ejecutar seeders (--seed)?" "y"
    else
        RUN_SEEDER="false"
    fi

    MINIO_PUBLIC_URL="http://${SERVER_IP}:${MINIO_PORT}/${MINIO_BUCKET}"
    VITE_REVERB_HOST="$SERVER_IP"
    VITE_REVERB_PORT="$HTTP_PORT"
}

save_config_file() {
    local out="$1"
    (
        umask 077
        cat > "$out" <<EOF
# Generado automáticamente por deploy-docker.sh el $(date -Iseconds)
STACK_DIR=$(printf '%q' "$STACK_DIR")
DOCKER_PROJECT_NAME=$(printf '%q' "$DOCKER_PROJECT_NAME")
APP_IMAGE_NAME=$(printf '%q' "$APP_IMAGE_NAME")
APP_IMAGE_TAG=$(printf '%q' "$APP_IMAGE_TAG")
PHP_VERSION=$(printf '%q' "$PHP_VERSION")
NODE_VERSION_MAJOR=$(printf '%q' "$NODE_VERSION_MAJOR")
SOURCE_MODE=$(printf '%q' "$SOURCE_MODE")
LOCAL_APP_DIR=$(printf '%q' "$LOCAL_APP_DIR")
APP_REPO_URL=$(printf '%q' "$APP_REPO_URL")
APP_BRANCH=$(printf '%q' "$APP_BRANCH")
APP_REPO_PRIVATE=$(printf '%q' "$APP_REPO_PRIVATE")
APP_REPO_PAT=$(printf '%q' "$APP_REPO_PAT")
SERVER_IP=$(printf '%q' "$SERVER_IP")
APP_NAME=$(printf '%q' "$APP_NAME")
APP_ENV=$(printf '%q' "$APP_ENV")
APP_DEBUG=$(printf '%q' "$APP_DEBUG")
APP_URL=$(printf '%q' "$APP_URL")
APP_TIMEZONE=$(printf '%q' "$APP_TIMEZONE")
APP_KEY=$(printf '%q' "$APP_KEY")
TRUST_PROXIES=$(printf '%q' "$TRUST_PROXIES")
UPLOAD_MAX_FILESIZE=$(printf '%q' "$UPLOAD_MAX_FILESIZE")
POST_MAX_SIZE=$(printf '%q' "$POST_MAX_SIZE")
CLIENT_MAX_BODY_SIZE=$(printf '%q' "$CLIENT_MAX_BODY_SIZE")
HTTP_PORT=$(printf '%q' "$HTTP_PORT")
WEB_REPLICAS=$(printf '%q' "$WEB_REPLICAS")
EXPOSE_DATA_PORTS=$(printf '%q' "$EXPOSE_DATA_PORTS")
MARIADB_IMAGE=$(printf '%q' "$MARIADB_IMAGE")
DB_DATABASE=$(printf '%q' "$DB_DATABASE")
DB_USERNAME=$(printf '%q' "$DB_USERNAME")
DB_PASSWORD=$(printf '%q' "$DB_PASSWORD")
DB_ROOT_PASSWORD=$(printf '%q' "$DB_ROOT_PASSWORD")
DB_HOST_PORT=$(printf '%q' "$DB_HOST_PORT")
REDIS_IMAGE=$(printf '%q' "$REDIS_IMAGE")
REDIS_PASSWORD=$(printf '%q' "$REDIS_PASSWORD")
REDIS_HOST_PORT=$(printf '%q' "$REDIS_HOST_PORT")
ENABLE_MONGO=$(printf '%q' "$ENABLE_MONGO")
MONGO_IMAGE=$(printf '%q' "$MONGO_IMAGE")
MONGO_DATABASE=$(printf '%q' "$MONGO_DATABASE")
MONGO_AUTH_ENABLED=$(printf '%q' "$MONGO_AUTH_ENABLED")
MONGO_USERNAME=$(printf '%q' "$MONGO_USERNAME")
MONGO_PASSWORD=$(printf '%q' "$MONGO_PASSWORD")
MONGO_HOST_PORT=$(printf '%q' "$MONGO_HOST_PORT")
MINIO_IMAGE=$(printf '%q' "$MINIO_IMAGE")
MINIO_MC_IMAGE=$(printf '%q' "$MINIO_MC_IMAGE")
MINIO_ROOT_USER=$(printf '%q' "$MINIO_ROOT_USER")
MINIO_ROOT_PASSWORD=$(printf '%q' "$MINIO_ROOT_PASSWORD")
MINIO_BUCKET=$(printf '%q' "$MINIO_BUCKET")
MINIO_PORT=$(printf '%q' "$MINIO_PORT")
MINIO_CONSOLE_PORT=$(printf '%q' "$MINIO_CONSOLE_PORT")
MINIO_PUBLIC_URL=$(printf '%q' "$MINIO_PUBLIC_URL")
REVERB_APP_ID=$(printf '%q' "$REVERB_APP_ID")
REVERB_APP_KEY=$(printf '%q' "$REVERB_APP_KEY")
REVERB_APP_SECRET=$(printf '%q' "$REVERB_APP_SECRET")
REVERB_PORT=$(printf '%q' "$REVERB_PORT")
VITE_REVERB_HOST=$(printf '%q' "$VITE_REVERB_HOST")
VITE_REVERB_PORT=$(printf '%q' "$VITE_REVERB_PORT")
VITE_REVERB_SCHEME=$(printf '%q' "$VITE_REVERB_SCHEME")
MAIL_MAILER=$(printf '%q' "$MAIL_MAILER")
MAIL_HOST=$(printf '%q' "$MAIL_HOST")
MAIL_PORT=$(printf '%q' "$MAIL_PORT")
MAIL_USERNAME=$(printf '%q' "$MAIL_USERNAME")
MAIL_PASSWORD=$(printf '%q' "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(printf '%q' "$MAIL_FROM_ADDRESS")
RUN_MIGRATIONS=$(printf '%q' "$RUN_MIGRATIONS")
RUN_SEEDER=$(printf '%q' "$RUN_SEEDER")
RUN_NPM_BUILD=$(printf '%q' "$RUN_NPM_BUILD")
BACKUP_PREFLIGHT_TEMP_DATABASE=$(printf '%q' "$BACKUP_PREFLIGHT_TEMP_DATABASE")
AUTH_MODE=$(printf '%q' "$AUTH_MODE")
EOF
    )
    chmod 600 "$out"
    log_ok "Configuración guardada en ${out} (permisos 600)."
}

print_summary() {
    log_section "Resumen de despliegue Docker"
    cat <<EOF
  Stack dir:          ${STACK_DIR}
  Proyecto Compose:   ${DOCKER_PROJECT_NAME}
  Imagen PHP:         ${APP_IMAGE_NAME}:${APP_IMAGE_TAG} (PHP ${PHP_VERSION}-FPM + Node ${NODE_VERSION_MAJOR})
  URL pública:        ${APP_URL} (puerto HTTP host: ${HTTP_PORT})
  Réplicas web:       ${WEB_REPLICAS}
  Origen código:      ${SOURCE_MODE} ($([[ "$SOURCE_MODE" == "clone" ]] && echo "${APP_REPO_URL}#${APP_BRANCH}" || echo "$LOCAL_APP_DIR"))
  MariaDB:            ${MARIADB_IMAGE} (BD: ${DB_DATABASE}, usuario: ${DB_USERNAME})
  Redis:              ${REDIS_IMAGE} (auth: $([[ -n "$REDIS_PASSWORD" ]] && echo sí || echo no))
  MongoDB:            $([[ "$ENABLE_MONGO" == "true" ]] && echo "${MONGO_IMAGE} (BD: ${MONGO_DATABASE}, auth: ${MONGO_AUTH_ENABLED})" || echo "deshabilitado")
  MinIO:              ${MINIO_IMAGE} (bucket: ${MINIO_BUCKET}, URL pública: ${MINIO_PUBLIC_URL})
  Reverb WebSockets:  proxy /app y /apps -> reverb:${REVERB_PORT}
  Puertos datos host: ${EXPOSE_DATA_PORTS}
  Migraciones/Seed:   ${RUN_MIGRATIONS} / ${RUN_SEEDER}
  Límites carga:      upload=${UPLOAD_MAX_FILESIZE}, post=${POST_MAX_SIZE}, nginx=${CLIENT_MAX_BODY_SIZE}
  Entorno LXC:        ${IS_LXC}
EOF
}

ensure_host_dependencies() {
    local missing=()
    command -v git >/dev/null 2>&1 || missing+=(git)
    command -v python3 >/dev/null 2>&1 || missing+=(python3)
    command -v curl >/dev/null 2>&1 || missing+=(curl)
    command -v openssl >/dev/null 2>&1 || missing+=(openssl)
    [[ -f /etc/ssl/certs/ca-certificates.crt ]] || missing+=(ca-certificates)

    if (( ${#missing[@]} > 0 )); then
        log_section "Instalando dependencias base del host: ${missing[*]}"
        apt-get update -y
        DEBIAN_FRONTEND=noninteractive apt-get install -y "${missing[@]}" \
            || die "No se pudieron instalar las dependencias base: ${missing[*]}"
        log_ok "Dependencias base instaladas: ${missing[*]}"
    fi
}

install_docker_engine() {
    log_section "Verificando / instalando Docker Engine y Docker Compose"

    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        log_ok "Docker ya instalado: $(docker --version) | $(docker compose version --short)"
    else
        apt-get update -y
        DEBIAN_FRONTEND=noninteractive apt-get install -y ca-certificates curl gnupg python3

        install -m 0755 -d /etc/apt/keyrings
        curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
        chmod a+r /etc/apt/keyrings/docker.asc

        local arch
        arch="$(dpkg --print-architecture)"
        cat > /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: ${OS_CODENAME}
Components: stable
Signed-By: /etc/apt/keyrings/docker.asc
EOF

        if apt-get update -y && DEBIAN_FRONTEND=noninteractive apt-get install -y \
            docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin; then
            log_ok "Docker Engine instalado desde repositorio oficial (${OS_CODENAME})."
        else
            log_warn "El repo oficial de Docker falló para '${OS_CODENAME}'. Intentando paquetes nativos de Ubuntu (docker.io + docker-compose-v2)..."
            rm -f /etc/apt/sources.list.d/docker.sources
            apt-get update -y
            DEBIAN_FRONTEND=noninteractive apt-get install -y docker.io docker-compose-v2 \
                || die "No se pudo instalar Docker ni desde repo oficial ni desde Ubuntu."
        fi
    fi

    systemctl enable docker >/dev/null 2>&1 || true
    systemctl start docker >/dev/null 2>&1 || true

    # Prueba rápida de runtime (especialmente crítica en LXC)
    if ! docker info >/dev/null 2>&1; then
        if [[ "$IS_LXC" == "true" ]]; then
            die "Docker no pudo iniciar dentro del LXC. Verifica en el host Proxmox: nesting=1,keyctl=1 y AppArmor (lxc.apparmor.profile: unconfined)."
        fi
        die "El daemon de Docker no responde (revisa: journalctl -u docker)."
    fi

    # Agregar el usuario que invocó sudo al grupo docker (evita 'permission denied' en docker.sock)
    if [[ -n "${SUDO_USER:-}" && "$SUDO_USER" != "root" ]] && getent group docker >/dev/null 2>&1; then
        if ! id -nG "$SUDO_USER" | tr ' ' '\n' | grep -qx 'docker'; then
            usermod -aG docker "$SUDO_USER" || true
            log_info "Usuario '${SUDO_USER}' agregado al grupo 'docker' (requiere reconectar SSH o ejecutar 'newgrp docker')."
        fi
    fi

    log_ok "Docker activo: $(docker --version)"
    log_ok "Docker Compose: $(docker compose version)"
}

generate_dockerfile() {
    local target="$1"
    cat > "$target" <<EOF
FROM php:${PHP_VERSION}-fpm

# 1. Dependencias del sistema (build de extensiones PHP + Graphviz/Python + clientes Backup)
RUN apt-get update && apt-get install -y --no-install-recommends \\
    git \\
    curl \\
    ca-certificates \\
    zip \\
    unzip \\
    libpng-dev \\
    libjpeg62-turbo-dev \\
    libfreetype6-dev \\
    libonig-dev \\
    libxml2-dev \\
    libzip-dev \\
    libicu-dev \\
    libcurl4-openssl-dev \\
    libssl-dev \\
    libsqlite3-dev \\
    mariadb-client \\
    python3 \\
    python3-pip \\
    python3-pathspec \\
    python3-graphviz \\
    python3-pyparsing \\
    graphviz \\
    fonts-liberation \\
    fontconfig \\
    && apt-get clean \\
    && rm -rf /var/lib/apt/lists/*

# Regenerar caché de fuentes y plugins de Graphviz (no abortar si dot -c ya fue ejecutado por apt)
RUN fc-cache -f && (dot -c || true)

# 1b. Node.js ${NODE_VERSION_MAJOR} y npm oficiales (evita fallos de NodeSource/gnupg en Debian Trixie)
COPY --from=node:${NODE_VERSION_MAJOR}-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:${NODE_VERSION_MAJOR}-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \\
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \\
    && node -v && npm -v

# 2. Extensiones PHP nativas requeridas por Mañutí (Laravel 13 + Horizon + Reverb + SOAP + Backup)
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \\
    && docker-php-ext-install -j\$(nproc) \\
        pdo_mysql \\
        pdo_sqlite \\
        mbstring \\
        exif \\
        pcntl \\
        sockets \\
        bcmath \\
        gd \\
        zip \\
        soap \\
        intl

# 3. Extensiones PECL (Redis y MongoDB)
RUN pecl install redis mongodb \\
    && docker-php-ext-enable redis mongodb

# 4. Composer oficial
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 5. Usuario www-data alineado con UID/GID 1000 para volúmenes compartidos con el host
RUN usermod -u 1000 www-data && groupmod -g 1000 www-data \\
    && mkdir -p /var/www/.composer /var/www/.npm \\
    && chown -R www-data:www-data /var/www/.composer /var/www/.npm

# 6. Límites PHP personalizados
COPY php/custom.ini /usr/local/etc/php/conf.d/99-manuti.ini

WORKDIR /var/www/html

USER www-data

CMD ["php-fpm"]
EOF
    log_ok "Generado ${target}"
}

generate_minio_dockerfile() {
    local target="$1"
    cat > "$target" <<'EOF'
FROM debian:bookworm-slim

ARG TARGETARCH=amd64
ENV MINIO_TAG="RELEASE.2025-09-07T16-13-09Z" \
    MINIO_DEB_VER="20250907161309.0.0" \
    MC_TAG="RELEASE.2025-08-13T08-35-41Z"

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    curl \
    && curl -fsSL -o /tmp/minio.deb "https://github.com/minio/minio/releases/download/${MINIO_TAG}/minio_${MINIO_DEB_VER}_${TARGETARCH}.deb" \
    && dpkg -i /tmp/minio.deb \
    && rm -f /tmp/minio.deb \
    && curl -fsSL -o /usr/local/bin/mc "https://github.com/minio/mc/releases/download/${MC_TAG}/mc.linux-${TARGETARCH}.${MC_TAG}" \
    && chmod +x /usr/local/bin/mc \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /data

VOLUME ["/data"]
EXPOSE 9000 9001
ENTRYPOINT ["minio"]
EOF
    log_ok "Generado ${target}"
}

generate_php_ini() {
    local target="$1"
    cat > "$target" <<EOF
; Límites de carga Mañutí (mantener post_max_size <= client_max_body_size de Nginx)
upload_max_filesize = ${UPLOAD_MAX_FILESIZE}
post_max_size = ${POST_MAX_SIZE}
memory_limit = 512M
max_execution_time = 120
date.timezone = ${APP_TIMEZONE}
EOF
    log_ok "Generado ${target}"
}

generate_nginx_conf() {
    local target="$1"
    local web_servers=""
    local i
    for (( i=1; i<=WEB_REPLICAS; i++ )); do
        local name
        printf -v name 'web%02d' "$i"
        web_servers="${web_servers}    server ${name}:9000 max_fails=3 fail_timeout=10s;\n"
    done

    cat > "$target" <<EOF
upstream web_cluster {
    least_conn;
$(printf '%b' "$web_servers")
}

upstream reverb_cluster {
    server reverb:${REVERB_PORT};
}

server {
    listen 80;
    server_name _;

    root /var/www/html/public;
    index index.php index.html;

    client_max_body_size ${CLIENT_MAX_BODY_SIZE};

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    error_log  /var/log/nginx/error.log;
    access_log /var/log/nginx/access.log;

    # Assets estáticos con caché
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)\$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    # Reverb / WebSockets y API interna (/app y /apps)
    location ~ ^/(app|apps)(/|\$) {
        proxy_pass http://reverb_cluster;
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host \$http_host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 86400;
        proxy_send_timeout 86400;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        fastcgi_pass web_cluster;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
    log_ok "Generado ${target}"
}

generate_compose_file() {
    local target="$1"

    local web_services=""
    local lb_depends=""
    local i name
    for (( i=1; i<=WEB_REPLICAS; i++ )); do
        printf -v name 'web%02d' "$i"
        lb_depends="${lb_depends}      - ${name}\n"
        web_services="${web_services}
  ${name}:
    <<: *app-base
    container_name: ${DOCKER_PROJECT_NAME}_${name}
    networks:
      - frontend_net
      - backend_net
"
    done

    local db_ports_block=""
    local redis_ports_block=""
    local mongo_ports_block=""
    if [[ "$EXPOSE_DATA_PORTS" == "true" ]]; then
        db_ports_block=$'    ports:\n      - "'"${DB_HOST_PORT}"':3306"'
        redis_ports_block=$'    ports:\n      - "'"${REDIS_HOST_PORT}"':6379"'
        mongo_ports_block=$'    ports:\n      - "'"${MONGO_HOST_PORT}"':27017"'
    fi

    local redis_cmd="redis-server --appendonly yes"
    if [[ -n "$REDIS_PASSWORD" ]]; then
        redis_cmd="redis-server --appendonly yes --requirepass ${REDIS_PASSWORD}"
    fi

    local mongo_service=""
    local mongo_volume=""
    local mongo_dep=""
    if [[ "$ENABLE_MONGO" == "true" ]]; then
        local mongo_env=""
        if [[ "$MONGO_AUTH_ENABLED" == "true" ]]; then
            mongo_env="$(cat <<MEOF
    environment:
      MONGO_INITDB_ROOT_USERNAME: "${MONGO_USERNAME}"
      MONGO_INITDB_ROOT_PASSWORD: "${MONGO_PASSWORD}"
      MONGO_INITDB_DATABASE: "${MONGO_DATABASE}"
MEOF
)"
        fi
        mongo_dep="    - mongo"
        mongo_volume="  mongo_data:"
        mongo_service="$(cat <<MSEOF

  mongo:
    image: ${MONGO_IMAGE}
    container_name: ${DOCKER_PROJECT_NAME}_mongo
    restart: unless-stopped
${mongo_env}
    volumes:
      - mongo_data:/data/db
${mongo_ports_block}
    networks:
      - backend_net
MSEOF
)"
    fi

    cat > "$target" <<EOF
name: ${DOCKER_PROJECT_NAME}

x-app-base: &app-base
  image: ${APP_IMAGE_NAME}:${APP_IMAGE_TAG}
  restart: unless-stopped
  working_dir: /var/www/html
  volumes:
    - ./src:/var/www/html
  depends_on:
    - mariadb
    - redis
    - minio
${mongo_dep}

services:
  # ==========================================
  # CAPA 1: BALANCEADOR NGINX (frontend_net)
  # ==========================================
  lb:
    image: nginx:alpine
    container_name: ${DOCKER_PROJECT_NAME}_lb
    restart: unless-stopped
    ports:
      - "${HTTP_PORT}:80"
    volumes:
      - ./nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
      - ./src/public:/var/www/html/public:ro
    depends_on:
$(printf '%b' "$lb_depends")
      - reverb
    networks:
      - frontend_net

  # ==========================================
  # CAPA 2: APLICACIÓN (PHP ${PHP_VERSION}-FPM, Reverb, Horizon)
  # ==========================================
  app-build:
    build:
      context: .
      dockerfile: Dockerfile
    image: ${APP_IMAGE_NAME}:${APP_IMAGE_TAG}
    profiles: ["build-only"]
${web_services}
  reverb:
    <<: *app-base
    container_name: ${DOCKER_PROJECT_NAME}_reverb
    command: php artisan reverb:start --host=0.0.0.0 --port=${REVERB_PORT}
    expose:
      - "${REVERB_PORT}"
    networks:
      - frontend_net
      - backend_net

  worker:
    <<: *app-base
    container_name: ${DOCKER_PROJECT_NAME}_horizon
    command: php artisan horizon
    stop_grace_period: 60s
    networks:
      - backend_net

  # ==========================================
  # CAPA 3: DATOS (backend_net)
  # ==========================================
  mariadb:
    image: ${MARIADB_IMAGE}
    container_name: ${DOCKER_PROJECT_NAME}_mariadb
    restart: unless-stopped
    environment:
      MARIADB_ROOT_PASSWORD: "${DB_ROOT_PASSWORD}"
      MARIADB_DATABASE: "${DB_DATABASE}"
      MARIADB_USER: "${DB_USERNAME}"
      MARIADB_PASSWORD: "${DB_PASSWORD}"
    volumes:
      - mariadb_data:/var/lib/mysql
${db_ports_block}
    networks:
      - backend_net

  redis:
    image: ${REDIS_IMAGE}
    container_name: ${DOCKER_PROJECT_NAME}_redis
    restart: unless-stopped
    command: ${redis_cmd}
    volumes:
      - redis_data:/data
${redis_ports_block}
    networks:
      - backend_net
${mongo_service}

  minio:
    build:
      context: ./minio
      dockerfile: Dockerfile
    image: ${MINIO_IMAGE}
    container_name: ${DOCKER_PROJECT_NAME}_minio
    restart: unless-stopped
    command: server /data --console-address ":${MINIO_CONSOLE_PORT}"
    environment:
      MINIO_ROOT_USER: "${MINIO_ROOT_USER}"
      MINIO_ROOT_PASSWORD: "${MINIO_ROOT_PASSWORD}"
    volumes:
      - minio_data:/data
    ports:
      - "${MINIO_PORT}:9000"
      - "${MINIO_CONSOLE_PORT}:${MINIO_CONSOLE_PORT}"
    networks:
      - backend_net

  minio-init:
    image: ${MINIO_MC_IMAGE}
    container_name: ${DOCKER_PROJECT_NAME}_minio_init
    depends_on:
      - minio
    entrypoint: ["/bin/sh", "-c"]
    command:
      - >
        until mc alias set local http://minio:9000 '${MINIO_ROOT_USER}' '${MINIO_ROOT_PASSWORD}'; do
          sleep 2;
        done;
        mc mb --ignore-existing local/${MINIO_BUCKET};
        mc anonymous set download local/${MINIO_BUCKET}/avatars || true;
        mc anonymous set download local/${MINIO_BUCKET}/branding || true;
        mc anonymous set download local/${MINIO_BUCKET}/architecture || true;
        echo 'MinIO bucket y políticas configuradas.';
    networks:
      - backend_net

networks:
  frontend_net:
    driver: bridge
  backend_net:
    driver: bridge

volumes:
  mariadb_data:
  redis_data:
  minio_data:
${mongo_volume}
EOF
    log_ok "Generado ${target}"
}

build_mongo_dsn() {
    if [[ "$ENABLE_MONGO" != "true" ]]; then
        printf ''
        return 0
    fi
    if [[ "$MONGO_AUTH_ENABLED" == "true" && -n "$MONGO_USERNAME" && -n "$MONGO_PASSWORD" ]]; then
        printf 'mongodb://%s:%s@mongo:27017/%s?authSource=admin' "$MONGO_USERNAME" "$MONGO_PASSWORD" "$MONGO_DATABASE"
    else
        printf 'mongodb://mongo:27017/%s' "$MONGO_DATABASE"
    fi
}

prepare_source_code() {
    local src_dir="${STACK_DIR}/src"
    log_section "Preparando código fuente en ${src_dir}"

    if [[ "$SOURCE_MODE" == "clone" ]]; then
        if [[ -d "$src_dir" && -n "$(ls -A "$src_dir" 2>/dev/null)" ]]; then
            local backup_dir="${src_dir}.bak.$(date +%Y%m%d%H%M%S)"
            log_warn "${src_dir} no está vacío; respaldando en ${backup_dir}..."
            mv "$src_dir" "$backup_dir"
        fi
        if [[ "$APP_REPO_PRIVATE" == "true" && -n "$APP_REPO_PAT" && "$APP_REPO_URL" == https://* ]]; then
            local tmp_cred repo_host clone_rc=0
            tmp_cred="$(mktemp)"
            repo_host="$(printf '%s' "$APP_REPO_URL" | sed -E 's|^https://([^/]+).*|\1|')"
            printf 'https://x-access-token:%s@%s\n' "$APP_REPO_PAT" "$repo_host" > "$tmp_cred"
            chmod 600 "$tmp_cred"
            GIT_TERMINAL_PROMPT=0 git -c credential.helper="store --file=${tmp_cred}" clone --branch "$APP_BRANCH" "$APP_REPO_URL" "$src_dir" || clone_rc=$?
            rm -f "$tmp_cred"
            (( clone_rc == 0 )) || die "No se pudo clonar el repositorio privado."
        else
            GIT_TERMINAL_PROMPT=0 git clone --branch "$APP_BRANCH" "$APP_REPO_URL" "$src_dir" \
                || die "No se pudo clonar ${APP_REPO_URL}."
        fi
    else
        [[ -f "${LOCAL_APP_DIR}/artisan" ]] || die "No se encontró artisan en ${LOCAL_APP_DIR}."
        mkdir -p "$src_dir"
        if command -v rsync >/dev/null 2>&1; then
            rsync -a --delete \
                --exclude '.git' \
                --exclude 'vendor' \
                --exclude 'node_modules' \
                --exclude '.env' \
                --exclude 'storage/logs/*.log' \
                "${LOCAL_APP_DIR}/" "${src_dir}/"
        else
            cp -a "${LOCAL_APP_DIR}/." "${src_dir}/"
        fi
    fi

    mkdir -p "${src_dir}/storage/logs" \
             "${src_dir}/storage/framework/cache/data" \
             "${src_dir}/storage/framework/sessions" \
             "${src_dir}/storage/framework/views" \
             "${src_dir}/bootstrap/cache"

    if [[ -f "${src_dir}/python/scripts/full_flow_mapper.py" ]]; then
        chmod +x "${src_dir}/python/scripts/full_flow_mapper.py" || true
    fi
    [[ -f "${src_dir}/artisan" ]] && chmod +x "${src_dir}/artisan" || true

    chown -R 1000:1000 "$src_dir"
    chmod 755 "$src_dir"
    if [[ -d "${src_dir}/public" ]]; then
        find "${src_dir}/public" -type d -exec chmod 755 {} +
        find "${src_dir}/public" -type f -exec chmod 644 {} +
    fi
    chmod -R 775 "${src_dir}/storage" "${src_dir}/bootstrap/cache"
    log_ok "Código fuente listo en ${src_dir}"
}

configure_env_file() {
    local src_dir="${STACK_DIR}/src"
    local env_file="${src_dir}/.env"
    local template="${src_dir}/.env.example"

    if [[ ! -f "$env_file" ]]; then
        if [[ -f "$template" ]]; then
            cp "$template" "$env_file"
        elif [[ -f "${REPO_ROOT}/.env.example" ]]; then
            cp "${REPO_ROOT}/.env.example" "$env_file"
        else
            touch "$env_file"
        fi
    fi

    local mongo_dsn
    mongo_dsn="$(build_mongo_dsn)"

    set_env_var "$env_file" "APP_NAME" "$(env_quote "$APP_NAME")"
    set_env_var "$env_file" "APP_ENV" "$APP_ENV"
    set_env_var "$env_file" "APP_DEBUG" "$APP_DEBUG"
    set_env_var "$env_file" "APP_URL" "$APP_URL"
    set_env_var "$env_file" "APP_TIMEZONE" "$APP_TIMEZONE"
    [[ -n "$APP_KEY" ]] && set_env_var "$env_file" "APP_KEY" "$APP_KEY"
    set_env_var "$env_file" "TRUST_PROXIES" "$TRUST_PROXIES"
    set_env_var "$env_file" "TRUST_PROXY_HEADERS" "all"

    # MariaDB
    set_env_var "$env_file" "DB_CONNECTION" "mysql"
    set_env_var "$env_file" "DB_HOST" "mariadb"
    set_env_var "$env_file" "DB_PORT" "3306"
    set_env_var "$env_file" "DB_DATABASE" "$DB_DATABASE"
    set_env_var "$env_file" "DB_USERNAME" "$DB_USERNAME"
    set_env_var "$env_file" "DB_PASSWORD" "$(env_quote "$DB_PASSWORD")"

    # Redis
    set_env_var "$env_file" "SESSION_DRIVER" "redis"
    set_env_var "$env_file" "QUEUE_CONNECTION" "redis"
    set_env_var "$env_file" "CACHE_STORE" "redis"
    set_env_var "$env_file" "REDIS_CLIENT" "phpredis"
    set_env_var "$env_file" "REDIS_HOST" "redis"
    set_env_var "$env_file" "REDIS_PORT" "6379"
    set_env_var "$env_file" "REDIS_PASSWORD" "$(env_quote "$REDIS_PASSWORD")"

    # MongoDB
    set_env_var "$env_file" "DB_MONGO_CONNECTION" "mongodb"
    set_env_var "$env_file" "MONGODB_DSN" "$(env_quote "$mongo_dsn")"
    set_env_var "$env_file" "DB_MONGO_HOST" "mongo"
    set_env_var "$env_file" "DB_MONGO_PORT" "27017"
    set_env_var "$env_file" "DB_MONGO_DATABASE" "$MONGO_DATABASE"
    set_env_var "$env_file" "DB_MONGO_USERNAME" "$(env_quote "$MONGO_USERNAME")"
    set_env_var "$env_file" "DB_MONGO_PASSWORD" "$(env_quote "$MONGO_PASSWORD")"
    set_env_var "$env_file" "DB_MONGO_AUTH_DATABASE" "$([[ "$MONGO_AUTH_ENABLED" == "true" ]] && echo 'admin' || echo '')"

    # Reverb + Vite
    set_env_var "$env_file" "BROADCAST_CONNECTION" "reverb"
    set_env_var "$env_file" "REVERB_APP_ID" "$REVERB_APP_ID"
    set_env_var "$env_file" "REVERB_APP_KEY" "$REVERB_APP_KEY"
    set_env_var "$env_file" "REVERB_APP_SECRET" "$REVERB_APP_SECRET"
    set_env_var "$env_file" "REVERB_HOST" "reverb"
    set_env_var "$env_file" "REVERB_PORT" "$REVERB_PORT"
    set_env_var "$env_file" "REVERB_SCHEME" "http"
    set_env_var "$env_file" "REVERB_SCALING_ENABLED" "true"
    set_env_var "$env_file" "REVERB_SCALING_DRIVER" "redis"
    set_env_var "$env_file" "REVERB_SCALING_CONNECTION" "default"
    set_env_var "$env_file" "VITE_REVERB_APP_KEY" '"${REVERB_APP_KEY}"'
    set_env_var "$env_file" "VITE_REVERB_HOST" "$(env_quote "$VITE_REVERB_HOST")"
    set_env_var "$env_file" "VITE_REVERB_PORT" "$VITE_REVERB_PORT"
    set_env_var "$env_file" "VITE_REVERB_SCHEME" "$VITE_REVERB_SCHEME"

    # MinIO / S3
    set_env_var "$env_file" "FILESYSTEM_DISK" "s3"
    set_env_var "$env_file" "AWS_ACCESS_KEY_ID" "$(env_quote "$MINIO_ROOT_USER")"
    set_env_var "$env_file" "AWS_SECRET_ACCESS_KEY" "$(env_quote "$MINIO_ROOT_PASSWORD")"
    set_env_var "$env_file" "AWS_DEFAULT_REGION" "us-east-1"
    set_env_var "$env_file" "AWS_BUCKET" "$MINIO_BUCKET"
    set_env_var "$env_file" "AWS_ENDPOINT" "http://minio:9000"
    set_env_var "$env_file" "AWS_URL" "$MINIO_PUBLIC_URL"
    set_env_var "$env_file" "AWS_USE_PATH_STYLE_ENDPOINT" "true"

    # Database Backup
    set_env_var "$env_file" "DATABASE_BACKUP_DISK" "s3"
    set_env_var "$env_file" "DATABASE_BACKUP_PREFIX" "database-backups"
    set_env_var "$env_file" "BACKUP_PROCESS_TIMEOUT" "3600"
    set_env_var "$env_file" "BACKUP_MYSQL_DUMP_BINARY" "mysqldump"
    set_env_var "$env_file" "BACKUP_MYSQL_BINARY" "mysql"
    set_env_var "$env_file" "BACKUP_MONGODB_DUMP_BINARY" "mongodump"
    set_env_var "$env_file" "BACKUP_MONGODB_RESTORE_BINARY" "mongorestore"
    set_env_var "$env_file" "DATABASE_BACKUP_QUEUE_CONNECTION" "redis"
    set_env_var "$env_file" "DATABASE_BACKUP_QUEUE" "default"
    set_env_var "$env_file" "DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE" "$BACKUP_PREFLIGHT_TEMP_DATABASE"
    set_env_var "$env_file" "DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX" "backup_preflight_"

    # Mail
    set_env_var "$env_file" "MAIL_MAILER" "$MAIL_MAILER"
    set_env_var "$env_file" "MAIL_HOST" "$MAIL_HOST"
    set_env_var "$env_file" "MAIL_PORT" "$MAIL_PORT"
    set_env_var "$env_file" "MAIL_USERNAME" "$(env_quote "$MAIL_USERNAME")"
    set_env_var "$env_file" "MAIL_PASSWORD" "$(env_quote "$MAIL_PASSWORD")"
    set_env_var "$env_file" "MAIL_FROM_ADDRESS" "$(env_quote "$MAIL_FROM_ADDRESS")"

    # Auth / SSO defaults
    set_env_var "$env_file" "AUTH_MODE" "$AUTH_MODE"

    chown 1000:1000 "$env_file"
    chmod 640 "$env_file"
    log_ok "Archivo .env configurado en ${env_file}"
}

build_and_start_stack() {
    log_section "Construyendo imagen Docker PHP ${PHP_VERSION} y levantando stack"
    cd "$STACK_DIR"

    docker compose --profile build-only build app-build \
        || die "Falló la construcción de la imagen ${APP_IMAGE_NAME}:${APP_IMAGE_TAG}."

    docker compose build minio \
        || die "Falló la construcción de la imagen MinIO (${MINIO_IMAGE})."

    log_info "Verificando extensiones críticas en la imagen (${APP_IMAGE_NAME}:${APP_IMAGE_TAG})..."
    docker run --rm "${APP_IMAGE_NAME}:${APP_IMAGE_TAG}" php -m | grep -E 'pcntl|sockets|redis|mongodb|soap|gd|intl|bcmath' || true

    docker compose up -d --remove-orphans \
        || die "Falló docker compose up -d."

    log_info "Esperando 10s a que MariaDB, Redis y MinIO inicien..."
    sleep 10

    log_info "Instalando dependencias Composer (--no-scripts) dentro de web01..."
    local composer_flags="--no-interaction --optimize-autoloader"
    [[ "$APP_ENV" == "production" ]] && composer_flags="${composer_flags} --no-dev"
    docker compose exec -T -u www-data web01 sh -c "composer install ${composer_flags} --no-scripts && php artisan package:discover --ansi" \
        || die "Falló composer install dentro de web01."

    local current_key
    current_key="$(grep -E '^APP_KEY=' "${STACK_DIR}/src/.env" | head -n1 | cut -d'=' -f2- || true)"
    if [[ -z "$current_key" ]]; then
        log_info "Generando APP_KEY..."
        docker compose exec -T -u www-data web01 php artisan key:generate --force
    fi

    if [[ "$RUN_NPM_BUILD" == "true" ]]; then
        log_info "Instalando dependencias npm y compilando Vite dentro de web01..."
        docker compose exec -T -u www-data web01 sh -c "npm install && npm run build" \
            || die "Falló npm install / npm run build dentro de web01."
    fi

    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        log_info "Esperando a MariaDB antes de migrar..."
        local retries=20
        while (( retries > 0 )); do
            if docker compose exec -T mariadb mariadb-admin ping -h 127.0.0.1 -u"${DB_USERNAME}" -p"${DB_PASSWORD}" --silent >/dev/null 2>&1; then
                break
            fi
            sleep 2
            ((retries--))
        done

        local migrate_cmd="php artisan migrate --force"
        [[ "$RUN_SEEDER" == "true" ]] && migrate_cmd="${migrate_cmd} --seed"
        log_info "Ejecutando: ${migrate_cmd}"
        docker compose exec -T -u www-data web01 sh -c "$migrate_cmd" \
            || die "Fallaron las migraciones."
    fi

    log_info "Limpiando cachés y reiniciando Horizon y Reverb..."
    docker compose exec -T -u www-data web01 php artisan optimize:clear
    docker compose restart reverb worker

    log_section "Estado final de contenedores"
    docker compose ps
    log_ok "Stack Docker levantado correctamente."
    log_info "Acceso Web:      ${APP_URL}"
    log_info "WebSockets:      ${APP_URL}/app/"
    log_info "Consola MinIO:   http://${SERVER_IP}:${MINIO_CONSOLE_PORT}"
    log_info "Stack en disco:  ${STACK_DIR}"
}

usage() {
    cat <<EOF
Uso: sudo bash $0 [opciones]

Opciones:
  -c, --config ARCHIVO     Cargar configuración desde archivo .conf
  -n, --non-interactive    Ejecutar sin preguntas (requiere --config)
      --dry-run            Solo generar Dockerfile, compose, nginx y php.ini en ${SCRIPT_DIR}/logs/dry-run-*/ sin instalar ni tocar Docker
  -h, --help               Mostrar esta ayuda
EOF
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            -c|--config)
                CONFIG_FILE="${2:-}"
                [[ -f "$CONFIG_FILE" ]] || die "No existe el archivo de configuración: ${CONFIG_FILE}"
                shift 2
                ;;
            -n|--non-interactive)
                NON_INTERACTIVE="true"
                shift
                ;;
            --dry-run)
                DRY_RUN="true"
                shift
                ;;
            -h|--help)
                usage
                exit 0
                ;;
            *)
                die "Opción desconocida: $1 (usa --help)"
                ;;
        esac
    done

    if [[ "$NON_INTERACTIVE" == "true" && -z "$CONFIG_FILE" ]]; then
        die "El modo --non-interactive requiere --config ARCHIVO."
    fi
}

main() {
    parse_args "$@"
    if [[ "$DRY_RUN" != "true" && "$EUID" -ne 0 ]]; then
        die "Ejecuta este script con sudo (o usa --dry-run para solo generar los archivos)."
    fi

    detect_os_and_virt

    if [[ -n "$CONFIG_FILE" ]]; then
        # shellcheck source=/dev/null
        source "$CONFIG_FILE"
    fi
    set_defaults

    if [[ "$NON_INTERACTIVE" != "true" && "$DRY_RUN" != "true" ]]; then
        collect_configuration
    fi

    print_summary

    if [[ "$DRY_RUN" == "true" ]]; then
        local out_dir="${SCRIPT_DIR}/logs/dry-run-$(date +%Y%m%d-%H%M%S)"
        mkdir -p "${out_dir}/nginx" "${out_dir}/php" "${out_dir}/minio"
        generate_dockerfile "${out_dir}/Dockerfile"
        generate_minio_dockerfile "${out_dir}/minio/Dockerfile"
        generate_php_ini "${out_dir}/php/custom.ini"
        generate_nginx_conf "${out_dir}/nginx/default.conf"
        generate_compose_file "${out_dir}/docker-compose.yml"
        log_ok "Dry-run completado. Archivos generados en: ${out_dir}"
        exit 0
    fi

    local proceed="true"
    if [[ "$NON_INTERACTIVE" != "true" ]]; then
        ask_yes_no proceed "¿Deseas continuar con la instalación Docker?" "y"
        [[ "$proceed" == "true" ]] || { log_warn "Cancelado por el usuario."; exit 0; }
        local save_cfg="true"
        ask_yes_no save_cfg "¿Guardar configuración en ${SAVE_CONFIG_PATH}?" "y"
        [[ "$save_cfg" == "true" ]] && save_config_file "$SAVE_CONFIG_PATH"
    fi

    LOG_FILE="/var/log/manuti-docker-install-$(date +%Y%m%d-%H%M%S).log"
    exec > >(tee -a "$LOG_FILE") 2>&1

    ensure_host_dependencies
    install_docker_engine

    mkdir -p "${STACK_DIR}/nginx" "${STACK_DIR}/php" "${STACK_DIR}/minio"
    chmod 755 "$STACK_DIR" "${STACK_DIR}/nginx" "${STACK_DIR}/php" "${STACK_DIR}/minio"
    generate_dockerfile "${STACK_DIR}/Dockerfile"
    generate_minio_dockerfile "${STACK_DIR}/minio/Dockerfile"
    generate_php_ini "${STACK_DIR}/php/custom.ini"
    generate_nginx_conf "${STACK_DIR}/nginx/default.conf"
    generate_compose_file "${STACK_DIR}/docker-compose.yml"
    chmod 644 "${STACK_DIR}/Dockerfile" "${STACK_DIR}/minio/Dockerfile" "${STACK_DIR}/php/custom.ini" "${STACK_DIR}/nginx/default.conf" "${STACK_DIR}/docker-compose.yml"

    prepare_source_code
    configure_env_file
    build_and_start_stack

    log_info "Log completo: ${LOG_FILE}"
}

main "$@"
