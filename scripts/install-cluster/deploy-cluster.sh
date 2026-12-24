#!/usr/bin/env bash
# =============================================================================
# Mañutí - Orquestador de Instalación Distribuida (Multi-servidor)
# =============================================================================
# Despliega desde 1 solo equipo controlador un clúster completo en servidores
# Ubuntu recién instalados, reutilizando SIN MODIFICAR scripts/install/.
#
# Topología soportada por defecto:
#   - 3 Nodos Web (configurable)
#   - Balanceador (Nginx LB)
#   - MariaDB
#   - Redis
#   - MinIO (S3)
#   - MongoDB (gestionado o externo)
#   - Horizon (copia acotada de Mañutí solo para colas)
#   - Reverb  (copia acotada de Mañutí solo para WebSockets)
#
# Uso:
#   bash scripts/install-cluster/deploy-cluster.sh
#   bash scripts/install-cluster/deploy-cluster.sh --config scripts/install-cluster/cluster.conf
#   bash scripts/install-cluster/deploy-cluster.sh --config scripts/install-cluster/cluster.conf --non-interactive
#   bash scripts/install-cluster/deploy-cluster.sh --config scripts/install-cluster/cluster.conf --dry-run
# =============================================================================

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
INSTALLER_SRC="${REPO_ROOT}/scripts/install"

# Colores
C_RESET='\033[0m'
C_BOLD='\033[1m'
C_BLUE='\033[1;34m'
C_GREEN='\033[1;32m'
C_YELLOW='\033[1;33m'
C_RED='\033[1;31m'

log_info()    { printf '%b[INFO]%b %s\n' "$C_BLUE" "$C_RESET" "$*"; }
log_ok()      { printf '%b[OK]%b   %s\n' "$C_GREEN" "$C_RESET" "$*"; }
log_warn()    { printf '%b[WARN]%b %s\n' "$C_YELLOW" "$C_RESET" "$*"; }
log_error()   { printf '%b[ERR]%b  %s\n' "$C_RED" "$C_RESET" "$*" >&2; }
log_section() { printf '\n%b============================================================%b\n%b%s%b\n%b============================================================%b\n' "$C_BLUE" "$C_RESET" "$C_BOLD" "$*" "$C_RESET" "$C_BLUE" "$C_RESET"; }
die()         { log_error "$*"; exit 1; }

CONFIG_FILE=""
INVENTORY_FILE=""
NON_INTERACTIVE="false"
DRY_RUN="false"
SAVE_CONFIG_PATH="${SCRIPT_DIR}/cluster.conf"
RUN_ID="$(date +%Y%m%d-%H%M%S)"
RUN_DIR="${SCRIPT_DIR}/logs/${RUN_ID}"
CONF_OUT_DIR="${RUN_DIR}/configs"

# Credenciales por host cargadas desde servers.json (opcional)
declare -A HOST_USER=()
declare -A HOST_PORT=()
declare -A HOST_AUTH=()
declare -A HOST_PASS=()
declare -A HOST_SUDO=()
declare -A HOST_KEY=()
NEEDS_SSHPASS="false"

usage() {
    cat <<EOF
Uso: bash $0 [opciones]

Opciones:
  -c, --config ARCHIVO     Cargar configuración de clúster desde archivo
  -i, --inventory JSON     Cargar servidores (ip, user, password, type) desde JSON
  -n, --non-interactive    Ejecutar sin preguntas (requiere --config o --inventory)
  -d, --dry-run            Generar los .conf por servidor sin conectarse por SSH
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
            -i|--inventory)
                INVENTORY_FILE="${2:-}"
                [[ -f "$INVENTORY_FILE" ]] || die "No existe el archivo de inventario JSON: ${INVENTORY_FILE}"
                shift 2
                ;;
            -n|--non-interactive)
                NON_INTERACTIVE="true"
                shift
                ;;
            -d|--dry-run)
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

    if [[ "$NON_INTERACTIVE" == "true" && -z "$CONFIG_FILE" && -z "$INVENTORY_FILE" ]]; then
        die "El modo --non-interactive requiere especificar --config ARCHIVO o --inventory JSON."
    fi
}

rand_secret() {
    local len="${1:-24}"
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 "$(( len * 2 ))" | tr -dc 'A-Za-z0-9' | head -c "$len"
    else
        tr -dc 'A-Za-z0-9' </dev/urandom | head -c "$len"
    fi
}

generate_app_key() {
    if command -v openssl >/dev/null 2>&1; then
        printf 'base64:%s' "$(openssl rand -base64 32)"
    else
        printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 -w0)"
    fi
}

ask_text() {
    local var_name="$1"
    local prompt="$2"
    local default_val="${3:-}"
    local input=""
    if [[ -n "$default_val" ]]; then
        read -r -p "${prompt} [${default_val}]: " input
        input="${input:-$default_val}"
    else
        read -r -p "${prompt}: " input
    fi
    printf -v "$var_name" '%s' "$input"
}

ask_secret() {
    local var_name="$1"
    local prompt="$2"
    local default_val="${3:-}"
    local input=""
    if [[ -n "$default_val" ]]; then
        read -r -s -p "${prompt} [Enter = mantener/generada]: " input
        printf '\n'
        input="${input:-$default_val}"
    else
        read -r -s -p "${prompt}: " input
        printf '\n'
    fi
    printf -v "$var_name" '%s' "$input"
}

ask_yes_no() {
    local var_name="$1"
    local prompt="$2"
    local default_val="${3:-y}"
    local hint="s/N"
    [[ "$default_val" == "y" ]] && hint="S/n"
    local input=""
    read -r -p "${prompt} (${hint}): " input
    input="${input,,}"
    if [[ -z "$input" ]]; then
        [[ "$default_val" == "y" ]] && printf -v "$var_name" 'true' || printf -v "$var_name" 'false'
    elif [[ "$input" == "s" || "$input" == "si" || "$input" == "sí" || "$input" == "y" || "$input" == "yes" ]]; then
        printf -v "$var_name" 'true'
    else
        printf -v "$var_name" 'false'
    fi
}

set_defaults() {
    APP_USER="${APP_USER:-ubuntu}"
    APP_DIR="${APP_DIR:-/var/www/framedev13}"
    APP_CLONE_REPO="${APP_CLONE_REPO:-true}"
    APP_REPO_URL="${APP_REPO_URL:-https://github.com/activemediacdmx/Framedev12.git}"
    APP_BRANCH="${APP_BRANCH:-main}"
    APP_REPO_PRIVATE="${APP_REPO_PRIVATE:-false}"
    APP_REPO_PAT="${APP_REPO_PAT:-}"

    APP_NAME="${APP_NAME:-Mañutí v13}"
    APP_ENV="${APP_ENV:-production}"
    APP_DEBUG="${APP_DEBUG:-false}"
    APP_DOMAIN="${APP_DOMAIN:-}"
    APP_URL="${APP_URL:-}"
    APP_KEY="${APP_KEY:-}"
    TRUST_PROXIES="${TRUST_PROXIES:-*}"

    UPLOAD_MAX_FILESIZE="${UPLOAD_MAX_FILESIZE:-10M}"
    POST_MAX_SIZE="${POST_MAX_SIZE:-12M}"
    CLIENT_MAX_BODY_SIZE="${CLIENT_MAX_BODY_SIZE:-16M}"

    PHP_VERSION="${PHP_VERSION:-8.5}"
    NODE_VERSION_MAJOR="${NODE_VERSION_MAJOR:-22}"

    RUN_MIGRATIONS="${RUN_MIGRATIONS:-true}"
    RUN_SEEDER="${RUN_SEEDER:-true}"

    INVENTORY_FILE="${INVENTORY_FILE:-}"
    SSH_DEFAULT_USER="${SSH_DEFAULT_USER:-ubuntu}"
    SSH_DEFAULT_PORT="${SSH_DEFAULT_PORT:-22}"
    SSH_AUTH_MODE="${SSH_AUTH_MODE:-key}"
    SSH_KEY_PATH="${SSH_KEY_PATH:-${SCRIPT_DIR}/keys/id_ed25519_manuti}"
    SSH_AUTO_GENERATE_KEY="${SSH_AUTO_GENERATE_KEY:-true}"
    SSH_DEFAULT_PASSWORD="${SSH_DEFAULT_PASSWORD:-}"
    SUDO_DEFAULT_PASSWORD="${SUDO_DEFAULT_PASSWORD:-}"

    APPLY_UFW="${APPLY_UFW:-true}"
    MINIO_CONSOLE_ALLOW_CIDR="${MINIO_CONSOLE_ALLOW_CIDR:-}"
    SETUP_CD_BASTION="${SETUP_CD_BASTION:-true}"

    WEB_NODE_IPS="${WEB_NODE_IPS:-}"
    LB_IP="${LB_IP:-}"
    LB_PORT="${LB_PORT:-80}"
    LB_STICKY_METHOD="${LB_STICKY_METHOD:-least_conn}"

    MARIA_IP="${MARIA_IP:-}"
    REDIS_IP="${REDIS_IP:-}"
    MINIO_IP="${MINIO_IP:-}"
    HORIZON_IP="${HORIZON_IP:-}"
    REVERB_IP="${REVERB_IP:-}"
    MONGO_MANAGE="${MONGO_MANAGE:-true}"
    MONGO_IP="${MONGO_IP:-}"

    DB_PORT="${DB_PORT:-3306}"
    DB_DATABASE="${DB_DATABASE:-framedev_db}"
    DB_USERNAME="${DB_USERNAME:-framedev_user}"
    DB_PASSWORD="${DB_PASSWORD:-$(rand_secret 20)}"
    DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-$(rand_secret 20)}"
    DB_ALLOW_PREFLIGHT_GRANTS="${DB_ALLOW_PREFLIGHT_GRANTS:-false}"
    BACKUP_PREFLIGHT_TEMP_DATABASE="${BACKUP_PREFLIGHT_TEMP_DATABASE:-false}"

    REDIS_PORT="${REDIS_PORT:-6379}"
    REDIS_PASSWORD="${REDIS_PASSWORD:-$(rand_secret 24)}"

    MONGO_PORT="${MONGO_PORT:-27017}"
    MONGO_DATABASE="${MONGO_DATABASE:-framedev_logs}"
    MONGO_AUTH_ENABLED="${MONGO_AUTH_ENABLED:-true}"
    MONGO_USERNAME="${MONGO_USERNAME:-manuti_mongo}"
    MONGO_PASSWORD="${MONGO_PASSWORD:-$(rand_secret 20)}"

    MINIO_DATA_DIR="${MINIO_DATA_DIR:-/mnt/data}"
    MINIO_PORT="${MINIO_PORT:-9000}"
    MINIO_CONSOLE_PORT="${MINIO_CONSOLE_PORT:-9001}"
    MINIO_ROOT_USER="${MINIO_ROOT_USER:-minioadmin}"
    MINIO_ROOT_PASSWORD="${MINIO_ROOT_PASSWORD:-$(rand_secret 20)}"
    MINIO_BUCKET="${MINIO_BUCKET:-framedev-bucket}"

    REVERB_APP_ID="${REVERB_APP_ID:-148200}"
    REVERB_APP_KEY="${REVERB_APP_KEY:-$(rand_secret 20)}"
    REVERB_APP_SECRET="${REVERB_APP_SECRET:-$(rand_secret 32)}"
    REVERB_PORT="${REVERB_PORT:-8080}"
    REVERB_SCHEME="${REVERB_SCHEME:-http}"
    VITE_REVERB_PORT="${VITE_REVERB_PORT:-80}"
    VITE_REVERB_SCHEME="${VITE_REVERB_SCHEME:-http}"

    MAIL_MAILER="${MAIL_MAILER:-smtp}"
    MAIL_HOST="${MAIL_HOST:-sandbox.smtp.mailtrap.io}"
    MAIL_PORT="${MAIL_PORT:-2525}"
    MAIL_USERNAME="${MAIL_USERNAME:-}"
    MAIL_PASSWORD="${MAIL_PASSWORD:-}"
    MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-no-reply@framedev.com}"
}

