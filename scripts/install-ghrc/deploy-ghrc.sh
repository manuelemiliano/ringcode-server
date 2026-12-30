#!/usr/bin/env bash
# =============================================================================
# Mañutí v13 - Automatización de Despliegue desde GHCR (ghcr.io)
# Compatible con Ubuntu 24.04 / 26.04.1 (requiere VM KVM/QEMU; no se soporta LXC)
#
# Despliega el stack completo en un servidor limpio SIN clonar código fuente,
# SIN Composer y SIN npm/Vite, a partir de las imágenes publicadas en:
#   - ghcr.io/activemediacdmx/manuti:v13.00.00 (o :latest)
#   - ghcr.io/activemediacdmx/manuti-minio:2025-09-07
#   - nginx:alpine, mariadb:11.4, redis:7-alpine, mongo:8
#
# Uso:
#   sudo bash scripts/install-ghrc/deploy-ghrc.sh
#   sudo bash scripts/install-ghrc/deploy-ghrc.sh --config scripts/install-ghrc/ghrc-install.conf
#   sudo bash scripts/install-ghrc/deploy-ghrc.sh --config scripts/install-ghrc/ghrc-install.conf --non-interactive
#   bash scripts/install-ghrc/deploy-ghrc.sh --config scripts/install-ghrc/ghrc-install.conf.example --dry-run
# =============================================================================

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

C_RESET='\033[0m'
C_BLUE='\033[1;34m'
C_GREEN='\033[1;32m'
C_YELLOW='\033[1;33m'
C_RED='\033[1;31m'

LOG_FILE=""
CONFIG_FILE=""
NON_INTERACTIVE="false"
DRY_RUN="false"
SAVE_CONFIG_PATH="${SCRIPT_DIR}/ghrc-install.conf"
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

gen_app_key() {
    if command -v openssl >/dev/null 2>&1; then
        printf 'base64:%s' "$(openssl rand -base64 32)"
    else
        printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 -w0)"
    fi
}