load_inventory_json() {
    local json_file="$1"
    [[ -f "$json_file" ]] || die "No existe el archivo de inventario JSON: ${json_file}"
    command -v python3 >/dev/null 2>&1 || die "Se requiere 'python3' para leer ${json_file}."

    log_info "Cargando inventario de servidores desde ${json_file}..."
    local parsed
    parsed="$(python3 - "$json_file" <<'PY'
import json, shlex, sys

path = sys.argv[1]
with open(path, "r", encoding="utf-8") as f:
    data = json.load(f)

defaults = data.get("defaults", {}) or {}
servers = data.get("servers", []) or []

aliases = {
    "lb": "lb", "balanceador": "lb", "loadbalancer": "lb", "load_balancer": "lb",
    "web": "web", "nodo": "web", "node": "web", "app": "web",
    "db": "db", "maria": "db", "mariadb": "db", "mysql": "db",
    "redis": "redis",
    "mongo": "mongo", "mongodb": "mongo",
    "minio": "minio", "storage": "minio", "s3": "minio",
    "horizon": "horizon", "worker": "horizon",
    "reverb": "reverb", "realtime": "reverb", "ws": "reverb",
}

def emit(k, v):
    print(f"{k}={shlex.quote(str(v))}")

def emit_map(arr, key, val):
    print(f"{arr}[{shlex.quote(str(key))}]={shlex.quote(str(val))}")

def_user = defaults.get("user", "ubuntu")
def_port = defaults.get("port", 22)
def_auth = defaults.get("auth_mode", "password" if defaults.get("password") else "key")
def_pass = defaults.get("password", "")
def_sudo = defaults.get("sudo_password", "")
def_key = defaults.get("key_path", "")

emit("SSH_DEFAULT_USER", def_user)
emit("SSH_DEFAULT_PORT", def_port)
emit("SSH_AUTH_MODE", def_auth)
if def_pass:
    emit("SSH_DEFAULT_PASSWORD", def_pass)
if def_sudo:
    emit("SUDO_DEFAULT_PASSWORD", def_sudo)
if def_key:
    emit("SSH_KEY_PATH", def_key)

web_ips = []
needs_sshpass = (def_auth == "password")
has_mongo = False

for s in servers:
    raw_type = str(s.get("type", "")).strip().lower()
    role = aliases.get(raw_type)
    if not role:
        print(f"ERROR: tipo de servidor desconocido '{raw_type}' en {s}", file=sys.stderr)
        sys.exit(2)
    ip = str(s.get("ip", "")).strip()
    if not ip:
        print(f"ERROR: servidor '{s.get('name', role)}' sin IP", file=sys.stderr)
        sys.exit(2)

    user = s.get("user", def_user)
    port = s.get("port", def_port)
    pwd = s.get("password", def_pass)
    auth = s.get("auth_mode", "password" if s.get("password") else def_auth)
    sudo_pwd = s.get("sudo_password", def_sudo if def_sudo else (pwd if auth == "password" else ""))
    key_path = s.get("key_path", def_key)

    if auth == "password":
        needs_sshpass = True

    emit_map("HOST_USER", ip, user)
    emit_map("HOST_PORT", ip, port)
    emit_map("HOST_AUTH", ip, auth)
    emit_map("HOST_PASS", ip, pwd)
    emit_map("HOST_SUDO", ip, sudo_pwd)
    emit_map("HOST_KEY", ip, key_path)

    if role == "web":
        web_ips.append(ip)
    elif role == "lb":
        emit("LB_IP", ip)
    elif role == "db":
        emit("MARIA_IP", ip)
    elif role == "redis":
        emit("REDIS_IP", ip)
    elif role == "minio":
        emit("MINIO_IP", ip)
    elif role == "horizon":
        emit("HORIZON_IP", ip)
    elif role == "reverb":
        emit("REVERB_IP", ip)
    elif role == "mongo":
        emit("MONGO_IP", ip)
        has_mongo = True

if web_ips:
    emit("WEB_NODE_IPS", ",".join(web_ips))
emit("MONGO_MANAGE", "true" if has_mongo else "false")
emit("NEEDS_SSHPASS", "true" if needs_sshpass else "false")
PY
)" || die "Error al parsear el inventario JSON: ${json_file}"

    eval "$parsed"
    log_ok "Inventario JSON cargado (${WEB_NODE_IPS//,/ })."
}

host_user() { local h="$1"; printf '%s' "${HOST_USER[$h]:-$SSH_DEFAULT_USER}"; }
host_port() { local h="$1"; printf '%s' "${HOST_PORT[$h]:-$SSH_DEFAULT_PORT}"; }
host_auth() { local h="$1"; printf '%s' "${HOST_AUTH[$h]:-$SSH_AUTH_MODE}"; }
host_pass() { local h="$1"; printf '%s' "${HOST_PASS[$h]:-$SSH_DEFAULT_PASSWORD}"; }
host_sudo() { local h="$1"; printf '%s' "${HOST_SUDO[$h]:-$SUDO_DEFAULT_PASSWORD}"; }
host_key()  { local h="$1"; printf '%s' "${HOST_KEY[$h]:-$SSH_KEY_PATH}"; }

check_controller_deps() {
    [[ -d "$INSTALLER_SRC" && -f "${INSTALLER_SRC}/install.sh" ]] \
        || die "No se encontró el instalador base en ${INSTALLER_SRC}."

    [[ "$DRY_RUN" == "true" ]] && return 0

    local cmd
    for cmd in ssh scp tar; do
        command -v "$cmd" >/dev/null 2>&1 || die "Falta el comando '${cmd}' en este servidor controlador."
    done

    if [[ "$SSH_AUTH_MODE" == "password" || "$NEEDS_SSHPASS" == "true" ]] && ! command -v sshpass >/dev/null 2>&1; then
        log_warn "Se seleccionó autenticación SSH por contraseña pero 'sshpass' no está instalado."
        if command -v apt-get >/dev/null 2>&1; then
            local install_it="true"
            if [[ "$NON_INTERACTIVE" != "true" ]]; then
                ask_yes_no install_it "¿Deseas instalar 'sshpass' ahora con sudo apt-get?" "y"
            fi
            if [[ "$install_it" == "true" ]]; then
                sudo apt-get update && sudo apt-get install -y sshpass
            else
                die "Instala 'sshpass' o usa SSH_AUTH_MODE=key."
            fi
        else
            die "Instala 'sshpass' manualmente o usa SSH_AUTH_MODE=key."
        fi
    fi

    if [[ "$SSH_AUTH_MODE" == "key" && ! -f "$SSH_KEY_PATH" ]]; then
        if [[ "$SSH_AUTO_GENERATE_KEY" == "true" ]]; then
            command -v ssh-keygen >/dev/null 2>&1 || die "Falta 'ssh-keygen' para generar la llave SSH."
            mkdir -p "$(dirname "$SSH_KEY_PATH")"
            chmod 700 "$(dirname "$SSH_KEY_PATH")"
            log_info "Generando llave SSH dedicada (ed25519) en ${SSH_KEY_PATH}..."
            ssh-keygen -t ed25519 -N "" -C "manuti-cluster-deploy" -f "$SSH_KEY_PATH" >/dev/null
            chmod 600 "$SSH_KEY_PATH"
            chmod 644 "${SSH_KEY_PATH}.pub"
            log_ok "Llave SSH generada. Pública: ${SSH_KEY_PATH}.pub"
        else
            die "No existe la llave SSH: ${SSH_KEY_PATH}"
        fi
    fi
}

collect_cluster_config() {
    if [[ -n "$INVENTORY_FILE" ]]; then
        log_section "1-2/5 Acceso SSH e inventario cargados desde ${INVENTORY_FILE}"
        log_info "Se usarán las IPs, usuarios, contraseñas SSH y tipos del JSON."
        ask_yes_no APPLY_UFW "¿Aplicar reglas de firewall UFW automáticamente al finalizar (Fase 4)?" "y"
        ask_yes_no SETUP_CD_BASTION "¿Configurar deploy automatizado (deploy.sh + .env.master + llave) en el Balanceador (Fase 5)?" "y"
    else
        log_section "1/5 Acceso SSH a los servidores destino"
        ask_text SSH_DEFAULT_USER "Usuario SSH común en los servidores Ubuntu" "$SSH_DEFAULT_USER"
        ask_text SSH_DEFAULT_PORT "Puerto SSH" "$SSH_DEFAULT_PORT"

        local auth_choice=""
        printf 'Modo de autenticación SSH:\n  1) Llave SSH (recomendado)\n  2) Contraseña (requiere sshpass)\n'
        read -r -p "Elige [1]: " auth_choice
        auth_choice="${auth_choice:-1}"
        if [[ "$auth_choice" == "2" ]]; then
            SSH_AUTH_MODE="password"
            ask_secret SSH_DEFAULT_PASSWORD "Contraseña SSH común" "$SSH_DEFAULT_PASSWORD"
            ask_secret SUDO_DEFAULT_PASSWORD "Contraseña sudo (Enter = misma que SSH)" "$SSH_DEFAULT_PASSWORD"
        else
            SSH_AUTH_MODE="key"
            ask_text SSH_KEY_PATH "Ruta de la llave privada SSH (si no existe se creará)" "$SSH_KEY_PATH"
            ask_yes_no SSH_AUTO_GENERATE_KEY "¿Generar llave ed25519 automáticamente si no existe?" "y"
            if [[ "$SSH_DEFAULT_USER" != "root" ]]; then
                ask_secret SUDO_DEFAULT_PASSWORD "Contraseña sudo (vacío si tiene NOPASSWD)" "$SUDO_DEFAULT_PASSWORD"
            fi
        fi

        ask_yes_no APPLY_UFW "¿Aplicar reglas de firewall UFW automáticamente al finalizar (Fase 4)?" "y"
        ask_yes_no SETUP_CD_BASTION "¿Configurar deploy automatizado (deploy.sh + .env.master + llave) en el Balanceador (Fase 5)?" "y"

        log_section "2/5 Inventario del clúster (IPs de Ubuntu recién instalados)"
        local node_count="3"
        ask_text node_count "¿Cuántos nodos web Mañutí deseas desplegar?" "3"
        if ! [[ "$node_count" =~ ^[0-9]+$ ]] || (( node_count < 1 )); then
            die "El número de nodos debe ser un entero >= 1."
        fi

        local nodes_arr=()
        local i nip
        for (( i=1; i<=node_count; i++ )); do
            ask_text nip "IP del Nodo Web ${i}" ""
            [[ -n "$nip" ]] || die "La IP del Nodo Web ${i} es obligatoria."
            nodes_arr+=("$nip")
        done
        WEB_NODE_IPS="$(IFS=,; echo "${nodes_arr[*]}")"

        ask_text LB_IP "IP del Balanceador Nginx" "$LB_IP"
        ask_text LB_PORT "Puerto HTTP del Balanceador Nginx" "$LB_PORT"
        ask_text MARIA_IP "IP del servidor MariaDB" "$MARIA_IP"
        ask_text REDIS_IP "IP del servidor Redis" "$REDIS_IP"
        ask_text MINIO_IP "IP del servidor MinIO (S3)" "$MINIO_IP"
        ask_text HORIZON_IP "IP del servidor Horizon (worker de colas)" "$HORIZON_IP"
        ask_text REVERB_IP "IP del servidor Reverb (WebSockets)" "$REVERB_IP"

        ask_yes_no MONGO_MANAGE "¿Instalar MongoDB en un servidor dedicado? (n = usar MongoDB existente)" "y"
        ask_text MONGO_IP "IP del servidor MongoDB" "$MONGO_IP"
    fi

    log_section "3/5 Aplicación Mañutí y repositorio"
    ask_text APP_USER "Usuario Linux dueño de la app en nodos/workers" "$SSH_DEFAULT_USER"
    ask_text APP_DIR "Directorio de instalación" "$APP_DIR"
    ask_text APP_REPO_URL "URL del repositorio Git" "$APP_REPO_URL"
    ask_text APP_BRANCH "Rama a desplegar" "$APP_BRANCH"
    ask_yes_no APP_REPO_PRIVATE "¿El repositorio es privado?" "n"
    if [[ "$APP_REPO_PRIVATE" == "true" ]]; then
        ask_secret APP_REPO_PAT "Personal Access Token (PAT) de Git" "$APP_REPO_PAT"
    fi

    ask_text APP_NAME "Nombre de la aplicación" "$APP_NAME"
    ask_text APP_DOMAIN "Dominio o IP pública del Balanceador" "$LB_IP"
    APP_URL="http://${APP_DOMAIN}"
    ask_text APP_URL "URL completa de acceso (http:// o https://)" "$APP_URL"
    TRUST_PROXIES="$LB_IP"
    ask_text TRUST_PROXIES "TRUST_PROXIES (IP del LB o * si también hay Cloudflare)" "$TRUST_PROXIES"

    if [[ "$APP_URL" == https://* ]]; then
        VITE_REVERB_SCHEME="https"
        VITE_REVERB_PORT="443"
    else
        VITE_REVERB_SCHEME="http"
        VITE_REVERB_PORT="80"
    fi

    ask_text UPLOAD_MAX_FILESIZE "PHP upload_max_filesize" "$UPLOAD_MAX_FILESIZE"
    ask_text POST_MAX_SIZE "PHP post_max_size" "$POST_MAX_SIZE"
    ask_text CLIENT_MAX_BODY_SIZE "Nginx client_max_body_size" "$CLIENT_MAX_BODY_SIZE"

    ask_yes_no RUN_MIGRATIONS "¿Ejecutar migraciones en nodo-1?" "y"
    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        ask_yes_no RUN_SEEDER "¿Ejecutar seeders iniciales en nodo-1 (--seed)?" "y"
    else
        RUN_SEEDER="false"
    fi

    log_section "4/5 Credenciales compartidas de servicios de datos"
    ask_text DB_DATABASE "MariaDB: nombre de la base de datos" "$DB_DATABASE"
    ask_text DB_USERNAME "MariaDB: usuario de la aplicación" "$DB_USERNAME"
    ask_secret DB_PASSWORD "MariaDB: contraseña del usuario" "$DB_PASSWORD"
    ask_secret DB_ROOT_PASSWORD "MariaDB: contraseña de root" "$DB_ROOT_PASSWORD"

    ask_secret REDIS_PASSWORD "Redis: contraseña compartida" "$REDIS_PASSWORD"

    ask_text MONGO_DATABASE "MongoDB: base de datos de logs" "$MONGO_DATABASE"
    ask_yes_no MONGO_AUTH_ENABLED "¿Usar autenticación en MongoDB?" "y"
    if [[ "$MONGO_AUTH_ENABLED" == "true" ]]; then
        ask_text MONGO_USERNAME "MongoDB: usuario (authSource=admin)" "$MONGO_USERNAME"
        ask_secret MONGO_PASSWORD "MongoDB: contraseña" "$MONGO_PASSWORD"
    else
        MONGO_USERNAME=""
        MONGO_PASSWORD=""
    fi

    ask_text MINIO_DATA_DIR "MinIO: directorio de almacenamiento" "$MINIO_DATA_DIR"
    ask_text MINIO_BUCKET "MinIO: nombre del bucket" "$MINIO_BUCKET"
    ask_text MINIO_ROOT_USER "MinIO: usuario / Access Key" "$MINIO_ROOT_USER"
    ask_secret MINIO_ROOT_PASSWORD "MinIO: contraseña / Secret Key" "$MINIO_ROOT_PASSWORD"

    log_section "5/5 Reverb y correo SMTP (opcional)"
    ask_text REVERB_APP_ID "Reverb: REVERB_APP_ID" "$REVERB_APP_ID"
    ask_text REVERB_APP_KEY "Reverb: REVERB_APP_KEY" "$REVERB_APP_KEY"
    ask_secret REVERB_APP_SECRET "Reverb: REVERB_APP_SECRET" "$REVERB_APP_SECRET"
    ask_text VITE_REVERB_SCHEME "Reverb esquema público navegador (http/https)" "$VITE_REVERB_SCHEME"
    ask_text VITE_REVERB_PORT "Reverb puerto público navegador (80/443)" "$VITE_REVERB_PORT"

    local cfg_mail=""
    ask_yes_no cfg_mail "¿Configurar SMTP ahora?" "n"
    if [[ "$cfg_mail" == "true" ]]; then
        ask_text MAIL_HOST "MAIL_HOST" "$MAIL_HOST"
        ask_text MAIL_PORT "MAIL_PORT" "$MAIL_PORT"
        ask_text MAIL_USERNAME "MAIL_USERNAME" "$MAIL_USERNAME"
        ask_secret MAIL_PASSWORD "MAIL_PASSWORD" "$MAIL_PASSWORD"
        ask_text MAIL_FROM_ADDRESS "MAIL_FROM_ADDRESS" "$MAIL_FROM_ADDRESS"
    fi
}

validate_cluster_config() {
    [[ -n "$WEB_NODE_IPS" ]] || die "WEB_NODE_IPS no puede estar vacío."
    [[ -n "$LB_IP" ]] || die "LB_IP no puede estar vacío."
    [[ -n "$MARIA_IP" ]] || die "MARIA_IP no puede estar vacío."
    [[ -n "$REDIS_IP" ]] || die "REDIS_IP no puede estar vacío."
    [[ -n "$MINIO_IP" ]] || die "MINIO_IP no puede estar vacío."
    [[ -n "$HORIZON_IP" ]] || die "HORIZON_IP no puede estar vacío."
    [[ -n "$REVERB_IP" ]] || die "REVERB_IP no puede estar vacío."
    [[ -n "$MONGO_IP" ]] || die "MONGO_IP no puede estar vacío."

    [[ -n "$APP_DOMAIN" ]] || APP_DOMAIN="$LB_IP"
    [[ -n "$APP_URL" ]] || APP_URL="http://${APP_DOMAIN}"
    [[ -n "$APP_KEY" ]] || APP_KEY="$(generate_app_key)"
    if [[ -z "$MINIO_CONSOLE_ALLOW_CIDR" && "$MINIO_IP" =~ ^([0-9]+\.[0-9]+\.[0-9]+)\.[0-9]+$ ]]; then
        MINIO_CONSOLE_ALLOW_CIDR="${BASH_REMATCH[1]}.0/24"
    fi
    [[ -n "$SUDO_DEFAULT_PASSWORD" && "$SSH_AUTH_MODE" == "password" ]] || {
        [[ -z "$SUDO_DEFAULT_PASSWORD" && "$SSH_AUTH_MODE" == "password" ]] && SUDO_DEFAULT_PASSWORD="$SSH_DEFAULT_PASSWORD"
    }
    return 0
}

save_cluster_config() {
    local path="$1"
    umask 077
    cat > "$path" <<EOF
# Configuración del clúster Mañutí generada el $(date -Iseconds)
APP_USER=$(printf '%q' "$APP_USER")
APP_DIR=$(printf '%q' "$APP_DIR")
APP_CLONE_REPO=$(printf '%q' "$APP_CLONE_REPO")
APP_REPO_URL=$(printf '%q' "$APP_REPO_URL")
APP_BRANCH=$(printf '%q' "$APP_BRANCH")
APP_REPO_PRIVATE=$(printf '%q' "$APP_REPO_PRIVATE")
APP_REPO_PAT=$(printf '%q' "$APP_REPO_PAT")

APP_NAME=$(printf '%q' "$APP_NAME")
APP_ENV=$(printf '%q' "$APP_ENV")
APP_DEBUG=$(printf '%q' "$APP_DEBUG")
APP_DOMAIN=$(printf '%q' "$APP_DOMAIN")
APP_URL=$(printf '%q' "$APP_URL")
APP_KEY=$(printf '%q' "$APP_KEY")
TRUST_PROXIES=$(printf '%q' "$TRUST_PROXIES")

UPLOAD_MAX_FILESIZE=$(printf '%q' "$UPLOAD_MAX_FILESIZE")
POST_MAX_SIZE=$(printf '%q' "$POST_MAX_SIZE")
CLIENT_MAX_BODY_SIZE=$(printf '%q' "$CLIENT_MAX_BODY_SIZE")

PHP_VERSION=$(printf '%q' "$PHP_VERSION")
NODE_VERSION_MAJOR=$(printf '%q' "$NODE_VERSION_MAJOR")
RUN_MIGRATIONS=$(printf '%q' "$RUN_MIGRATIONS")
RUN_SEEDER=$(printf '%q' "$RUN_SEEDER")

SSH_DEFAULT_USER=$(printf '%q' "$SSH_DEFAULT_USER")
SSH_DEFAULT_PORT=$(printf '%q' "$SSH_DEFAULT_PORT")
SSH_AUTH_MODE=$(printf '%q' "$SSH_AUTH_MODE")
SSH_KEY_PATH=$(printf '%q' "$SSH_KEY_PATH")
SSH_AUTO_GENERATE_KEY=$(printf '%q' "$SSH_AUTO_GENERATE_KEY")
SSH_DEFAULT_PASSWORD=$(printf '%q' "$SSH_DEFAULT_PASSWORD")
SUDO_DEFAULT_PASSWORD=$(printf '%q' "$SUDO_DEFAULT_PASSWORD")
APPLY_UFW=$(printf '%q' "$APPLY_UFW")
MINIO_CONSOLE_ALLOW_CIDR=$(printf '%q' "$MINIO_CONSOLE_ALLOW_CIDR")
SETUP_CD_BASTION=$(printf '%q' "$SETUP_CD_BASTION")

WEB_NODE_IPS=$(printf '%q' "$WEB_NODE_IPS")
LB_IP=$(printf '%q' "$LB_IP")
LB_PORT=$(printf '%q' "$LB_PORT")
LB_STICKY_METHOD=$(printf '%q' "$LB_STICKY_METHOD")
MARIA_IP=$(printf '%q' "$MARIA_IP")
REDIS_IP=$(printf '%q' "$REDIS_IP")
MINIO_IP=$(printf '%q' "$MINIO_IP")
HORIZON_IP=$(printf '%q' "$HORIZON_IP")
REVERB_IP=$(printf '%q' "$REVERB_IP")
MONGO_MANAGE=$(printf '%q' "$MONGO_MANAGE")
MONGO_IP=$(printf '%q' "$MONGO_IP")

DB_PORT=$(printf '%q' "$DB_PORT")
DB_DATABASE=$(printf '%q' "$DB_DATABASE")
DB_USERNAME=$(printf '%q' "$DB_USERNAME")
DB_PASSWORD=$(printf '%q' "$DB_PASSWORD")
DB_ROOT_PASSWORD=$(printf '%q' "$DB_ROOT_PASSWORD")
DB_ALLOW_PREFLIGHT_GRANTS=$(printf '%q' "$DB_ALLOW_PREFLIGHT_GRANTS")
BACKUP_PREFLIGHT_TEMP_DATABASE=$(printf '%q' "$BACKUP_PREFLIGHT_TEMP_DATABASE")

REDIS_PORT=$(printf '%q' "$REDIS_PORT")
REDIS_PASSWORD=$(printf '%q' "$REDIS_PASSWORD")

MONGO_PORT=$(printf '%q' "$MONGO_PORT")
MONGO_DATABASE=$(printf '%q' "$MONGO_DATABASE")
MONGO_AUTH_ENABLED=$(printf '%q' "$MONGO_AUTH_ENABLED")
MONGO_USERNAME=$(printf '%q' "$MONGO_USERNAME")
MONGO_PASSWORD=$(printf '%q' "$MONGO_PASSWORD")

MINIO_DATA_DIR=$(printf '%q' "$MINIO_DATA_DIR")
MINIO_PORT=$(printf '%q' "$MINIO_PORT")
MINIO_CONSOLE_PORT=$(printf '%q' "$MINIO_CONSOLE_PORT")
MINIO_ROOT_USER=$(printf '%q' "$MINIO_ROOT_USER")
MINIO_ROOT_PASSWORD=$(printf '%q' "$MINIO_ROOT_PASSWORD")
MINIO_BUCKET=$(printf '%q' "$MINIO_BUCKET")

REVERB_APP_ID=$(printf '%q' "$REVERB_APP_ID")
REVERB_APP_KEY=$(printf '%q' "$REVERB_APP_KEY")
REVERB_APP_SECRET=$(printf '%q' "$REVERB_APP_SECRET")
REVERB_PORT=$(printf '%q' "$REVERB_PORT")
REVERB_SCHEME=$(printf '%q' "$REVERB_SCHEME")
VITE_REVERB_PORT=$(printf '%q' "$VITE_REVERB_PORT")
VITE_REVERB_SCHEME=$(printf '%q' "$VITE_REVERB_SCHEME")

MAIL_MAILER=$(printf '%q' "$MAIL_MAILER")
MAIL_HOST=$(printf '%q' "$MAIL_HOST")
MAIL_PORT=$(printf '%q' "$MAIL_PORT")
MAIL_USERNAME=$(printf '%q' "$MAIL_USERNAME")
MAIL_PASSWORD=$(printf '%q' "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(printf '%q' "$MAIL_FROM_ADDRESS")
EOF
    chmod 600 "$path"
    log_ok "Configuración guardada en ${path} (permisos 600)."
}

# Genera el archivo .conf compatible con scripts/install/install.sh
write_role_conf() {
    local role_name="$1"
    local components="$2"
    local run_mig="$3"
    local run_seed="$4"
    local out_file="${CONF_OUT_DIR}/${role_name}.conf"

    # Construir lista LB_NODES a partir de WEB_NODE_IPS
    local lb_nodes_csv=""
    local ip
    for ip in ${WEB_NODE_IPS//,/ }; do
        ip="${ip// /}"
        [[ -n "$ip" ]] && lb_nodes_csv="${lb_nodes_csv:+${lb_nodes_csv},}${ip}:80"
    done

    local minio_url="http://${MINIO_IP}:${MINIO_PORT}"
    local minio_pub="${minio_url}/${MINIO_BUCKET}"

    umask 077
    cat > "$out_file" <<EOF
# Generado automáticamente por deploy-cluster.sh para rol: ${role_name}
INSTALL_MODE=distribuido
SELECTED_COMPONENTS=(${components})

APP_USER=$(printf '%q' "$APP_USER")
APP_DIR=$(printf '%q' "$APP_DIR")
APP_CLONE_REPO=$(printf '%q' "$APP_CLONE_REPO")
APP_REPO_URL=$(printf '%q' "$APP_REPO_URL")
APP_BRANCH=$(printf '%q' "$APP_BRANCH")
APP_REPO_PRIVATE=$(printf '%q' "$APP_REPO_PRIVATE")
APP_REPO_PAT=$(printf '%q' "$APP_REPO_PAT")

APP_NAME=$(printf '%q' "$APP_NAME")
APP_ENV=$(printf '%q' "$APP_ENV")
APP_DEBUG=$(printf '%q' "$APP_DEBUG")
APP_DOMAIN=$(printf '%q' "$APP_DOMAIN")
APP_URL=$(printf '%q' "$APP_URL")
TRUST_PROXIES=$(printf '%q' "$TRUST_PROXIES")

UPLOAD_MAX_FILESIZE=$(printf '%q' "$UPLOAD_MAX_FILESIZE")
POST_MAX_SIZE=$(printf '%q' "$POST_MAX_SIZE")
CLIENT_MAX_BODY_SIZE=$(printf '%q' "$CLIENT_MAX_BODY_SIZE")
PHP_VERSION=$(printf '%q' "$PHP_VERSION")
NODE_VERSION_MAJOR=$(printf '%q' "$NODE_VERSION_MAJOR")

DB_HOST=$(printf '%q' "$MARIA_IP")
DB_PORT=$(printf '%q' "$DB_PORT")
DB_DATABASE=$(printf '%q' "$DB_DATABASE")
DB_USERNAME=$(printf '%q' "$DB_USERNAME")
DB_PASSWORD=$(printf '%q' "$DB_PASSWORD")
DB_ROOT_PASSWORD=$(printf '%q' "$DB_ROOT_PASSWORD")
DB_BIND_ADDRESS=0.0.0.0
DB_ALLOW_PREFLIGHT_GRANTS=$(printf '%q' "$DB_ALLOW_PREFLIGHT_GRANTS")
BACKUP_PREFLIGHT_TEMP_DATABASE=$(printf '%q' "$BACKUP_PREFLIGHT_TEMP_DATABASE")

REDIS_HOST=$(printf '%q' "$REDIS_IP")
REDIS_PORT=$(printf '%q' "$REDIS_PORT")
REDIS_PASSWORD=$(printf '%q' "$REDIS_PASSWORD")
REDIS_BIND_ADDRESS=0.0.0.0

MONGO_HOST=$(printf '%q' "$MONGO_IP")
MONGO_PORT=$(printf '%q' "$MONGO_PORT")
MONGO_DATABASE=$(printf '%q' "$MONGO_DATABASE")
MONGO_AUTH_ENABLED=$(printf '%q' "$MONGO_AUTH_ENABLED")
MONGO_USERNAME=$(printf '%q' "$MONGO_USERNAME")
MONGO_PASSWORD=$(printf '%q' "$MONGO_PASSWORD")
MONGO_BIND_ADDRESS=0.0.0.0

MINIO_DATA_DIR=$(printf '%q' "$MINIO_DATA_DIR")
MINIO_PORT=$(printf '%q' "$MINIO_PORT")
MINIO_CONSOLE_PORT=$(printf '%q' "$MINIO_CONSOLE_PORT")
MINIO_ROOT_USER=$(printf '%q' "$MINIO_ROOT_USER")
MINIO_ROOT_PASSWORD=$(printf '%q' "$MINIO_ROOT_PASSWORD")
MINIO_BUCKET=$(printf '%q' "$MINIO_BUCKET")
MINIO_SERVER_URL=$(printf '%q' "$minio_url")
MINIO_ENDPOINT=$(printf '%q' "$minio_url")
MINIO_PUBLIC_URL=$(printf '%q' "$minio_pub")

REVERB_APP_ID=$(printf '%q' "$REVERB_APP_ID")
REVERB_APP_KEY=$(printf '%q' "$REVERB_APP_KEY")
REVERB_APP_SECRET=$(printf '%q' "$REVERB_APP_SECRET")
REVERB_HOST=$(printf '%q' "$REVERB_IP")
REVERB_PORT=$(printf '%q' "$REVERB_PORT")
REVERB_SCHEME=$(printf '%q' "$REVERB_SCHEME")
VITE_REVERB_HOST=$(printf '%q' "$APP_DOMAIN")
VITE_REVERB_PORT=$(printf '%q' "$VITE_REVERB_PORT")
VITE_REVERB_SCHEME=$(printf '%q' "$VITE_REVERB_SCHEME")

MAIL_MAILER=$(printf '%q' "$MAIL_MAILER")
MAIL_HOST=$(printf '%q' "$MAIL_HOST")
MAIL_PORT=$(printf '%q' "$MAIL_PORT")
MAIL_USERNAME=$(printf '%q' "$MAIL_USERNAME")
MAIL_PASSWORD=$(printf '%q' "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(printf '%q' "$MAIL_FROM_ADDRESS")

RUN_MIGRATIONS=$(printf '%q' "$run_mig")
RUN_SEEDER=$(printf '%q' "$run_seed")

LB_DOMAIN=$(printf '%q' "$APP_DOMAIN")
LB_PORT=$(printf '%q' "$LB_PORT")
LB_NODES=$(printf '%q' "$lb_nodes_csv")
LB_REVERB_NODES=$(printf '%q' "${REVERB_IP}:${REVERB_PORT}")
LB_STICKY_METHOD=$(printf '%q' "$LB_STICKY_METHOD")
EOF
    chmod 600 "$out_file"
}

ssh_base_opts() {
    local port="${1:-$SSH_DEFAULT_PORT}"
    printf '%s\n' \
        -p "$port" \
        -o StrictHostKeyChecking=accept-new \
        -o ConnectTimeout=15 \
        -o ServerAliveInterval=30 \
        -o ServerAliveCountMax=6
}

run_ssh() {
    local host="$1"
    shift
    local user port auth pass key
    user="$(host_user "$host")"
    port="$(host_port "$host")"
    auth="$(host_auth "$host")"
    pass="$(host_pass "$host")"
    key="$(host_key "$host")"
    local opts=()
    mapfile -t opts < <(ssh_base_opts "$port")
    if [[ "$auth" == "password" ]]; then
        SSHPASS="$pass" sshpass -e ssh "${opts[@]}" "${user}@${host}" "$@"
    else
        ssh -i "$key" "${opts[@]}" "${user}@${host}" "$@"
    fi
}

run_scp() {
    local src="$1"
    local host="$2"
    local dst="$3"
    local user port auth pass key
    user="$(host_user "$host")"
    port="$(host_port "$host")"
    auth="$(host_auth "$host")"
    pass="$(host_pass "$host")"
    key="$(host_key "$host")"
    local opts=(
        -P "$port"
        -o StrictHostKeyChecking=accept-new
        -o ConnectTimeout=15
    )
    if [[ "$auth" == "password" ]]; then
        SSHPASS="$pass" sshpass -e scp "${opts[@]}" "$src" "${user}@${host}:${dst}"
    else
        scp -i "$key" "${opts[@]}" "$src" "${user}@${host}:${dst}"
    fi
}

deploy_host() {
    local role_name="$1"
    local host="$2"
    local sync_app_key="$3"
    local log_file="${RUN_DIR}/${role_name}.log"
    local conf_file="${CONF_OUT_DIR}/${role_name}.conf"
    local bundle_file="${RUN_DIR}/manuti-install.tar.gz"
    local remote_dir="/tmp/manuti-cluster-install-${role_name}"

    log_info "[${role_name}] Iniciando despliegue en ${host} (log: ${log_file})"

    local rc=0
    if {
        printf '=== [%s] %s @ %s ===\n' "$(date -Iseconds)" "$role_name" "$host"

        # 1. Preparar carpeta temporal en destino y subir copia intacta de scripts/install + .conf
        printf '--- [%s] Paso 1/3: Preparando directorio remoto por SSH (%s) ---\n' "$(date -Iseconds)" "$host"
        run_ssh "$host" "rm -rf '${remote_dir}' && mkdir -p '${remote_dir}'"
        printf '--- [%s] Paso 2/3: Subiendo instalador y configuración ---\n' "$(date -Iseconds)"
        run_scp "$bundle_file" "$host" "${remote_dir}/installer.tar.gz"
        run_scp "$conf_file" "$host" "${remote_dir}/role.conf"

        # 2. Script remoto que descomprime, ejecuta install.sh y opcionalmente sincroniza APP_KEY
        local remote_runner
        remote_runner="$(cat <<'EOFR'
set -Eeuo pipefail
REMOTE_DIR="$1"
SYNC_KEY="$2"
APP_KEY_VAL="$3"
APP_DIR_VAL="$4"
APP_USER_VAL="$5"
ROLE_NAME="$6"

cd "$REMOTE_DIR"
tar -xzf installer.tar.gz
chmod 600 role.conf

bash "${REMOTE_DIR}/install/install.sh" --config "${REMOTE_DIR}/role.conf" --non-interactive

if [[ "$SYNC_KEY" == "true" && -f "${APP_DIR_VAL}/.env" ]]; then
    if grep -qE '^APP_KEY=' "${APP_DIR_VAL}/.env"; then
        sed -i "s|^APP_KEY=.*|APP_KEY=${APP_KEY_VAL}|" "${APP_DIR_VAL}/.env"
    else
        printf '\nAPP_KEY=%s\n' "$APP_KEY_VAL" >> "${APP_DIR_VAL}/.env"
    fi
    chown "${APP_USER_VAL}:www-data" "${APP_DIR_VAL}/.env"
    chmod 640 "${APP_DIR_VAL}/.env"
    su - "$APP_USER_VAL" -s /bin/bash -c "cd '${APP_DIR_VAL}' && php artisan optimize:clear" || true
    if command -v supervisorctl >/dev/null 2>&1 && systemctl is-active --quiet supervisor; then
        supervisorctl restart all || true
    fi
    if systemctl is-active --quiet nginx; then
        systemctl reload nginx || true
    fi
fi

rm -rf "$REMOTE_DIR"
echo "=== [${ROLE_NAME}] COMPLETADO ==="
EOFR
)"

        local b64_runner
        b64_runner="$(printf '%s' "$remote_runner" | base64 -w0)"
        local cmd_args
        cmd_args="$(printf '%q ' "$remote_dir" "$sync_app_key" "$APP_KEY" "$APP_DIR" "$APP_USER" "$role_name")"

        local h_user h_sudo
        h_user="$(host_user "$host")"
        h_sudo="$(host_sudo "$host")"
        printf '--- [%s] Paso 3/3: Ejecutando install.sh remoto (usuario=%s) ---\n' "$(date -Iseconds)" "$h_user"
        if [[ "$h_user" == "root" ]]; then
            run_ssh "$host" "printf '%s' '${b64_runner}' | base64 -d > '${remote_dir}/run.sh' && bash '${remote_dir}/run.sh' ${cmd_args}"
        else
            if [[ -n "$h_sudo" ]]; then
                printf '%s\n' "$h_sudo" | run_ssh "$host" \
                    "printf '%s' '${b64_runner}' | base64 -d > '${remote_dir}/run.sh' && sudo -S -p '' bash '${remote_dir}/run.sh' ${cmd_args}"
            else
                run_ssh "$host" \
                    "printf '%s' '${b64_runner}' | base64 -d > '${remote_dir}/run.sh' && sudo bash '${remote_dir}/run.sh' ${cmd_args}"
            fi
        fi
    } >"$log_file" 2>&1; then
        rc=0
    else
        rc=$?
    fi

    if (( rc == 0 )); then
        log_ok "[${role_name}] Despliegue completado en ${host}."
    else
        log_error "[${role_name}] FALLÓ (exit ${rc}) en ${host}. Revisa el log: ${log_file}"
        tail -n 25 "$log_file" >&2 || true
    fi
    return "$rc"
}

wait_pids() {
    local -n pids_ref=$1
    local -n names_ref=$2
    local failed=0
    local total=${#pids_ref[@]}
    local -a done_flags=()
    local i
    for (( i=0; i<total; i++ )); do
        done_flags[i]=0
    done

    local last_report
    last_report="$(date +%s)"
    while true; do
        local remaining=0
        local running_names=()
        for (( i=0; i<total; i++ )); do
            (( done_flags[i] == 1 )) && continue
            if kill -0 "${pids_ref[$i]}" 2>/dev/null; then
                remaining=$((remaining + 1))
                running_names+=("${names_ref[$i]}")
            else
                done_flags[i]=1
                if ! wait "${pids_ref[$i]}"; then
                    log_error "Falló la tarea: ${names_ref[$i]}"
                    failed=1
                fi
            fi
        done

        (( remaining == 0 )) && break

        local now
        now="$(date +%s)"
        if (( now - last_report >= 30 )); then
            log_info "Esperando ${remaining} tarea(s) en ejecución: ${running_names[*]}"
            last_report="$now"
        fi
        sleep 2
    done
    return "$failed"
}

apply_ufw_role() {
    local role_name="$1"
    local host="$2"
    shift 2
    local rules=("$@")
    local log_file="${RUN_DIR}/ufw-${role_name}.log"

    local script_body="set -Eeuo pipefail
command -v ufw >/dev/null 2>&1 || apt-get install -y ufw
ufw --force reset
ufw default deny incoming
ufw default allow outgoing
ufw allow ${SSH_DEFAULT_PORT}/tcp
"
    local r
    for r in "${rules[@]}"; do
        [[ -n "$r" ]] && script_body="${script_body}ufw ${r}"$'\n'
    done
    script_body="${script_body}ufw --force enable
ufw status numbered
"

    local b64_script
    b64_script="$(printf '%s' "$script_body" | base64 -w0)"

    log_info "[ufw:${role_name}] Aplicando reglas en ${host}..."
    local h_user h_sudo
    h_user="$(host_user "$host")"
    h_sudo="$(host_sudo "$host")"
    local rc=0
    if {
        if [[ "$h_user" == "root" ]]; then
            run_ssh "$host" "printf '%s' '${b64_script}' | base64 -d | bash"
        elif [[ -n "$h_sudo" ]]; then
            printf '%s\n' "$h_sudo" | run_ssh "$host" "printf '%s' '${b64_script}' | base64 -d | sudo -S -p '' bash"
        else
            run_ssh "$host" "printf '%s' '${b64_script}' | base64 -d | sudo bash"
        fi
    } >"$log_file" 2>&1; then
        rc=0
    else
        rc=$?
    fi
    if (( rc == 0 )); then
        log_ok "[ufw:${role_name}] Firewall activo en ${host}."
    else
        log_error "[ufw:${role_name}] FALLÓ (exit ${rc}) en ${host}. Revisa: ${log_file}"
        tail -n 15 "$log_file" >&2 || true
    fi
    return "$rc"
}

apply_cluster_ufw() {
    log_section "Fase 4/4: Aplicando reglas de firewall UFW"
    local node_ips=()
    IFS=',' read -r -a node_ips <<< "$WEB_NODE_IPS"

    local app_sources=()
    local nip
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -n "$nip" ]] && app_sources+=("$nip")
    done
    app_sources+=("$HORIZON_IP" "$REVERB_IP")

    local maria_rules=() redis_rules=() mongo_rules=() reverb_rules=()
    local src
    for src in "${app_sources[@]}"; do
        maria_rules+=("allow from ${src} to any port ${DB_PORT} proto tcp")
        redis_rules+=("allow from ${src} to any port ${REDIS_PORT} proto tcp")
        mongo_rules+=("allow from ${src} to any port ${MONGO_PORT} proto tcp")
    done

    # Reverb: cerrado al mundo, solo LB (WebSockets) + nodos/horizon (emisión interna)
    reverb_rules+=("allow from ${LB_IP} to any port ${REVERB_PORT} proto tcp")
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -n "$nip" ]] && reverb_rules+=("allow from ${nip} to any port ${REVERB_PORT} proto tcp")
    done
    reverb_rules+=("allow from ${HORIZON_IP} to any port ${REVERB_PORT} proto tcp")

    local minio_rules=("allow ${MINIO_PORT}/tcp")
    if [[ -n "$MINIO_CONSOLE_ALLOW_CIDR" ]]; then
        minio_rules+=("allow from ${MINIO_CONSOLE_ALLOW_CIDR} to any port ${MINIO_CONSOLE_PORT} proto tcp")
    fi

    local ufw_failed=0
    apply_ufw_role "balanceador" "$LB_IP" "allow ${LB_PORT}/tcp" "allow 443/tcp" || ufw_failed=1
    apply_ufw_role "maria" "$MARIA_IP" "${maria_rules[@]}" || ufw_failed=1
    apply_ufw_role "redis" "$REDIS_IP" "${redis_rules[@]}" || ufw_failed=1
    apply_ufw_role "minio" "$MINIO_IP" "${minio_rules[@]}" || ufw_failed=1
    apply_ufw_role "horizon" "$HORIZON_IP" || ufw_failed=1
    apply_ufw_role "reverb" "$REVERB_IP" "${reverb_rules[@]}" || ufw_failed=1
    if [[ "$MONGO_MANAGE" == "true" ]]; then
        apply_ufw_role "mongo" "$MONGO_IP" "${mongo_rules[@]}" || ufw_failed=1
    fi
    local idx=1
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -z "$nip" ]] && continue
        apply_ufw_role "nodo-${idx}" "$nip" "allow from ${LB_IP} to any port 80 proto tcp" || ufw_failed=1
        ((idx++))
    done

    (( ufw_failed == 0 )) || log_warn "Alguna regla UFW falló; revisa ${RUN_DIR}/ufw-*.log"
}