env_quote() {
    local v="$1"
    v="${v//\\/\\\\}"
    v="${v//\"/\\\"}"
    printf '"%s"' "$v"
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

    # Imágenes GHCR (activemediacdmx/Manuti-docker)
    GHCR_OWNER="${GHCR_OWNER:-activemediacdmx}"
    MANUTI_IMAGE_REPO="${MANUTI_IMAGE_REPO:-ghcr.io/${GHCR_OWNER}/manuti}"
    MANUTI_IMAGE_TAG="${MANUTI_IMAGE_TAG:-v13.00.00}"
    MINIO_IMAGE="${MINIO_IMAGE:-ghcr.io/${GHCR_OWNER}/manuti-minio:2025-09-07}"
    NGINX_IMAGE="${NGINX_IMAGE:-nginx:alpine}"
    GHCR_AUTH_REQUIRED="${GHCR_AUTH_REQUIRED:-false}"
    GHCR_USERNAME="${GHCR_USERNAME:-}"
    GHCR_TOKEN="${GHCR_TOKEN:-}"

    # Aplicación y red
    SERVER_IP="${SERVER_IP:-$default_ip}"
    HTTP_PORT="${HTTP_PORT:-80}"
    if [[ -z "${APP_URL:-}" ]]; then
        if [[ "$HTTP_PORT" == "80" ]]; then
            APP_URL="http://${SERVER_IP}"
        else
            APP_URL="http://${SERVER_IP}:${HTTP_PORT}"
        fi
    fi
    APP_NAME="${APP_NAME:-Mañutí v13}"
    APP_ENV="${APP_ENV:-production}"
    APP_DEBUG="${APP_DEBUG:-false}"
    APP_TIMEZONE="${APP_TIMEZONE:-America/Mexico_City}"
    APP_LOCALE="${APP_LOCALE:-es}"
    APP_KEY="${APP_KEY:-$(gen_app_key)}"
    TRUST_PROXIES="${TRUST_PROXIES:-*}"
    WEBHOOK_CLIENT_SECRET="${WEBHOOK_CLIENT_SECRET:-$(rand_secret 32)}"

    WEB_REPLICAS="${WEB_REPLICAS:-3}"
    CLIENT_MAX_BODY_SIZE="${CLIENT_MAX_BODY_SIZE:-16M}"
    EXPOSE_DATA_PORTS="${EXPOSE_DATA_PORTS:-false}"

    # MariaDB
    MARIADB_IMAGE="${MARIADB_IMAGE:-mariadb:11.4}"
    DB_DATABASE="${DB_DATABASE:-framedev_db}"
    DB_USERNAME="${DB_USERNAME:-framedev_user}"
    DB_PASSWORD="${DB_PASSWORD:-$(rand_secret 20)}"
    DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-$(rand_secret 24)}"
    DB_HOST_PORT="${DB_HOST_PORT:-3306}"

    # Redis
    REDIS_IMAGE="${REDIS_IMAGE:-redis:7-alpine}"
    REDIS_PASSWORD="${REDIS_PASSWORD:-$(rand_secret 20)}"
    REDIS_HOST_PORT="${REDIS_HOST_PORT:-6379}"

    # MongoDB
    ENABLE_MONGO="${ENABLE_MONGO:-true}"
    MONGO_IMAGE="${MONGO_IMAGE:-mongo:8}"
    MONGO_DATABASE="${MONGO_DATABASE:-framedev_logs}"
    MONGO_AUTH_ENABLED="${MONGO_AUTH_ENABLED:-true}"
    MONGO_USERNAME="${MONGO_USERNAME:-manuti_mongo}"
    MONGO_PASSWORD="${MONGO_PASSWORD:-$(rand_secret 20)}"
    MONGO_HOST_PORT="${MONGO_HOST_PORT:-27017}"

    # MinIO / S3
    MINIO_ROOT_USER="${MINIO_ROOT_USER:-minioadmin}"
    MINIO_ROOT_PASSWORD="${MINIO_ROOT_PASSWORD:-$(rand_secret 24)}"
    MINIO_BUCKET="${MINIO_BUCKET:-framedev-bucket}"
    MINIO_PORT="${MINIO_PORT:-9000}"
    MINIO_CONSOLE_PORT="${MINIO_CONSOLE_PORT:-9001}"
    MINIO_PUBLIC_URL="${MINIO_PUBLIC_URL:-http://${SERVER_IP}:${MINIO_PORT}/${MINIO_BUCKET}}"

    # Reverb WebSockets
    # NOTA: REVERB_APP_KEY debe coincidir con VITE_REVERB_APP_KEY compilada en la imagen GHCR.
    REVERB_APP_ID="${REVERB_APP_ID:-148200}"
    REVERB_APP_KEY="${REVERB_APP_KEY:-manutiv13reverbkey001}"
    REVERB_APP_SECRET="${REVERB_APP_SECRET:-$(rand_secret 32)}"
    REVERB_PORT="${REVERB_PORT:-8080}"

    # Correo (SMTP)
    MAIL_MAILER="${MAIL_MAILER:-smtp}"
    MAIL_HOST="${MAIL_HOST:-sandbox.smtp.mailtrap.io}"
    MAIL_PORT="${MAIL_PORT:-2525}"
    MAIL_USERNAME="${MAIL_USERNAME:-}"
    MAIL_PASSWORD="${MAIL_PASSWORD:-}"
    MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-no-reply@framedev.com}"

    # Inicialización / Auth
    RUN_MIGRATIONS="${RUN_MIGRATIONS:-true}"
    RUN_SEEDER="${RUN_SEEDER:-true}"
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
    log_section "Asistente de configuración Mañutí v13 desde GHCR (ghcr.io)"
    ask_input STACK_DIR "Directorio del stack Docker" "$STACK_DIR"
    ask_input DOCKER_PROJECT_NAME "Nombre del proyecto Docker Compose" "$DOCKER_PROJECT_NAME"
    ask_input MANUTI_IMAGE_REPO "Repositorio de imagen Mañutí en GHCR" "$MANUTI_IMAGE_REPO"
    ask_input MANUTI_IMAGE_TAG "Tag de versión Mañutí (ej. v13.00.00 o latest)" "$MANUTI_IMAGE_TAG"
    ask_input MINIO_IMAGE "Imagen MinIO en GHCR" "$MINIO_IMAGE"
    ask_yes_no GHCR_AUTH_REQUIRED "¿Los paquetes en ghcr.io son privados (requiere login)?" "n"
    if [[ "$GHCR_AUTH_REQUIRED" == "true" ]]; then
        ask_input GHCR_USERNAME "Usuario de GitHub para ghcr.io" "$GHCR_USERNAME"
        read -r -s -p "GitHub PAT (permiso read:packages): " GHCR_TOKEN
        echo
    fi

    ask_input SERVER_IP "IP o dominio público del servidor" "$SERVER_IP"
    ask_input HTTP_PORT "Puerto HTTP público del Load Balancer Nginx" "$HTTP_PORT"
    if [[ "$HTTP_PORT" == "80" ]]; then
        APP_URL="http://${SERVER_IP}"
    else
        APP_URL="http://${SERVER_IP}:${HTTP_PORT}"
    fi
    ask_input APP_URL "APP_URL" "$APP_URL"
    ask_input WEB_REPLICAS "Número de réplicas PHP-FPM (web01..webNN)" "$WEB_REPLICAS"
    ask_input APP_ENV "Entorno Laravel (production/local)" "$APP_ENV"
    ask_yes_no APP_DEBUG "¿Activar APP_DEBUG?" "$([[ "$APP_ENV" == "local" ]] && echo y || echo n)"
    ask_yes_no ENABLE_MONGO "¿Levantar contenedor MongoDB?" "y"
    ask_yes_no EXPOSE_DATA_PORTS "¿Exponer puertos de BD/Redis/Mongo al host (solo desarrollo)?" "n"
    ask_yes_no RUN_MIGRATIONS "¿Ejecutar migraciones al levantar el stack?" "y"
    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        ask_yes_no RUN_SEEDER "¿Ejecutar seeders (--seed)?" "y"
    else
        RUN_SEEDER="false"
    fi

    MINIO_PUBLIC_URL="http://${SERVER_IP}:${MINIO_PORT}/${MINIO_BUCKET}"
}