setup_cd_bastion() {
    log_section "Fase 5/5: Configurando Deploy Automatizado (CD) en el Balanceador (${LB_IP})"
    local log_file="${RUN_DIR}/cd-bastion.log"
    local node_ips=()
    IFS=',' read -r -a node_ips <<< "$WEB_NODE_IPS"

    local web_list=""
    local nip
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -n "$nip" ]] && web_list="${web_list:+${web_list} }\"${nip}\""
    done

    # Helper para ejecutar comandos como root en cualquier host
    _run_root_cmd() {
        local host="$1"
        local cmd="$2"
        local h_user h_sudo
        h_user="$(host_user "$host")"
        h_sudo="$(host_sudo "$host")"
        if [[ "$h_user" == "root" ]]; then
            run_ssh "$host" "$cmd"
        elif [[ -n "$h_sudo" ]]; then
            printf '%s\n' "$h_sudo" | run_ssh "$host" "sudo -S -p '' bash -c $(printf '%q' "$cmd")"
        else
            run_ssh "$host" "sudo bash -c $(printf '%q' "$cmd")"
        fi
    }

    local rc=0
    if {
        local lb_home
        lb_home="$(run_ssh "$LB_IP" "getent passwd '${APP_USER}' | cut -d: -f6")"
        [[ -n "$lb_home" ]] || lb_home="/home/${APP_USER}"
        local lb_scripts="${lb_home}/scripts"
        local lb_key="${lb_home}/.ssh/id_ed25519_deploy"
        local env_master_local="${RUN_DIR}/env.master"

        # 1. Crear llave dedicada id_ed25519_deploy en el LB y leer su llave pública
        log_info "[cd] Generando/verificando llave de deploy en LB (${lb_key})..."
        _run_root_cmd "$LB_IP" "
            id -u '${APP_USER}' >/dev/null 2>&1 || useradd -m -s /bin/bash '${APP_USER}'
            mkdir -p '${lb_home}/.ssh' '${lb_scripts}'
            chmod 700 '${lb_home}/.ssh'
            if [[ ! -f '${lb_key}' ]]; then
                ssh-keygen -t ed25519 -C 'deploy@manuti-cluster' -f '${lb_key}' -N '' >/dev/null
            fi
            chown -R '${APP_USER}:${APP_USER}' '${lb_home}/.ssh' '${lb_scripts}'
            chmod 600 '${lb_key}'
            chmod 644 '${lb_key}.pub'
        "
        local lb_pub_key
        lb_pub_key="$(_run_root_cmd "$LB_IP" "cat '${lb_key}.pub'")"
        [[ -n "$lb_pub_key" ]] || die "No se pudo leer la llave pública de deploy en el LB."

        # 2. Autorizar la llave del LB y configurar sudoers mínimo en nodos web, Horizon y Reverb
        local all_app_hosts=()
        for nip in "${node_ips[@]}"; do
            nip="${nip// /}"
            [[ -n "$nip" ]] && all_app_hosts+=("web:${nip}")
        done
        all_app_hosts+=("horizon:${HORIZON_IP}" "reverb:${REVERB_IP}")

        local entry role host sudo_line app_home
        for entry in "${all_app_hosts[@]}"; do
            role="${entry%%:*}"
            host="${entry#*:}"
            case "$role" in
                web)     sudo_line="${APP_USER} ALL=(ALL) NOPASSWD: /usr/bin/systemctl reload php${PHP_VERSION}-fpm, /usr/sbin/service php${PHP_VERSION}-fpm reload" ;;
                horizon) sudo_line="${APP_USER} ALL=(ALL) NOPASSWD: /usr/bin/supervisorctl restart horizon, /bin/supervisorctl restart horizon" ;;
                reverb)  sudo_line="${APP_USER} ALL=(ALL) NOPASSWD: /usr/bin/supervisorctl restart reverb, /bin/supervisorctl restart reverb" ;;
            esac

            app_home="$(run_ssh "$host" "getent passwd '${APP_USER}' | cut -d: -f6")"
            [[ -n "$app_home" ]] || app_home="/home/${APP_USER}"

            log_info "[cd] Autorizando llave y sudoers mínimo en ${role} (${host})..."
            _run_root_cmd "$host" "
                mkdir -p '${app_home}/.ssh'
                chmod 700 '${app_home}/.ssh'
                touch '${app_home}/.ssh/authorized_keys'
                chmod 600 '${app_home}/.ssh/authorized_keys'
                grep -qxF $(printf '%q' "$lb_pub_key") '${app_home}/.ssh/authorized_keys' || printf '%s\n' $(printf '%q' "$lb_pub_key") >> '${app_home}/.ssh/authorized_keys'
                chown -R '${APP_USER}:${APP_USER}' '${app_home}/.ssh'
                printf '%s\n' $(printf '%q' "$sudo_line") > /etc/sudoers.d/manuti-deployer
                chmod 440 /etc/sudoers.d/manuti-deployer
                visudo -cf /etc/sudoers.d/manuti-deployer >/dev/null
            "
        done

        # 3. Extraer .env real desde nodo-1 como .env.master y subirlo al LB (chmod 600)
        local first_node_ip="${node_ips[0]// /}"
        log_info "[cd] Copiando .env de nodo-1 (${first_node_ip}) como .env.master en el LB..."
        _run_root_cmd "$first_node_ip" "cat '${APP_DIR}/.env'" > "$env_master_local"
        chmod 600 "$env_master_local"
        run_scp "$env_master_local" "$LB_IP" "/tmp/manuti-env.master"
        _run_root_cmd "$LB_IP" "mv /tmp/manuti-env.master '${lb_scripts}/.env.master' && chown '${APP_USER}:${APP_USER}' '${lb_scripts}/.env.master' && chmod 600 '${lb_scripts}/.env.master'"
        rm -f "$env_master_local"

        # 4. Generar deploy.sh actualizado en el LB
        local deploy_sh_local="${RUN_DIR}/deploy.sh"
        cat > "$deploy_sh_local" <<EOFDEPL
#!/usr/bin/env bash
# =============================================================================
# Mañutí v13 - Deploy Automatizado Distribuido (ejecutar desde el LB)
# Generado automáticamente por scripts/install-cluster/deploy-cluster.sh
# =============================================================================
set -Eeuo pipefail

REMOTE_USER="${APP_USER}"
SSH_PORT="${SSH_DEFAULT_PORT}"
SSH_KEY="${lb_key}"
PROJECT_PATH="${APP_DIR}"
LOCAL_ENV_PATH="${lb_scripts}/.env.master"
TARGET_BRANCH="${APP_BRANCH}"
PHP_VERSION="${PHP_VERSION}"

WEB_NODES=(${web_list})
WORKER_NODES=("${HORIZON_IP}")
REALTIME_NODES=("${REVERB_IP}")

GREEN='\\033[0;32m'
CYAN='\\033[0;36m'
RED='\\033[0;31m'
NC='\\033[0m'

echo -e "\${CYAN}🚀 INICIANDO DESPLIEGUE DISTRIBUIDO + SINCRONIZACIÓN .ENV...\${NC}"
START_TIME=\$(date +%s)

if [[ ! -f "\$LOCAL_ENV_PATH" ]]; then
    echo -e "\${RED}❌ ERROR: No se encuentra \$LOCAL_ENV_PATH\${NC}" >&2
    exit 1