save_config_file() {
    local out="$1"
    local tmp_out="${out}.tmp.$$"
    (
        umask 077
        cat > "$tmp_out" <<EOF
# Generado automáticamente por deploy-ghrc.sh el $(date -Iseconds)
STACK_DIR=$(printf '%q' "$STACK_DIR")
DOCKER_PROJECT_NAME=$(printf '%q' "$DOCKER_PROJECT_NAME")
GHCR_OWNER=$(printf '%q' "$GHCR_OWNER")
MANUTI_IMAGE_REPO=$(printf '%q' "$MANUTI_IMAGE_REPO")
MANUTI_IMAGE_TAG=$(printf '%q' "$MANUTI_IMAGE_TAG")
MINIO_IMAGE=$(printf '%q' "$MINIO_IMAGE")
NGINX_IMAGE=$(printf '%q' "$NGINX_IMAGE")
GHCR_AUTH_REQUIRED=$(printf '%q' "$GHCR_AUTH_REQUIRED")
GHCR_USERNAME=$(printf '%q' "$GHCR_USERNAME")
GHCR_TOKEN=$(printf '%q' "$GHCR_TOKEN")
SERVER_IP=$(printf '%q' "$SERVER_IP")
HTTP_PORT=$(printf '%q' "$HTTP_PORT")
APP_URL=$(printf '%q' "$APP_URL")
APP_NAME=$(printf '%q' "$APP_NAME")
APP_ENV=$(printf '%q' "$APP_ENV")
APP_DEBUG=$(printf '%q' "$APP_DEBUG")
APP_TIMEZONE=$(printf '%q' "$APP_TIMEZONE")
APP_LOCALE=$(printf '%q' "$APP_LOCALE")
APP_KEY=$(printf '%q' "$APP_KEY")
TRUST_PROXIES=$(printf '%q' "$TRUST_PROXIES")
WEBHOOK_CLIENT_SECRET=$(printf '%q' "$WEBHOOK_CLIENT_SECRET")
WEB_REPLICAS=$(printf '%q' "$WEB_REPLICAS")
CLIENT_MAX_BODY_SIZE=$(printf '%q' "$CLIENT_MAX_BODY_SIZE")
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
MAIL_MAILER=$(printf '%q' "$MAIL_MAILER")
MAIL_HOST=$(printf '%q' "$MAIL_HOST")
MAIL_PORT=$(printf '%q' "$MAIL_PORT")
MAIL_USERNAME=$(printf '%q' "$MAIL_USERNAME")
MAIL_PASSWORD=$(printf '%q' "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(printf '%q' "$MAIL_FROM_ADDRESS")
RUN_MIGRATIONS=$(printf '%q' "$RUN_MIGRATIONS")
RUN_SEEDER=$(printf '%q' "$RUN_SEEDER")
BACKUP_PREFLIGHT_TEMP_DATABASE=$(printf '%q' "$BACKUP_PREFLIGHT_TEMP_DATABASE")
AUTH_MODE=$(printf '%q' "$AUTH_MODE")
EOF
    )
    mv -f "$tmp_out" "$out"
    chmod 600 "$out"
    if [[ -n "${SUDO_USER:-}" && "$SUDO_USER" != "root" ]]; then
        chown "${SUDO_USER}:${SUDO_USER}" "$out" 2>/dev/null || true
    fi
    log_ok "Configuración guardada en ${out} (permisos 600)."
}

print_summary() {
    log_section "Resumen de despliegue Mañutí v13 desde GHCR"
    cat <<EOF
  Stack dir:          ${STACK_DIR}
  Proyecto Compose:   ${DOCKER_PROJECT_NAME}
  Imagen Mañutí:      ${MANUTI_IMAGE_REPO}:${MANUTI_IMAGE_TAG}
  Imagen MinIO:       ${MINIO_IMAGE}
  Login GHCR:         ${GHCR_AUTH_REQUIRED}
  URL pública:        ${APP_URL} (puerto HTTP host: ${HTTP_PORT})
  Réplicas web:       ${WEB_REPLICAS}
  MariaDB:            ${MARIADB_IMAGE} (BD: ${DB_DATABASE}, usuario: ${DB_USERNAME})
  Redis:              ${REDIS_IMAGE} (auth: $([[ -n "$REDIS_PASSWORD" ]] && echo sí || echo no))
  MongoDB:            $([[ "$ENABLE_MONGO" == "true" ]] && echo "${MONGO_IMAGE} (BD: ${MONGO_DATABASE}, auth: ${MONGO_AUTH_ENABLED})" || echo "deshabilitado")
  MinIO bucket:       ${MINIO_BUCKET} (URL pública: ${MINIO_PUBLIC_URL})
  Reverb WebSockets:  proxy /app y /apps -> reverb:${REVERB_PORT} (key: ${REVERB_APP_KEY})
  Puertos datos host: ${EXPOSE_DATA_PORTS}
  Migraciones/Seed:   ${RUN_MIGRATIONS} / ${RUN_SEEDER}
  Límite Nginx:       client_max_body_size=${CLIENT_MAX_BODY_SIZE}
  Entorno LXC:        ${IS_LXC}
EOF
}

ensure_host_dependencies() {
    local missing=()
    command -v curl >/dev/null 2>&1 || missing+=(curl)
    command -v openssl >/dev/null 2>&1 || missing+=(openssl)
    [[ -f /etc/ssl/certs/ca-certificates.crt ]] || missing+=(ca-certificates)

    if (( ${#missing[@]} > 0 )); then
        log_section "Instalando dependencias base del host: ${missing[*]}"
        apt-get update -y
        DEBIAN_FRONTEND=noninteractive apt-get install -y "${missing[@]}" \
            || die "No se pudieron instalar las dependencias base: ${missing[*]}"
        log_ok "Dependencias base instaladas."
    fi
}

install_docker_engine() {
    log_section "Verificando / instalando Docker Engine y Docker Compose"

    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        log_ok "Docker ya instalado: $(docker --version) | $(docker compose version --short)"
    else
        apt-get update -y
        DEBIAN_FRONTEND=noninteractive apt-get install -y ca-certificates curl gnupg

        install -m 0755 -d /etc/apt/keyrings
        curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
        chmod a+r /etc/apt/keyrings/docker.asc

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

    if ! docker info >/dev/null 2>&1; then
        if [[ "$IS_LXC" == "true" ]]; then
            die "Docker no pudo iniciar dentro del LXC. Usa una VM dedicada KVM/QEMU."
        fi
        die "El daemon de Docker no responde (revisa: journalctl -u docker)."
    fi

    log_ok "Docker activo: $(docker --version)"
    log_ok "Docker Compose: $(docker compose version)"
}

ghcr_login_if_needed() {
    if [[ "$GHCR_AUTH_REQUIRED" == "true" ]]; then
        [[ -n "$GHCR_USERNAME" && -n "$GHCR_TOKEN" ]] \
            || die "GHCR_AUTH_REQUIRED=true pero faltan GHCR_USERNAME o GHCR_TOKEN."
        log_section "Autenticando en ghcr.io como ${GHCR_USERNAME}"
        printf '%s' "$GHCR_TOKEN" | docker login ghcr.io -u "$GHCR_USERNAME" --password-stdin \
            || die "No se pudo autenticar en ghcr.io."
        log_ok "Autenticación en ghcr.io exitosa."
    fi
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

generate_nginx_conf() {
    local target="$1"
    local web_servers=""
    local i name
    for (( i=1; i<=WEB_REPLICAS; i++ )); do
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

generate_compose_env_file() {
    local target="$1"
    (
        umask 077
        cat > "$target" <<EOF
# Variables de infraestructura para Docker Compose (Mañutí v13 GHCR)
DOCKER_PROJECT_NAME=${DOCKER_PROJECT_NAME}
MANUTI_IMAGE=${MANUTI_IMAGE_REPO}:${MANUTI_IMAGE_TAG}
MINIO_IMAGE=${MINIO_IMAGE}
NGINX_IMAGE=${NGINX_IMAGE}
MARIADB_IMAGE=${MARIADB_IMAGE}
REDIS_IMAGE=${REDIS_IMAGE}
MONGO_IMAGE=${MONGO_IMAGE}

HTTP_PORT=${HTTP_PORT}
REVERB_PORT=${REVERB_PORT}

DB_DATABASE=${DB_DATABASE}
DB_USERNAME=${DB_USERNAME}
DB_PASSWORD=${DB_PASSWORD}
DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}
DB_HOST_PORT=${DB_HOST_PORT}

REDIS_PASSWORD=${REDIS_PASSWORD}
REDIS_HOST_PORT=${REDIS_HOST_PORT}

MONGO_DATABASE=${MONGO_DATABASE}
MONGO_USERNAME=${MONGO_USERNAME}
MONGO_PASSWORD=${MONGO_PASSWORD}
MONGO_HOST_PORT=${MONGO_HOST_PORT}

MINIO_ROOT_USER=${MINIO_ROOT_USER}
MINIO_ROOT_PASSWORD=${MINIO_ROOT_PASSWORD}
MINIO_BUCKET=${MINIO_BUCKET}
MINIO_PORT=${MINIO_PORT}
MINIO_CONSOLE_PORT=${MINIO_CONSOLE_PORT}
EOF
    )
    chmod 600 "$target"
    log_ok "Generado ${target} (permisos 600)"
}

generate_app_env_file() {
    local target="$1"
    local mongo_dsn
    mongo_dsn="$(build_mongo_dsn)"
    local log_channel="mongo_fallback"
    [[ "$ENABLE_MONGO" != "true" ]] && log_channel="single"

    (
        umask 027
        cat > "$target" <<EOF
# Archivo .env de Laravel montado en /var/www/html/.env:ro
APP_NAME=$(env_quote "$APP_NAME")
APP_ENV=${APP_ENV}
APP_KEY=${APP_KEY}
APP_DEBUG=${APP_DEBUG}
APP_URL=${APP_URL}
APP_TIMEZONE=${APP_TIMEZONE}
APP_LOCALE=${APP_LOCALE}
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

TRUST_PROXIES=${TRUST_PROXIES}
TRUST_PROXY_HEADERS=all

LOG_CHANNEL=${log_channel}
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=$([[ "$APP_DEBUG" == "true" ]] && echo debug || echo warning)

# MariaDB
DB_CONNECTION=mysql
DB_HOST=mariadb
DB_PORT=3306
DB_DATABASE=${DB_DATABASE}
DB_USERNAME=${DB_USERNAME}
DB_PASSWORD=$(env_quote "$DB_PASSWORD")

# Redis (Sesiones, Caché y Colas Horizon)
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SAME_SITE=lax
SESSION_SECURE_COOKIE=false
QUEUE_CONNECTION=redis
QUEUE_FAILED_DRIVER=database-uuids
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=$(env_quote "$REDIS_PASSWORD")

# MongoDB
DB_MONGO_CONNECTION=mongodb
MONGODB_DSN=$(env_quote "$mongo_dsn")
DB_MONGO_HOST=mongo
DB_MONGO_PORT=27017
DB_MONGO_DATABASE=${MONGO_DATABASE}
DB_MONGO_USERNAME=$(env_quote "$MONGO_USERNAME")
DB_MONGO_PASSWORD=$(env_quote "$MONGO_PASSWORD")
DB_MONGO_AUTH_DATABASE=$([[ "$MONGO_AUTH_ENABLED" == "true" && "$ENABLE_MONGO" == "true" ]] && echo admin || echo '')

# Reverb WebSockets
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=${REVERB_APP_ID}
REVERB_APP_KEY=${REVERB_APP_KEY}
REVERB_APP_SECRET=${REVERB_APP_SECRET}
REVERB_HOST=reverb
REVERB_PORT=${REVERB_PORT}
REVERB_SCHEME=http
REVERB_SCALING_ENABLED=true
REVERB_SCALING_DRIVER=redis
REVERB_SCALING_CONNECTION=default

# MinIO / S3
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=$(env_quote "$MINIO_ROOT_USER")
AWS_SECRET_ACCESS_KEY=$(env_quote "$MINIO_ROOT_PASSWORD")
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=${MINIO_BUCKET}
AWS_ENDPOINT=http://minio:9000
AWS_URL=${MINIO_PUBLIC_URL}
AWS_USE_PATH_STYLE_ENDPOINT=true

# Database Backup
DATABASE_BACKUP_DISK=s3
DATABASE_BACKUP_PREFIX=database-backups
BACKUP_PROCESS_TIMEOUT=3600
BACKUP_MYSQL_DUMP_BINARY=mysqldump
BACKUP_MYSQL_BINARY=mysql
BACKUP_MONGODB_DUMP_BINARY=mongodump
BACKUP_MONGODB_RESTORE_BINARY=mongorestore
DATABASE_BACKUP_QUEUE_CONNECTION=redis
DATABASE_BACKUP_QUEUE=default
DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=${BACKUP_PREFLIGHT_TEMP_DATABASE}
DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX=backup_preflight_

# Mail
MAIL_MAILER=${MAIL_MAILER}
MAIL_SCHEME=null
MAIL_HOST=${MAIL_HOST}
MAIL_PORT=${MAIL_PORT}
MAIL_USERNAME=$(env_quote "$MAIL_USERNAME")
MAIL_PASSWORD=$(env_quote "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(env_quote "$MAIL_FROM_ADDRESS")
MAIL_FROM_NAME="\${APP_NAME}"

# Webhook y Auth
WEBHOOK_CLIENT_SECRET=$(env_quote "$WEBHOOK_CLIENT_SECRET")
AUTH_MODE=${AUTH_MODE}
REDIS_SSO_LOCAL_DB=3
EOF
    )
    if [[ "$DRY_RUN" != "true" ]]; then
        chown 1000:1000 "$target"
    fi
    chmod 640 "$target"
    log_ok "Generado ${target} (permisos 640)"
}

generate_compose_file() {
    local target="$1"

    local web_services=""
    local lb_depends=""
    local i name
    for (( i=1; i<=WEB_REPLICAS; i++ )); do
        printf -v name 'web%02d' "$i"
        lb_depends="${lb_depends}      - ${name}\n"
        if (( i == 1 )); then
            web_services="${web_services}
  ${name}:
    <<: *app-base
    container_name: \${DOCKER_PROJECT_NAME}_${name}
    environment:
      SYNC_PUBLIC_ASSETS: \"true\"
    volumes:
      - assets_data:/var/www/html/public
      - app_storage:/var/www/html/storage
      - ./.env.app:/var/www/html/.env:ro
    healthcheck:
      test: [\"CMD\", \"php\", \"-r\", \"exit(0);\"]
      interval: 30s
      timeout: 10s
      retries: 3
    networks:
      - frontend_net
      - backend_net
"
        else
            web_services="${web_services}
  ${name}:
    <<: *app-base
    container_name: \${DOCKER_PROJECT_NAME}_${name}
    healthcheck:
      test: [\"CMD\", \"php\", \"-r\", \"exit(0);\"]
      interval: 30s
      timeout: 10s
      retries: 3
    networks:
      - frontend_net
      - backend_net
"
        fi
    done

    local db_ports_block=""
    local redis_ports_block=""
    local mongo_ports_block=""
    if [[ "$EXPOSE_DATA_PORTS" == "true" ]]; then
        db_ports_block=$'    ports:\n      - "${DB_HOST_PORT}:3306"'
        redis_ports_block=$'    ports:\n      - "${REDIS_HOST_PORT}:6379"'
        mongo_ports_block=$'    ports:\n      - "${MONGO_HOST_PORT}:27017"'
    fi

    local redis_cmd="redis-server --appendonly yes"
    local redis_hc='["CMD", "redis-cli", "ping"]'
    if [[ -n "$REDIS_PASSWORD" ]]; then
        redis_cmd='redis-server --appendonly yes --requirepass "${REDIS_PASSWORD}"'
        redis_hc='["CMD-SHELL", "redis-cli -a \"$$REDIS_PASSWORD\" ping | grep -q PONG"]'
    fi

    local mongo_service=""
    local mongo_volume=""
    local mongo_dep=""
    if [[ "$ENABLE_MONGO" == "true" ]]; then
        local mongo_env=""
        local mongo_hc='["CMD-SHELL", "mongosh --quiet --eval \"db.runCommand({ ping: 1 }).ok\" localhost:27017/admin | grep -q 1"]'
        if [[ "$MONGO_AUTH_ENABLED" == "true" ]]; then
            mongo_env="$(cat <<'MEOF'
    environment:
      MONGO_INITDB_ROOT_USERNAME: "${MONGO_USERNAME}"
      MONGO_INITDB_ROOT_PASSWORD: "${MONGO_PASSWORD}"
      MONGO_INITDB_DATABASE: "${MONGO_DATABASE}"
MEOF
)"
        fi
        mongo_dep=$'    mongo:\n      condition: service_healthy'
        mongo_volume="  mongo_data:"
        mongo_service="$(cat <<MSEOF

  mongo:
    image: \${MONGO_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_mongo
    restart: unless-stopped
${mongo_env}
    volumes:
      - mongo_data:/data/db
${mongo_ports_block}
    healthcheck:
      test: ${mongo_hc}
      interval: 20s
      timeout: 10s
      retries: 5
      start_period: 20s
    networks:
      - backend_net
MSEOF
)"
    fi

    cat > "$target" <<EOF
name: \${DOCKER_PROJECT_NAME}

x-app-base: &app-base
  image: \${MANUTI_IMAGE}
  restart: unless-stopped
  working_dir: /var/www/html
  volumes:
    - assets_data:/var/www/html/public:ro
    - app_storage:/var/www/html/storage
    - ./.env.app:/var/www/html/.env:ro
  depends_on:
    mariadb:
      condition: service_healthy
    redis:
      condition: service_healthy
    minio:
      condition: service_healthy
${mongo_dep}

services:
  # ==========================================
  # CAPA 1: BALANCEADOR NGINX (frontend_net)
  # ==========================================
  lb:
    image: \${NGINX_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_lb
    restart: unless-stopped
    ports:
      - "\${HTTP_PORT}:80"
    volumes:
      - ./nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
      - ./logs/nginx:/var/log/nginx
      - assets_data:/var/www/html/public:ro
    depends_on:
$(printf '%b' "$lb_depends")
      - reverb
    healthcheck:
      test: ["CMD", "wget", "-qO-", "http://127.0.0.1/up"]
      interval: 30s
      timeout: 10s
      retries: 3
      start_period: 30s
    networks:
      - frontend_net

  # ==========================================
  # CAPA 2: APLICACIÓN (GHCR Self-Contained)
  # ==========================================
${web_services}
  reverb:
    <<: *app-base
    container_name: \${DOCKER_PROJECT_NAME}_reverb
    command: php artisan reverb:start --host=0.0.0.0 --port=\${REVERB_PORT}
    expose:
      - "\${REVERB_PORT}"
    healthcheck:
      test: ["CMD", "php", "-r", "exit(@fsockopen('127.0.0.1', ${REVERB_PORT}) ? 0 : 1);"]
      interval: 30s
      timeout: 10s
      retries: 3
    networks:
      - frontend_net
      - backend_net

  worker:
    <<: *app-base
    container_name: \${DOCKER_PROJECT_NAME}_horizon
    command: php artisan horizon
    stop_grace_period: 60s
    healthcheck:
      test: ["CMD", "php", "artisan", "horizon:status"]
      interval: 60s
      timeout: 10s
      retries: 3
    networks:
      - backend_net

  # ==========================================
  # CAPA 3: DATOS (backend_net)
  # ==========================================
  mariadb:
    image: \${MARIADB_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_mariadb
    restart: unless-stopped
    environment:
      MARIADB_ROOT_PASSWORD: "\${DB_ROOT_PASSWORD}"
      MARIADB_DATABASE: "\${DB_DATABASE}"
      MARIADB_USER: "\${DB_USERNAME}"
      MARIADB_PASSWORD: "\${DB_PASSWORD}"
    volumes:
      - mariadb_data:/var/lib/mysql
${db_ports_block}
    healthcheck:
      test: ["CMD-SHELL", "mariadb-admin ping -h 127.0.0.1 -u\"\$\$MARIADB_USER\" -p\"\$\$MARIADB_PASSWORD\" --silent"]
      interval: 10s
      timeout: 5s
      retries: 10
      start_period: 20s
    networks:
      - backend_net

  redis:
    image: \${REDIS_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_redis
    restart: unless-stopped
    environment:
      REDIS_PASSWORD: "\${REDIS_PASSWORD}"
    command: ${redis_cmd}
    volumes:
      - redis_data:/data
${redis_ports_block}
    healthcheck:
      test: ${redis_hc}
      interval: 10s
      timeout: 5s
      retries: 5
    networks:
      - backend_net
${mongo_service}

  minio:
    image: \${MINIO_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_minio
    restart: unless-stopped
    command: server /data --console-address ":\${MINIO_CONSOLE_PORT}"
    environment:
      MINIO_ROOT_USER: "\${MINIO_ROOT_USER}"
      MINIO_ROOT_PASSWORD: "\${MINIO_ROOT_PASSWORD}"
    volumes:
      - minio_data:/data
    ports:
      - "\${MINIO_PORT}:9000"
      - "\${MINIO_CONSOLE_PORT}:\${MINIO_CONSOLE_PORT}"
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://127.0.0.1:9000/minio/health/live"]
      interval: 15s
      timeout: 10s
      retries: 5
      start_period: 15s
    networks:
      - backend_net

  minio-init:
    image: \${MINIO_IMAGE}
    container_name: \${DOCKER_PROJECT_NAME}_minio_init
    depends_on:
      minio:
        condition: service_healthy
    entrypoint: ["/bin/sh", "-c"]
    command:
      - >
        until mc alias set local http://minio:9000 '\${MINIO_ROOT_USER}' '\${MINIO_ROOT_PASSWORD}'; do
          sleep 2;
        done;
        mc mb --ignore-existing local/\${MINIO_BUCKET};
        mc anonymous set download local/\${MINIO_BUCKET}/avatars || true;
        mc anonymous set download local/\${MINIO_BUCKET}/branding || true;
        mc anonymous set download local/\${MINIO_BUCKET}/architecture || true;
        echo 'MinIO bucket y políticas configuradas.';
    networks:
      - backend_net

networks:
  frontend_net:
    driver: bridge
  backend_net:
    driver: bridge

volumes:
  assets_data:
  app_storage:
  mariadb_data:
  redis_data:
  minio_data:
${mongo_volume}
EOF
    log_ok "Generado ${target}"
}

generate_upgrade_script() {
    local target="$1"
    cat > "$target" <<'EOF'
#!/usr/bin/env bash
# Actualiza Mañutí v13 a un nuevo tag publicado en ghcr.io
# Uso: sudo ./upgrade.sh v13.00.01
set -Eeuo pipefail

NEW_TAG="${1:-}"
[[ -n "$NEW_TAG" ]] || { echo "Uso: sudo $0 <nuevo-tag>  (ej. v13.00.01 o latest)" >&2; exit 1; }

STACK_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$STACK_DIR"

REPO="$(grep -E '^MANUTI_IMAGE=' .env | cut -d'=' -f2- | cut -d':' -f1)"
NEW_IMAGE="${REPO}:${NEW_TAG}"
echo "==> Actualizando MANUTI_IMAGE a ${NEW_IMAGE}"

sed -i "s|^MANUTI_IMAGE=.*|MANUTI_IMAGE=${NEW_IMAGE}|" .env
docker compose pull
docker compose up -d --remove-orphans
echo "==> Ejecutando migraciones pendientes..."
docker compose exec -T -u www-data web01 php artisan migrate --force
docker compose exec -T -u www-data web01 php artisan optimize:clear
docker compose restart reverb worker
docker compose ps
echo "==> Actualización completada a ${NEW_IMAGE}"
EOF
    chmod 755 "$target"
    log_ok "Generado script de actualización ${target}"
}

pull_and_start_stack() {
    log_section "Descargando imágenes desde GHCR / Docker Hub y levantando stack"
    cd "$STACK_DIR"

    docker compose pull \
        || die "Falló docker compose pull. Si el paquete en ghcr.io es privado, activa GHCR_AUTH_REQUIRED=true o ejecuta 'docker login ghcr.io'."

    docker compose up -d --remove-orphans \
        || die "Falló docker compose up -d."

    log_info "Esperando a que web01 sincronice assets en el volumen assets_data..."
    local retries=25
    while (( retries > 0 )); do
        if docker compose exec -T -u www-data web01 test -f /var/www/html/public/build/manifest.json >/dev/null 2>&1; then
            break
        fi
        sleep 2
        ((retries--))
    done

    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        local migrate_cmd="php artisan migrate --force"
        [[ "$RUN_SEEDER" == "true" ]] && migrate_cmd="${migrate_cmd} --seed"
        log_info "Ejecutando: ${migrate_cmd}"
        docker compose exec -T -u www-data web01 sh -c "$migrate_cmd" \
            || die "Fallaron las migraciones."
    fi

    log_info "Limpiando cachés y reiniciando Reverb y Horizon..."
    docker compose exec -T -u www-data web01 php artisan optimize:clear
    docker compose restart reverb worker

    log_info "Verificando healthcheck HTTP en http://127.0.0.1:${HTTP_PORT}/up ..."
    local health_ok="false"
    for _ in $(seq 1 15); do
        if curl -fsS "http://127.0.0.1:${HTTP_PORT}/up" >/dev/null 2>&1; then
            health_ok="true"
            break
        fi
        sleep 2
    done
    if [[ "$health_ok" == "true" ]]; then
        log_ok "Endpoint /up respondió 200 OK."
    else
        log_warn "Endpoint /up aún no responde 200 OK; revisa: docker compose logs -f lb web01"
    fi

    log_section "Estado final de contenedores"
    docker compose ps
    log_ok "Stack Mañutí v13 (GHCR) levantado correctamente."
    log_info "Acceso Web:        ${APP_URL}"
    log_info "Healthcheck:       ${APP_URL}/up"
    log_info "WebSockets:        ${APP_URL}/app/"
    log_info "Consola MinIO:     http://${SERVER_IP}:${MINIO_CONSOLE_PORT}"
    log_info "Stack en disco:    ${STACK_DIR}"
    log_info "Actualizar tag:    sudo ${STACK_DIR}/upgrade.sh <nuevo-tag>"
}

usage() {
    cat <<EOF
Uso: sudo bash $0 [opciones]

Opciones:
  -c, --config ARCHIVO     Cargar configuración desde archivo .conf
  -n, --non-interactive    Ejecutar sin preguntas (requiere --config)
      --dry-run            Solo generar docker-compose.yml, nginx y .env en ${SCRIPT_DIR}/logs/dry-run-*/ sin tocar Docker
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
        mkdir -p "${out_dir}/nginx" "${out_dir}/logs/nginx"
        generate_nginx_conf "${out_dir}/nginx/default.conf"
        generate_compose_env_file "${out_dir}/.env"
        generate_app_env_file "${out_dir}/.env.app"
        generate_compose_file "${out_dir}/docker-compose.yml"
        generate_upgrade_script "${out_dir}/upgrade.sh"
        log_ok "Dry-run completado. Archivos generados en: ${out_dir}"
        exit 0
    fi

    local proceed="true"
    if [[ "$NON_INTERACTIVE" != "true" ]]; then
        ask_yes_no proceed "¿Deseas continuar con la instalación desde GHCR?" "y"
        [[ "$proceed" == "true" ]] || { log_warn "Cancelado por el usuario."; exit 0; }
        local save_cfg="true"
        ask_yes_no save_cfg "¿Guardar configuración en ${SAVE_CONFIG_PATH}?" "y"
        [[ "$save_cfg" == "true" ]] && save_config_file "$SAVE_CONFIG_PATH"
    fi

    LOG_FILE="/var/log/manuti-ghrc-install-$(date +%Y%m%d-%H%M%S).log"
    exec > >(tee -a "$LOG_FILE") 2>&1

    ensure_host_dependencies
    install_docker_engine
    ghcr_login_if_needed

    mkdir -p "${STACK_DIR}/nginx" "${STACK_DIR}/logs/nginx"
    chmod 755 "$STACK_DIR" "${STACK_DIR}/nginx" "${STACK_DIR}/logs" "${STACK_DIR}/logs/nginx"

    generate_nginx_conf "${STACK_DIR}/nginx/default.conf"
    generate_compose_env_file "${STACK_DIR}/.env"
    generate_app_env_file "${STACK_DIR}/.env.app"
    generate_compose_file "${STACK_DIR}/docker-compose.yml"
    generate_upgrade_script "${STACK_DIR}/upgrade.sh"
    chmod 644 "${STACK_DIR}/nginx/default.conf" "${STACK_DIR}/docker-compose.yml"

    pull_and_start_stack

    log_info "Log completo: ${LOG_FILE}"
}

main "$@"