fi

SSH_OPTS=(-p "\$SSH_PORT" -i "\$SSH_KEY" -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15)
SCP_OPTS=(-P "\$SSH_PORT" -i "\$SSH_KEY" -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15 -o LogLevel=QUIET)

deploy_code() {
    local IP="\$1"
    local ROLE="\$2"
    echo -e "  → Actualizando \${CYAN}\$ROLE (\$IP)\${NC}..."

    scp "\${SCP_OPTS[@]}" "\$LOCAL_ENV_PATH" "\${REMOTE_USER}@\${IP}:\${PROJECT_PATH}/.env"

    ssh "\${SSH_OPTS[@]}" "\${REMOTE_USER}@\${IP}" bash -s -- "\$PROJECT_PATH" "\$TARGET_BRANCH" <<'REMOTE'
set -Eeuo pipefail
PROJECT_PATH="\$1"
TARGET_BRANCH="\$2"
cd "\$PROJECT_PATH"
chmod 640 .env
git fetch origin "\$TARGET_BRANCH"
git reset --hard "origin/\$TARGET_BRANCH"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
REMOTE
}

PIDS=()
NAMES=()

for IP in "\${WEB_NODES[@]}"; do
    (
        deploy_code "\$IP" "WEB"
        ssh "\${SSH_OPTS[@]}" "\${REMOTE_USER}@\${IP}" "sudo systemctl reload php\${PHP_VERSION}-fpm"
        echo -e "\${GREEN}  ✅ WEB \$IP actualizado.\${NC}"
    ) & PIDS+=("\$!"); NAMES+=("WEB:\$IP")
done

for IP in "\${WORKER_NODES[@]}"; do
    (
        deploy_code "\$IP" "HORIZON"
        ssh "\${SSH_OPTS[@]}" "\${REMOTE_USER}@\${IP}" "sudo supervisorctl restart horizon"
        echo -e "\${GREEN}  ✅ HORIZON \$IP actualizado.\${NC}"
    ) & PIDS+=("\$!"); NAMES+=("HORIZON:\$IP")
done

for IP in "\${REALTIME_NODES[@]}"; do
    (
        deploy_code "\$IP" "REVERB"
        ssh "\${SSH_OPTS[@]}" "\${REMOTE_USER}@\${IP}" "sudo supervisorctl restart reverb"
        echo -e "\${GREEN}  ✅ REVERB \$IP actualizado.\${NC}"
    ) & PIDS+=("\$!"); NAMES+=("REVERB:\$IP")
done

FAILED=0
for i in "\${!PIDS[@]}"; do
    if ! wait "\${PIDS[\$i]}"; then
        echo -e "\${RED}  ❌ FALLÓ \${NAMES[\$i]}\${NC}" >&2
        FAILED=1
    fi
done

END_TIME=\$(date +%s)
if (( FAILED == 0 )); then
    echo -e "\${GREEN}✨ CLÚSTER SINCRONIZADO EN \$((END_TIME - START_TIME))s.\${NC}"
else
    echo -e "\${RED}⚠️ DESPLIEGUE TERMINADO CON ERRORES.\${NC}" >&2
    exit 1
fi
EOFDEPL
        run_scp "$deploy_sh_local" "$LB_IP" "/tmp/manuti-deploy.sh"
        _run_root_cmd "$LB_IP" "mv /tmp/manuti-deploy.sh '${lb_scripts}/deploy.sh' && chown '${APP_USER}:${APP_USER}' '${lb_scripts}/deploy.sh' && chmod 755 '${lb_scripts}/deploy.sh'"
        rm -f "$deploy_sh_local"
        log_ok "[cd] Deploy automatizado listo en ${LB_IP}: ${lb_scripts}/deploy.sh"
    } >"$log_file" 2>&1; then
        rc=0
    else
        rc=$?
    fi
    if (( rc == 0 )); then
        log_ok "[cd] Bastión CD configurado en ${LB_IP} (ejecuta: ~/scripts/deploy.sh)."
    else
        log_warn "[cd] No se pudo completar la Fase 5 (exit ${rc}) en ${LB_IP}. Revisa: ${log_file}"
        tail -n 15 "$log_file" >&2 || true
    fi
    return "$rc"
}

print_cluster_summary() {
    log_section "Resumen del clúster a desplegar"
    printf '  Aplicación:     %s (%s)\n' "$APP_NAME" "$APP_URL"
    printf '  Repositorio:    %s (%s)\n' "$APP_REPO_URL" "$APP_BRANCH"
    printf '  SSH:            %s (puerto %s, auth=%s)\n' "$SSH_DEFAULT_USER" "$SSH_DEFAULT_PORT" "$SSH_AUTH_MODE"
    printf '  Datos (Fase 1): MariaDB=%s | Redis=%s | MinIO=%s | MongoDB=%s (instalar=%s)\n' \
        "$MARIA_IP" "$REDIS_IP" "$MINIO_IP" "$MONGO_IP" "$MONGO_MANAGE"
    printf '  App   (Fase 2): Nodos Web=[%s] | Horizon=%s | Reverb=%s\n' \
        "$WEB_NODE_IPS" "$HORIZON_IP" "$REVERB_IP"
    printf '  LB    (Fase 3): %s:%s (%s)\n' "$LB_IP" "$LB_PORT" "$LB_STICKY_METHOD"
    printf '  UFW   (Fase 4): %s (MinIO consola CIDR: %s)\n' "$APPLY_UFW" "${MINIO_CONSOLE_ALLOW_CIDR:-<sin regla>}"
    printf '  CD    (Fase 5): %s (deploy.sh + .env.master en %s)\n' "$SETUP_CD_BASTION" "$LB_IP"
    printf '  Migraciones:    %s (seed=%s) solo en nodo-1\n' "$RUN_MIGRATIONS" "$RUN_SEEDER"
    printf '  Logs / configs: %s\n\n' "$RUN_DIR"
}

main() {
    parse_args "$@"
    set_defaults

    if [[ -n "$CONFIG_FILE" ]]; then
        log_info "Cargando configuración desde ${CONFIG_FILE}..."
        # shellcheck source=/dev/null
        source "$CONFIG_FILE"
        set_defaults
    fi

    if [[ -n "$INVENTORY_FILE" ]]; then
        load_inventory_json "$INVENTORY_FILE"
    fi

    if [[ "$NON_INTERACTIVE" != "true" && "$DRY_RUN" != "true" ]]; then
        collect_cluster_config
    fi

    validate_cluster_config
    check_controller_deps

    mkdir -p "$CONF_OUT_DIR"
    print_cluster_summary

    if [[ "$NON_INTERACTIVE" != "true" && "$DRY_RUN" != "true" ]]; then
        local proceed=""
        ask_yes_no proceed "¿Iniciar el despliegue automatizado en todos los servidores?" "y"
        [[ "$proceed" == "true" ]] || { log_warn "Despliegue cancelado."; exit 0; }

        local save_cfg=""
        ask_yes_no save_cfg "¿Guardar esta configuración en ${SAVE_CONFIG_PATH} para reusarla?" "y"
        [[ "$save_cfg" == "true" ]] && save_cluster_config "$SAVE_CONFIG_PATH"
    fi

    # Generar .conf por cada rol
    write_role_conf "maria" "maria" "false" "false"
    write_role_conf "redis" "redis" "false" "false"
    write_role_conf "minio" "minio" "false" "false"
    [[ "$MONGO_MANAGE" == "true" ]] && write_role_conf "mongo" "mongo" "false" "false"

    write_role_conf "horizon" "horizon" "false" "false"
    write_role_conf "reverb" "reverb" "false" "false"

    local node_ips=()
    IFS=',' read -r -a node_ips <<< "$WEB_NODE_IPS"
    local idx=1 nip
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -z "$nip" ]] && continue
        if (( idx == 1 )); then
            write_role_conf "nodo-1" "nodo" "$RUN_MIGRATIONS" "$RUN_SEEDER"
        else
            write_role_conf "nodo-${idx}" "nodo" "false" "false"
        fi
        ((idx++))
    done

    write_role_conf "balanceador" "balanceador" "false" "false"

    if [[ "$DRY_RUN" == "true" ]]; then
        log_ok "Dry-run completado. Archivos .conf generados en ${CONF_OUT_DIR}:"
        ls -1 "$CONF_OUT_DIR"
        exit 0
    fi

    # Empaquetar copia intacta de scripts/install (sin .conf ni logs locales)
    log_info "Empaquetando copia limpia de scripts/install/..."
    tar --exclude='manuti-install.conf' --exclude='*.log' \
        -czf "${RUN_DIR}/manuti-install.tar.gz" -C "${REPO_ROOT}/scripts" install

    # FASE 1: Servicios de datos uno a uno (secuencial)
    log_section "Fase 1/5: Instalando servicios de datos uno a uno"
    deploy_host "maria" "$MARIA_IP" "false" || die "maria falló. Revisa ${RUN_DIR}/maria.log."
    deploy_host "redis" "$REDIS_IP" "false" || die "redis falló. Revisa ${RUN_DIR}/redis.log."
    deploy_host "minio" "$MINIO_IP" "false" || die "minio falló. Revisa ${RUN_DIR}/minio.log."
    if [[ "$MONGO_MANAGE" == "true" ]]; then
        deploy_host "mongo" "$MONGO_IP" "false" || die "mongo falló. Revisa ${RUN_DIR}/mongo.log."
    fi

    # FASE 2A: Nodo 1 (ejecuta migraciones/seeders si aplica)
    log_section "Fase 2/5: Instalando Nodo Web 1 (con migraciones/seeders)"
    local first_node_ip="${node_ips[0]// /}"
    deploy_host "nodo-1" "$first_node_ip" "true" || die "nodo-1 falló. Revisa ${RUN_DIR}/nodo-1.log."

    # FASE 2B: Resto de nodos web + Horizon + Reverb uno a uno (secuencial)
    log_section "Fase 2/5: Instalando nodos web restantes, Horizon y Reverb uno a uno"
    deploy_host "horizon" "$HORIZON_IP" "true" || die "horizon falló. Revisa ${RUN_DIR}/horizon.log."
    deploy_host "reverb" "$REVERB_IP" "true" || die "reverb falló. Revisa ${RUN_DIR}/reverb.log."

    idx=1
    for nip in "${node_ips[@]}"; do
        nip="${nip// /}"
        [[ -z "$nip" ]] && continue
        if (( idx > 1 )); then
            deploy_host "nodo-${idx}" "$nip" "true" || die "nodo-${idx} falló. Revisa ${RUN_DIR}/nodo-${idx}.log."
        fi
        ((idx++))
    done

    # FASE 3: Balanceador Nginx
    log_section "Fase 3/5: Instalando Balanceador Nginx"
    deploy_host "balanceador" "$LB_IP" "false" || die "El balanceador falló. Revisa ${RUN_DIR}/balanceador.log."

    # FASE 4: Firewall UFW opcional
    if [[ "$APPLY_UFW" == "true" ]]; then
        apply_cluster_ufw
    else
        log_info "Fase 4 (UFW) omitida (APPLY_UFW=${APPLY_UFW})."
    fi

    # FASE 5: Deploy automatizado (CD) en el Balanceador
    if [[ "$SETUP_CD_BASTION" == "true" ]]; then
        setup_cd_bastion || true
    else
        log_info "Fase 5 (CD Bastion) omitida (SETUP_CD_BASTION=${SETUP_CD_BASTION})."
    fi

    log_section "Despliegue distribuido completado"
    log_ok "URL de acceso: ${APP_URL}"
    log_ok "Logs individuales guardados en: ${RUN_DIR}"
    if command -v curl >/dev/null 2>&1; then
        local http_code
        http_code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$APP_URL" || echo 'ERR')"
        log_info "Verificación HTTP ${APP_URL} -> ${http_code}"
    fi
}

main "$@"
