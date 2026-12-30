#!/usr/bin/env bash
# =============================================================================
# Mañutí - Recolección guiada de variables (Monolito vs Distribuido)
# =============================================================================

# Valores por defecto seguros
set_defaults() {
    INSTALL_MODE="${INSTALL_MODE:-monolito}"
    SELECTED_COMPONENTS=("${SELECTED_COMPONENTS[@]:-}")

    # Usuario dueño de los archivos de la app (prioriza SUDO_USER si existe)
    local default_user="${SUDO_USER:-$(logname 2>/dev/null || echo 'ubuntu')}"
    [[ "$default_user" == "root" ]] && default_user="ubuntu"
    APP_USER="${APP_USER:-$default_user}"

    APP_DIR="${APP_DIR:-/var/www/framedev13}"
    APP_REPO_URL="${APP_REPO_URL:-https://github.com/activemediacdmx/manuti.git}"
    APP_BRANCH="${APP_BRANCH:-main}"
    APP_CLONE_REPO="${APP_CLONE_REPO:-true}"
    APP_REPO_PRIVATE="${APP_REPO_PRIVATE:-false}"
    APP_REPO_PAT="${APP_REPO_PAT:-}"

    APP_NAME="${APP_NAME:-Mañutí v13}"
    APP_ENV="${APP_ENV:-production}"
    APP_DEBUG="${APP_DEBUG:-false}"
    APP_DOMAIN="${APP_DOMAIN:-$SERVER_IP}"
    APP_URL="${APP_URL:-http://${SERVER_IP}}"
    TRUST_PROXIES="${TRUST_PROXIES:-*}"

    # Perfil sugerido del README: uso general (imágenes + PDF/Office)
    UPLOAD_MAX_FILESIZE="$(normalize_size_value "${UPLOAD_MAX_FILESIZE:-10M}")"
    POST_MAX_SIZE="$(normalize_size_value "${POST_MAX_SIZE:-12M}")"
    CLIENT_MAX_BODY_SIZE="$(normalize_size_value "${CLIENT_MAX_BODY_SIZE:-16M}")"

    PHP_VERSION="${PHP_VERSION:-8.5}"
    NODE_VERSION_MAJOR="${NODE_VERSION_MAJOR:-22}"

    # MariaDB
    DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="${DB_PORT:-3306}"
    DB_DATABASE="${DB_DATABASE:-framedev_db}"
    DB_USERNAME="${DB_USERNAME:-framedev_user}"
    DB_PASSWORD="${DB_PASSWORD:-}"
    DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-}"
    DB_BIND_ADDRESS="${DB_BIND_ADDRESS:-127.0.0.1}"
    DB_ALLOW_PREFLIGHT_GRANTS="${DB_ALLOW_PREFLIGHT_GRANTS:-false}"

    # Redis
    REDIS_HOST="${REDIS_HOST:-127.0.0.1}"
    REDIS_PORT="${REDIS_PORT:-6379}"
    REDIS_PASSWORD="${REDIS_PASSWORD:-}"
    REDIS_BIND_ADDRESS="${REDIS_BIND_ADDRESS:-127.0.0.1 ::1}"

    # MongoDB
    MONGO_HOST="${MONGO_HOST:-127.0.0.1}"
    MONGO_PORT="${MONGO_PORT:-27017}"
    MONGO_DATABASE="${MONGO_DATABASE:-framedev_logs}"
    MONGO_AUTH_ENABLED="${MONGO_AUTH_ENABLED:-true}"
    MONGO_USERNAME="${MONGO_USERNAME:-manuti_mongo}"
    MONGO_PASSWORD="${MONGO_PASSWORD:-}"
    MONGO_BIND_ADDRESS="${MONGO_BIND_ADDRESS:-127.0.0.1}"

    # MinIO
    MINIO_DATA_DIR="${MINIO_DATA_DIR:-/mnt/data}"
    MINIO_PORT="${MINIO_PORT:-9000}"
    MINIO_CONSOLE_PORT="${MINIO_CONSOLE_PORT:-9001}"
    MINIO_ROOT_USER="${MINIO_ROOT_USER:-minioadmin}"
    MINIO_ROOT_PASSWORD="${MINIO_ROOT_PASSWORD:-}"
    MINIO_BUCKET="${MINIO_BUCKET:-framedev-bucket}"
    MINIO_ENDPOINT="${MINIO_ENDPOINT:-http://${SERVER_IP}:${MINIO_PORT}}"
    MINIO_PUBLIC_URL="${MINIO_PUBLIC_URL:-http://${SERVER_IP}:${MINIO_PORT}/${MINIO_BUCKET}}"
    MINIO_SERVER_URL="${MINIO_SERVER_URL:-http://${SERVER_IP}:${MINIO_PORT}}"

    # Reverb
    REVERB_APP_ID="${REVERB_APP_ID:-148200}"
    REVERB_APP_KEY="${REVERB_APP_KEY:-$(rand_secret 20)}"
    REVERB_APP_SECRET="${REVERB_APP_SECRET:-$(rand_secret 32)}"
    REVERB_HOST="${REVERB_HOST:-$SERVER_IP}"
    REVERB_PORT="${REVERB_PORT:-8080}"
    REVERB_SCHEME="${REVERB_SCHEME:-http}"
    VITE_REVERB_HOST="${VITE_REVERB_HOST:-$SERVER_IP}"
    VITE_REVERB_PORT="${VITE_REVERB_PORT:-8080}"
    VITE_REVERB_SCHEME="${VITE_REVERB_SCHEME:-http}"

    # Mail
    MAIL_MAILER="${MAIL_MAILER:-smtp}"
    MAIL_HOST="${MAIL_HOST:-sandbox.smtp.mailtrap.io}"
    MAIL_PORT="${MAIL_PORT:-2525}"
    MAIL_USERNAME="${MAIL_USERNAME:-}"
    MAIL_PASSWORD="${MAIL_PASSWORD:-}"
    MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-no-reply@framedev.com}"

    # Migraciones y seeds
    RUN_MIGRATIONS="${RUN_MIGRATIONS:-true}"
    RUN_SEEDER="${RUN_SEEDER:-true}"

    # Database Backup preflight profundo
    BACKUP_PREFLIGHT_TEMP_DATABASE="${BACKUP_PREFLIGHT_TEMP_DATABASE:-false}"

    # Balanceador Nginx
    LB_DOMAIN="${LB_DOMAIN:-$SERVER_IP}"
    LB_PORT="${LB_PORT:-80}"
    LB_NODES="${LB_NODES:-}"
    LB_REVERB_NODES="${LB_REVERB_NODES:-}"
    LB_STICKY_METHOD="${LB_STICKY_METHOD:-least_conn}"

    # Ring Code (HTTPS, WebRTC/Coturn, FCM y parámetros de negocio)
    RINGCODE_HTTPS_MODE="${RINGCODE_HTTPS_MODE:-hybrid}"
    SECURITY_HSTS_ENABLED="${SECURITY_HSTS_ENABLED:-false}"
    RINGCODE_DEFAULT_APP_ROLE="${RINGCODE_DEFAULT_APP_ROLE:-Usuario RingCode}"
    RINGCODE_PUBLIC_QR_PREFIX="${RINGCODE_PUBLIC_QR_PREFIX:-q}"
    RINGCODE_ANDROID_APP_URL="${RINGCODE_ANDROID_APP_URL:-}"
    RINGCODE_SNAPSHOT_DISK="${RINGCODE_SNAPSHOT_DISK:-local}"
    RINGCODE_SNAPSHOT_RETENTION_HOURS="${RINGCODE_SNAPSHOT_RETENTION_HOURS:-24}"
    RINGCODE_EMAIL_VERIFICATION_TTL="${RINGCODE_EMAIL_VERIFICATION_TTL:-900}"
    RINGCODE_PASSWORD_RESET_TTL="${RINGCODE_PASSWORD_RESET_TTL:-900}"
    RINGCODE_INVITE_CODE_TTL="${RINGCODE_INVITE_CODE_TTL:-900}"
    RINGCODE_VISITOR_TOKEN_TTL="${RINGCODE_VISITOR_TOKEN_TTL:-7200}"
    COTURN_INSTALL="${COTURN_INSTALL:-false}"
    COTURN_REALM="${COTURN_REALM:-$APP_DOMAIN}"
    COTURN_PORT="${COTURN_PORT:-3478}"
    COTURN_MIN_PORT="${COTURN_MIN_PORT:-49152}"
    COTURN_MAX_PORT="${COTURN_MAX_PORT:-65535}"
    COTURN_EXTERNAL_IP="${COTURN_EXTERNAL_IP:-}"
    COTURN_PUBLIC_HOST="${COTURN_PUBLIC_HOST:-$APP_DOMAIN}"
    COTURN_STUN_URLS="${COTURN_STUN_URLS:-stun:stun.l.google.com:19302}"
    COTURN_TURN_URLS="${COTURN_TURN_URLS:-}"
    COTURN_STATIC_AUTH_SECRET="${COTURN_STATIC_AUTH_SECRET:-}"
    COTURN_CREDENTIAL_TTL="${COTURN_CREDENTIAL_TTL:-3600}"
    FCM_ENABLED="${FCM_ENABLED:-false}"
    FCM_PROJECT_ID="${FCM_PROJECT_ID:-}"
    FCM_CREDENTIALS_PATH="${FCM_CREDENTIALS_PATH:-}"
    FCM_TIMEOUT="${FCM_TIMEOUT:-5}"
}

# Valida que APP_DIR sea una ruta absoluta (Supervisor y Nginx requieren rutas absolutas)
validate_app_dir() {
    APP_DIR="${APP_DIR%/}"
    [[ -z "$APP_DIR" ]] && APP_DIR="/"
    if [[ "$APP_DIR" != /* ]]; then
        die "APP_DIR debe ser una ruta absoluta (ej: /var/www/${APP_DIR}). Valor actual: '${APP_DIR}'"
    fi
}

# Valida y normaliza jerarquía upload_max_filesize < post_max_size <= client_max_body_size
validate_upload_limits() {
    local orig_u="$UPLOAD_MAX_FILESIZE"
    local orig_p="$POST_MAX_SIZE"
    local orig_c="$CLIENT_MAX_BODY_SIZE"

    UPLOAD_MAX_FILESIZE="$(normalize_size_value "$UPLOAD_MAX_FILESIZE")"
    POST_MAX_SIZE="$(normalize_size_value "$POST_MAX_SIZE")"
    CLIENT_MAX_BODY_SIZE="$(normalize_size_value "$CLIENT_MAX_BODY_SIZE")"

    if [[ "$orig_u" != "$UPLOAD_MAX_FILESIZE" || "$orig_p" != "$POST_MAX_SIZE" || "$orig_c" != "$CLIENT_MAX_BODY_SIZE" ]]; then
        log_info "Se agregó unidad explícita a los tamaños: upload=${UPLOAD_MAX_FILESIZE}, post=${POST_MAX_SIZE}, nginx=${CLIENT_MAX_BODY_SIZE}"
    fi

    local u_kb p_kb c_kb
    u_kb="$(size_to_kb "$UPLOAD_MAX_FILESIZE")"
    p_kb="$(size_to_kb "$POST_MAX_SIZE")"
    c_kb="$(size_to_kb "$CLIENT_MAX_BODY_SIZE")"

    if (( u_kb > 0 && p_kb > 0 && p_kb <= u_kb )); then
        local new_p_mb=$(( (u_kb / 1024) + 2 ))
        log_warn "post_max_size (${POST_MAX_SIZE}) debe ser mayor que upload_max_filesize (${UPLOAD_MAX_FILESIZE}). Ajustando a ${new_p_mb}M."
        POST_MAX_SIZE="${new_p_mb}M"
        p_kb=$(( new_p_mb * 1024 ))
    fi

    if (( p_kb > 0 && c_kb > 0 && c_kb < p_kb )); then
        local new_c_mb=$(( (p_kb / 1024) + 4 ))
        log_warn "client_max_body_size (${CLIENT_MAX_BODY_SIZE}) debe ser >= post_max_size (${POST_MAX_SIZE}) para evitar error 413 en Nginx. Ajustando a ${new_c_mb}M."
        CLIENT_MAX_BODY_SIZE="${new_c_mb}M"
    fi
}

# Pregunta por el perfil de límites de carga (tabla del README.md)
prompt_upload_profile() {
    local profile=""
    set_q_meta \
        "Define el tamaño máximo permitido para subir archivos (imágenes, PDF, expedientes). Mantiene la regla upload < post <= nginx." \
        "PHP (upload_max_filesize, post_max_size) y Nginx (client_max_body_size)"
    ask_choice profile "Perfil de límites de carga de archivos (PHP-FPM / Nginx):" 2 \
        "Solo identidad gráfica e imágenes (upload 5M / post 8M / nginx 10M)" \
        "Uso general: imágenes + PDF/Office [sugerido] (10M / 12M / 16M)" \
        "Expedientes pesados o cargas masivas (50M / 60M / 64M)" \
        "Personalizado (incluye unidad M o G, ej: 100M)"
    [[ "$WIZ_GO_BACK" == "true" ]] && return 0

    case "$profile" in
        1)
            UPLOAD_MAX_FILESIZE="5M"; POST_MAX_SIZE="8M"; CLIENT_MAX_BODY_SIZE="10M"
            ;;
        2)
            UPLOAD_MAX_FILESIZE="10M"; POST_MAX_SIZE="12M"; CLIENT_MAX_BODY_SIZE="16M"
            ;;
        3)
            UPLOAD_MAX_FILESIZE="50M"; POST_MAX_SIZE="60M"; CLIENT_MAX_BODY_SIZE="64M"
            ;;
        4)
            Q_TOTAL=$(( Q_TOTAL + 3 ))
            set_q_meta \
                "Tamaño máximo por archivo individual en PHP. Incluye unidad M o G (ej: 10M, 100M). Si pones solo número se asume M." \
                "/etc/php/${PHP_VERSION}/fpm/php.ini → upload_max_filesize"
            ask_text UPLOAD_MAX_FILESIZE "PHP upload_max_filesize" "$UPLOAD_MAX_FILESIZE"

            set_q_meta \
                "Tamaño máximo total de una petición POST en PHP. Debe ser MAYOR que upload_max_filesize (ej: 120M)." \
                "/etc/php/${PHP_VERSION}/fpm/php.ini → post_max_size"
            ask_text POST_MAX_SIZE "PHP post_max_size (> upload_max_filesize)" "$POST_MAX_SIZE"

            set_q_meta \
                "Tamaño máximo de petición HTTP en Nginx. Debe ser >= post_max_size para evitar errores 413 (ej: 128M)." \
                "/etc/nginx/sites-available/manuti → client_max_body_size"
            ask_text CLIENT_MAX_BODY_SIZE "Nginx client_max_body_size (>= post_max_size)" "$CLIENT_MAX_BODY_SIZE"
            ;;
    esac

    validate_upload_limits
}

prompt_app_basics() {
    log_section "Configuración base de la aplicación Mañutí"

    set_q_meta \
        "Usuario Linux dueño de los archivos del proyecto y que ejecutará Horizon/Reverb (no usar root). Se crea si no existe." \
        "Permisos de archivos y servicios Supervisor"
    ask_text APP_USER "Usuario Linux dueño del proyecto" "$APP_USER"

    set_q_meta \
        "Ruta absoluta donde se instalará o ya reside el código Laravel de Mañutí (debe empezar con /)." \
        "Carpeta del proyecto, Nginx y Supervisor"
    while true; do
        ask_text APP_DIR "Directorio de instalación (ruta absoluta)" "$APP_DIR"
        [[ "$WIZ_GO_BACK" == "true" ]] && return 0
        APP_DIR="${APP_DIR%/}"
        [[ -z "$APP_DIR" ]] && APP_DIR="/"
        if [[ "$APP_DIR" == /* ]]; then
            break
        fi
        log_warn "APP_DIR debe ser una ruta absoluta (ej: /var/www/${APP_DIR})."
        APP_DIR="/var/www/${APP_DIR}"
        Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
    done

    if [[ -f "${APP_DIR}/artisan" ]]; then
        log_info "Se detectó un proyecto Laravel existente en ${APP_DIR}."
        set_q_meta \
            "Si respondes 'n' se conserva el código actual; si respondes 's' se respalda la carpeta y se clona de nuevo." \
            "Solo durante la instalación"
        ask_yes_no APP_CLONE_REPO "¿Clonar nuevamente el repositorio?" "n"
    else
        APP_CLONE_REPO="true"
    fi

    if [[ "$APP_CLONE_REPO" == "true" ]]; then
        set_q_meta \
            "URL HTTPS o SSH del repositorio Git del proyecto Mañutí." \
            "Solo para clonar el repositorio"
        ask_text APP_REPO_URL "URL del repositorio Git" "$APP_REPO_URL"

        set_q_meta \
            "Rama de Git que se descargará en este servidor (ej: main, develop)." \
            "Solo para clonar el repositorio"
        ask_text APP_BRANCH "Rama a desplegar" "$APP_BRANCH"

        set_q_meta \
            "Si el repositorio es público se clonará sin credenciales; si es privado se pedirá un Personal Access Token (PAT)." \
            "Solo para clonar el repositorio"
        ask_yes_no APP_REPO_PRIVATE "¿El repositorio es privado?" "n"
        [[ "$WIZ_GO_BACK" == "true" ]] && return 0

        if [[ "$APP_REPO_PRIVATE" == "true" ]]; then
            Q_TOTAL=$(( Q_TOTAL + 1 ))
            set_q_meta \
                "Personal Access Token (PAT) con permiso de lectura al repositorio. No se guarda en el remote final de Git." \
                "Solo para clonar el repositorio"
            ask_secret APP_REPO_PAT "Personal Access Token (PAT) de Git" "$APP_REPO_PAT"
        else
            APP_REPO_PAT=""
        fi
    fi

    set_q_meta \
        "Nombre visible de la aplicación en correos, títulos y pantalla de inicio (puede llevar espacios)." \
        "APP_NAME"
    ask_text APP_NAME "Nombre de la aplicación" "$APP_NAME"

    local env_choice=""
    set_q_meta \
        "En producción desactiva mensajes detallados de error y excluye dependencias dev de Composer." \
        "APP_ENV / APP_DEBUG"
    ask_choice env_choice "Entorno de la aplicación:" 1 \
        "production (APP_DEBUG=false)" \
        "local (APP_DEBUG=true)"
    [[ "$WIZ_GO_BACK" == "true" ]] && return 0
    if [[ "$env_choice" == "1" ]]; then
        APP_ENV="production"
        APP_DEBUG="false"
    else
        APP_ENV="local"
        APP_DEBUG="true"
    fi

    set_q_meta \
        "Dominio (ej: app.midominio.com) o IP del servidor con la que los usuarios entrarán por navegador." \
        "Nginx server_name / VITE_REVERB_HOST"
    ask_text APP_DOMAIN "Dominio o IP pública de acceso" "$APP_DOMAIN"

    APP_URL="http://${APP_DOMAIN}"
    set_q_meta \
        "URL base completa con protocolo (http:// o https://) sin barra diagonal al final." \
        "APP_URL"
    ask_text APP_URL "URL completa de la aplicación" "$APP_URL"
}

prompt_mariadb_vars() {
    local is_local="${1:-true}"
    log_section "Configuración de MariaDB"
    if [[ "$is_local" == "true" ]]; then
        set_q_meta \
            "Contraseña de administrador 'root' de MariaDB (visible para verificarla). Se usa para crear la BD y el usuario." \
            "Servidor MariaDB (usuario root)"
        ask_secret DB_ROOT_PASSWORD "Contraseña de root para MariaDB" "$(rand_secret 20)"

        if [[ "$INSTALL_MODE" == "distribuido" ]]; then
            DB_BIND_ADDRESS="0.0.0.0"
        else
            DB_BIND_ADDRESS="127.0.0.1"
        fi
        set_q_meta \
            "IP donde escucha MariaDB. Usa 127.0.0.1 en monolito (más seguro) o 0.0.0.0 en servidor dedicado distribuido." \
            "MariaDB: /etc/mysql/mariadb.conf.d/60-manuti.cnf"
        ask_text DB_BIND_ADDRESS "Dirección de escucha (bind-address) de MariaDB" "$DB_BIND_ADDRESS"
    else
        set_q_meta \
            "IP o hostname del servidor donde ya corre MariaDB (ej: 192.168.1.123)." \
            "DB_HOST"
        ask_text DB_HOST "Host / IP del servidor MariaDB" "$DB_HOST"
    fi

    set_q_meta \
        "Puerto TCP de MariaDB (valor estándar: 3306)." \
        "DB_PORT"
    ask_text DB_PORT "Puerto de MariaDB" "$DB_PORT"

    set_q_meta \
        "Nombre de la base de datos SQL principal de Mañutí (sin espacios)." \
        "DB_DATABASE"
    ask_text DB_DATABASE "Nombre de la base de datos" "$DB_DATABASE"

    set_q_meta \
        "Usuario SQL con el que Laravel se conectará a la base de datos (evita guiones si puedes, ej: manuti_user)." \
        "DB_USERNAME"
    ask_text DB_USERNAME "Usuario de base de datos para Mañutí" "$DB_USERNAME"

    set_q_meta \
        "Contraseña del usuario SQL de Mañutí (visible para verificarla). Enter acepta la generada automáticamente." \
        "DB_PASSWORD"
    ask_secret DB_PASSWORD "Contraseña del usuario MariaDB" "$(rand_secret 20)"

    set_q_meta \
        "Permite que el módulo Database Backup cree una BD temporal 'backup_preflight_*' para validar dumps antes de restaurar." \
        "DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE"
    ask_yes_no DB_ALLOW_PREFLIGHT_GRANTS "¿Habilitar permisos CREATE/DROP para validación profunda de backups?" "n"
    if [[ "$DB_ALLOW_PREFLIGHT_GRANTS" == "true" ]]; then
        BACKUP_PREFLIGHT_TEMP_DATABASE="true"
    fi
}

prompt_redis_vars() {
    local is_local="${1:-true}"
    log_section "Configuración de Redis"
    if [[ "$is_local" == "true" ]]; then
        if [[ "$INSTALL_MODE" == "distribuido" ]]; then
            REDIS_BIND_ADDRESS="0.0.0.0"
        else
            REDIS_BIND_ADDRESS="127.0.0.1 ::1"
        fi
        set_q_meta \
            "Dirección donde escucha Redis. '127.0.0.1 ::1' en monolito; '0.0.0.0' si otros nodos se conectarán a este Redis." \
            "Redis: /etc/redis/redis.conf"
        ask_text REDIS_BIND_ADDRESS "Dirección de escucha (bind) de Redis" "$REDIS_BIND_ADDRESS"
    else
        set_q_meta \
            "IP o hostname del servidor Redis compartido para sesiones, caché, Horizon y Reverb." \
            "REDIS_HOST"
        ask_text REDIS_HOST "Host / IP del servidor Redis" "$REDIS_HOST"
    fi

    set_q_meta \
        "Puerto TCP de Redis (valor estándar: 6379)." \
        "REDIS_PORT"
    ask_text REDIS_PORT "Puerto de Redis" "$REDIS_PORT"

    if [[ "$INSTALL_MODE" == "distribuido" ]]; then
        set_q_meta \
            "Contraseña de acceso a Redis (muy recomendada cuando Redis escucha en red). Visible para verificarla." \
            "REDIS_PASSWORD"
        ask_secret REDIS_PASSWORD "Contraseña de Redis" "$(rand_secret 24)"
    else
        local use_redis_pass=""
        set_q_meta \
            "En monolito con bind 127.0.0.1 suele dejarse sin contraseña; activa 's' si deseas mayor seguridad." \
            "REDIS_PASSWORD"
        ask_yes_no use_redis_pass "¿Configurar contraseña en Redis?" "n"
        [[ "$WIZ_GO_BACK" == "true" ]] && return 0
        if [[ "$use_redis_pass" == "true" ]]; then
            set_q_meta \
                "Contraseña para proteger Redis (visible para verificarla)." \
                "REDIS_PASSWORD"
            ask_secret REDIS_PASSWORD "Contraseña de Redis" "$(rand_secret 24)"
        else
            REDIS_PASSWORD=""
        fi
    fi
}

prompt_mongo_vars() {
    local is_local="${1:-true}"
    log_section "Configuración de MongoDB"
    if [[ "$is_local" == "true" ]]; then
        if [[ "$INSTALL_MODE" == "distribuido" ]]; then
            MONGO_BIND_ADDRESS="0.0.0.0"
        else
            MONGO_BIND_ADDRESS="127.0.0.1"
        fi
        set_q_meta \
            "IP donde escucha MongoDB. '127.0.0.1' en monolito; '0.0.0.0' si otros nodos se conectarán a este MongoDB." \
            "MongoDB: /etc/mongod.conf"
        ask_text MONGO_BIND_ADDRESS "Dirección de escucha (bindIp) de MongoDB" "$MONGO_BIND_ADDRESS"
    else
        set_q_meta \
            "IP o hostname del servidor MongoDB." \
            "DB_MONGO_HOST / MONGODB_DSN"
        ask_text MONGO_HOST "Host / IP del servidor MongoDB" "$MONGO_HOST"
    fi

    set_q_meta \
        "Puerto TCP de MongoDB (valor estándar: 27017)." \
        "DB_MONGO_PORT / MONGODB_DSN"
    ask_text MONGO_PORT "Puerto de MongoDB" "$MONGO_PORT"

    set_q_meta \
        "Nombre de la base de datos MongoDB donde Mañutí guarda logs y auditoría." \
        "DB_MONGO_DATABASE / MONGODB_DSN"
    ask_text MONGO_DATABASE "Base de datos de logs MongoDB" "$MONGO_DATABASE"

    set_q_meta \
        "Activa usuario y contraseña con authSource=admin en MongoDB (recomendado en producción/distribuido)." \
        "DB_MONGO_AUTH_DATABASE / MONGODB_DSN"
    ask_yes_no MONGO_AUTH_ENABLED "¿Usar autenticación en MongoDB?" "y"
    if [[ "$MONGO_AUTH_ENABLED" == "true" ]]; then
        set_q_meta \
            "Nombre de usuario administrador de MongoDB." \
            "DB_MONGO_USERNAME / MONGODB_DSN"
        ask_text MONGO_USERNAME "Usuario de MongoDB (authSource=admin)" "$MONGO_USERNAME"

        set_q_meta \
            "Contraseña de MongoDB (visible para verificarla). Enter acepta la generada." \
            "DB_MONGO_PASSWORD / MONGODB_DSN"
        ask_secret MONGO_PASSWORD "Contraseña de MongoDB" "$(rand_secret 20)"
    else
        MONGO_USERNAME=""
        MONGO_PASSWORD=""
    fi
}

prompt_minio_vars() {
    local is_local="${1:-true}"
    log_section "Configuración de MinIO (S3)"
    if [[ "$is_local" == "true" ]]; then
        set_q_meta \
            "Ruta del disco o carpeta donde MinIO almacenará físicamente los objetos y respaldos." \
            "MinIO: /etc/default/minio (MINIO_VOLUMES)"
        ask_text MINIO_DATA_DIR "Directorio de almacenamiento de MinIO" "$MINIO_DATA_DIR"

        set_q_meta \
            "Puerto de la API S3 de MinIO (estándar: 9000)." \
            "MinIO: /etc/default/minio (puerto API S3)"
        ask_text MINIO_PORT "Puerto API S3 de MinIO" "$MINIO_PORT"

        set_q_meta \
            "Puerto del panel web administrativo de MinIO (estándar: 9001)." \
            "MinIO: /etc/default/minio (puerto consola web)"
        ask_text MINIO_CONSOLE_PORT "Puerto consola web de MinIO" "$MINIO_CONSOLE_PORT"

        MINIO_SERVER_URL="http://${SERVER_IP}:${MINIO_PORT}"
        set_q_meta \
            "URL alcanzable por los navegadores/nodos para acceder a la API de MinIO (ej: http://192.168.16.109:9000)." \
            "MINIO_SERVER_URL / AWS_ENDPOINT"
        ask_text MINIO_SERVER_URL "MINIO_SERVER_URL" "$MINIO_SERVER_URL"
        MINIO_ENDPOINT="$MINIO_SERVER_URL"
    else
        set_q_meta \
            "Endpoint S3 del servidor MinIO existente (ej: http://192.168.1.153:9000)." \
            "AWS_ENDPOINT"
        ask_text MINIO_ENDPOINT "Endpoint S3 de MinIO" "$MINIO_ENDPOINT"
    fi

    set_q_meta \
        "Nombre del bucket donde se guardan archivos, avatares, logotipos (branding) y respaldos (solo minúsculas y guiones)." \
        "AWS_BUCKET"
    ask_text MINIO_BUCKET "Nombre del bucket" "$MINIO_BUCKET"

    set_q_meta \
        "Usuario root / Access Key de MinIO (mínimo 3 caracteres)." \
        "MINIO_ROOT_USER / AWS_ACCESS_KEY_ID"
    ask_text MINIO_ROOT_USER "Usuario / Access Key de MinIO" "$MINIO_ROOT_USER"

    set_q_meta \
        "Contraseña root / Secret Key de MinIO (mínimo 8 caracteres). Visible para verificarla." \
        "MINIO_ROOT_PASSWORD / AWS_SECRET_ACCESS_KEY"
    ask_secret MINIO_ROOT_PASSWORD "Contraseña / Secret Key de MinIO" "$(rand_secret 20)"

    MINIO_PUBLIC_URL="${MINIO_ENDPOINT%/}/${MINIO_BUCKET}"
    set_q_meta \
        "URL pública base para enlazar archivos públicos (avatars/branding) desde el navegador." \
        "AWS_URL"
    ask_text MINIO_PUBLIC_URL "AWS_URL pública del bucket" "$MINIO_PUBLIC_URL"
}

prompt_reverb_vars() {
    local is_local="${1:-true}"
    log_section "Configuración de Laravel Reverb (WebSockets)"
    if [[ "$INSTALL_MODE" == "monolito" ]]; then
        REVERB_HOST="127.0.0.1"
        VITE_REVERB_HOST="${APP_DOMAIN}"
        REVERB_PORT="8080"
        REVERB_SCHEME="http"
        if [[ "$APP_URL" == https://* ]]; then
            VITE_REVERB_SCHEME="https"
            VITE_REVERB_PORT="443"
        else
            VITE_REVERB_SCHEME="http"
            VITE_REVERB_PORT="80"
        fi
    else
        set_q_meta \
            "IP o host interno donde escucha el servicio Reverb (ej: 192.168.1.153)." \
            "REVERB_HOST"
        ask_text REVERB_HOST "REVERB_HOST" "$REVERB_HOST"

        set_q_meta \
            "IP o dominio al que se conectan los navegadores (en balanceado, la IP/dominio del Nginx LB)." \
            "VITE_REVERB_HOST"
        ask_text VITE_REVERB_HOST "VITE_REVERB_HOST" "$VITE_REVERB_HOST"

        set_q_meta \
            "Puerto de conexión del navegador (80/443 si pasa por proxy en Nginx LB/Cloudflare, o 8080 directo)." \
            "VITE_REVERB_PORT"
        ask_text VITE_REVERB_PORT "VITE_REVERB_PORT" "$VITE_REVERB_PORT"
    fi

    set_q_meta \
        "Puerto interno en el que corre el proceso PHP de Reverb (estándar: 8080)." \
        "REVERB_PORT"
    ask_text REVERB_PORT "Puerto de escucha de Reverb" "$REVERB_PORT"

    if [[ "$INSTALL_MODE" == "monolito" ]]; then
        set_q_meta \
            "Protocolo WebSocket para el navegador: 'http' (ws:// por :80) o 'https' (wss:// por :443, ej. detrás de Cloudflare). El enlace interno PHP->Reverb queda en http://127.0.0.1:${REVERB_PORT}." \
            "VITE_REVERB_SCHEME"
        ask_text VITE_REVERB_SCHEME "Esquema público de Reverb (http/https)" "$VITE_REVERB_SCHEME"
        if [[ "$VITE_REVERB_SCHEME" == "https" ]]; then
            VITE_REVERB_PORT="443"
        else
            VITE_REVERB_PORT="80"
        fi
    else
        set_q_meta \
            "Protocolo de WebSocket: 'http' (ws://) o 'https' (wss://)." \
            "REVERB_SCHEME / VITE_REVERB_SCHEME"
        ask_text REVERB_SCHEME "Esquema de Reverb (http/https)" "$REVERB_SCHEME"
        VITE_REVERB_SCHEME="$REVERB_SCHEME"
    fi

    set_q_meta \
        "Identificador numérico de la app Reverb (debe coincidir en todos los nodos)." \
        "REVERB_APP_ID"
    ask_text REVERB_APP_ID "REVERB_APP_ID" "$REVERB_APP_ID"

    set_q_meta \
        "Clave pública usada por Laravel Echo/Vite para conectarse a Reverb (enter acepta la generada)." \
        "REVERB_APP_KEY / VITE_REVERB_APP_KEY"
    ask_text REVERB_APP_KEY "REVERB_APP_KEY" "$REVERB_APP_KEY"

    set_q_meta \
        "Secreto privado compartido entre nodos web, workers y servidor Reverb (enter acepta el generado)." \
        "REVERB_APP_SECRET"
    ask_text REVERB_APP_SECRET "REVERB_APP_SECRET" "$REVERB_APP_SECRET"
}

prompt_mail_vars() {
    log_section "Configuración de correo SMTP (opcional)"
    local configure_mail=""
    set_q_meta \
        "Si eliges 's' se pedirán host, puerto y credenciales SMTP (ej. Mailtrap o servidor corporativo)." \
        "MAIL_*"
    ask_yes_no configure_mail "¿Deseas configurar SMTP ahora?" "n"
    [[ "$WIZ_GO_BACK" == "true" ]] && return 0
    if [[ "$configure_mail" == "true" ]]; then
        Q_TOTAL=$(( Q_TOTAL + 5 ))
        set_q_meta "Servidor SMTP saliente (ej: sandbox.smtp.mailtrap.io o smtp.gmail.com)." "MAIL_HOST"
        ask_text MAIL_HOST "MAIL_HOST" "$MAIL_HOST"
        set_q_meta "Puerto SMTP (ej: 2525, 587 o 465)." "MAIL_PORT"
        ask_text MAIL_PORT "MAIL_PORT" "$MAIL_PORT"
        set_q_meta "Usuario SMTP de autenticación." "MAIL_USERNAME"
        ask_text MAIL_USERNAME "MAIL_USERNAME" "$MAIL_USERNAME"
        set_q_meta "Contraseña SMTP (visible para verificarla)." "MAIL_PASSWORD"
        ask_secret MAIL_PASSWORD "MAIL_PASSWORD" "$MAIL_PASSWORD"
        set_q_meta "Dirección remitente que aparecerá en los correos enviados." "MAIL_FROM_ADDRESS"
        ask_text MAIL_FROM_ADDRESS "MAIL_FROM_ADDRESS" "$MAIL_FROM_ADDRESS"
    fi
}

prompt_lb_vars() {
    log_section "Configuración del Balanceador Nginx"
    set_q_meta "Dominio o IP pública con la que los clientes entran al balanceador." "Nginx server_name (LB)"
    ask_text LB_DOMAIN "Dominio o IP pública del balanceador" "$LB_DOMAIN"
    set_q_meta "Puerto HTTP en el que escuchará el balanceador (estándar: 80)." "Nginx listen (LB)"
    ask_text LB_PORT "Puerto HTTP de escucha del balanceador" "$LB_PORT"
    set_q_meta "Lista de nodos web Mañutí separados por coma en formato IP:puerto." "upstream manuti_nodes"
    ask_text LB_NODES "Nodos Mañutí (ej: 192.168.1.122:80,192.168.1.123:80)" "$LB_NODES"
    set_q_meta "Lista de servidores Reverb separados por coma en formato IP:puerto (vacío si no aplica)." "upstream manuti_reverb"
    ask_text LB_REVERB_NODES "Nodos Reverb (ej: 192.168.1.153:8080)" "$LB_REVERB_NODES"
    local algo=""
    set_q_meta "Con sesiones en Redis, 'least_conn' suele repartir mejor la carga entre nodos." "Nginx: upstream manuti_nodes"
    ask_choice algo "Algoritmo de balanceo para nodos Mañutí:" 1 \
        "least_conn (recomendado para sesiones en Redis)" \
        "ip_hash (afinidad por IP cliente)" \
        "round_robin (rotación estándar)"
    [[ "$WIZ_GO_BACK" == "true" ]] && return 0
    case "$algo" in
        1) LB_STICKY_METHOD="least_conn" ;;
        2) LB_STICKY_METHOD="ip_hash" ;;
        3) LB_STICKY_METHOD="round_robin" ;;
    esac
    prompt_upload_profile
}

collect_configuration() {
    WIZ_ACTIVE=true
    WIZ_ANSWERS=()
    WIZ_REPLAY_UNTIL=0
    WIZ_GO_BACK=false
    WIZ_NOTICE=""
    init_wizard_inputrc

    if [[ "$OS_ID" != "ubuntu" ]]; then
        log_file_only "[WARN] Este instalador está pensado para Ubuntu (24.04/26.04). Detectado: ${OS_PRETTY}"
    fi

    while true; do
        WIZ_STEP=0
        WIZ_GO_BACK=false
        WIZ_CURRENT_SECTION="Instalador Universal de Mañutí"
        set_defaults

        # Estimación inicial de preguntas
        set_question_total 38

        local mode_choice
        set_q_meta \
            "Monolito instala toda la pila en este servidor. Distribuido permite elegir qué servicios instalar aquí." \
            "INSTALL_MODE"
        ask_choice mode_choice "¿Qué tipo de instalación deseas realizar en este servidor?" 1 \
            "Monolito (todo en un solo servidor: MariaDB, MongoDB, Redis, MinIO, PHP, Node, Composer, App, Horizon, Reverb, Nginx)" \
            "Distribuido / Balanceado (elegir componentes específicos para este servidor)"
        [[ "$WIZ_GO_BACK" == "true" ]] && continue

        if [[ "$mode_choice" == "1" ]]; then
            INSTALL_MODE="monolito"
            SELECTED_COMPONENTS=(mongo maria redis minio nodo horizon reverb)
            # Ajuste de total aproximado para monolito
            Q_TOTAL=39

            prompt_app_basics
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_upload_profile
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_mariadb_vars "true"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_redis_vars "true"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_mongo_vars "true"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_minio_vars "true"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_reverb_vars "true"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            prompt_mail_vars
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            set_q_meta \
                "Crea las tablas en MariaDB usando 'php artisan migrate:fresh --force' (¡solo en instalación nueva!)." \
                "(artisan migrate)"
            ask_yes_no RUN_MIGRATIONS "¿Ejecutar migraciones al finalizar?" "y"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue
            if [[ "$RUN_MIGRATIONS" == "true" ]]; then
                Q_TOTAL=$(( Q_TOTAL + 1 ))
                set_q_meta \
                    "Carga roles, permisos, usuario administrador y catálogos iniciales (--seed)." \
                    "(artisan db:seed)"
                ask_yes_no RUN_SEEDER "¿Ejecutar seeders iniciales (--seed)?" "y"
                [[ "$WIZ_GO_BACK" == "true" ]] && continue
            else
                RUN_SEEDER="false"
            fi
        else
            INSTALL_MODE="distribuido"
            Q_TOTAL=10
            set_q_meta \
                "Elige uno o varios componentes para ESTE servidor. Solo se pedirán las variables necesarias." \
                "SELECTED_COMPONENTS"
            ask_multi_select SELECTED_COMPONENTS \
                "Selecciona los componentes a instalar en ESTE servidor:" \
                "balanceador:Balanceador (Nginx Load Balancer)" \
                "horizon:Horizon (Supervisor worker de colas)" \
                "redis:Redis (Caché, sesiones y colas)" \
                "maria:MariaDB (Base de datos SQL)" \
                "reverb:Reverb (WebSockets con Supervisor)" \
                "minio:MinIO (Almacenamiento S3 + cliente mc)" \
                "nodo:Nodo Mañutí (Nginx + PHP 8.5-FPM + Node + App)" \
                "mongo:MongoDB (Logs y colecciones NoSQL)"
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            local needs_app=false
            if has_component "nodo" || has_component "horizon" || has_component "reverb"; then
                needs_app=true
            fi

            # Recalcular total aproximado según los componentes elegidos
            local est=2
            has_component "balanceador" && est=$(( est + 6 ))
            [[ "$needs_app" == "true" ]] && est=$(( est + 26 ))
            has_component "maria" && [[ "$needs_app" != "true" ]] && est=$(( est + 6 ))
            has_component "redis" && [[ "$needs_app" != "true" ]] && est=$(( est + 3 ))
            has_component "mongo" && [[ "$needs_app" != "true" ]] && est=$(( est + 6 ))
            has_component "minio" && [[ "$needs_app" != "true" ]] && est=$(( est + 7 ))
            Q_TOTAL="$est"

            if has_component "balanceador"; then
                prompt_lb_vars
                [[ "$WIZ_GO_BACK" == "true" ]] && continue
            fi

            if [[ "$needs_app" == "true" ]]; then
                prompt_app_basics
                [[ "$WIZ_GO_BACK" == "true" ]] && continue
                set_q_meta \
                    "IP del balanceador Nginx o subred confiable (ej: 192.168.1.0/24 o *) para detectar HTTPS/IP real del cliente." \
                    "TRUST_PROXIES"
                ask_text TRUST_PROXIES "TRUST_PROXIES" "$TRUST_PROXIES"
                [[ "$WIZ_GO_BACK" == "true" ]] && continue
                if has_component "nodo" && ! has_component "balanceador"; then
                    prompt_upload_profile
                    [[ "$WIZ_GO_BACK" == "true" ]] && continue
                fi
            fi

            if has_component "maria"; then
                prompt_mariadb_vars "true"
            elif [[ "$needs_app" == "true" ]]; then
                prompt_mariadb_vars "false"
            fi
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            if has_component "redis"; then
                prompt_redis_vars "true"
            elif [[ "$needs_app" == "true" ]]; then
                prompt_redis_vars "false"
            fi
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            if has_component "mongo"; then
                prompt_mongo_vars "true"
            elif [[ "$needs_app" == "true" ]]; then
                prompt_mongo_vars "false"
            fi
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            if has_component "minio"; then
                prompt_minio_vars "true"
            elif [[ "$needs_app" == "true" ]]; then
                prompt_minio_vars "false"
            fi
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            if has_component "reverb"; then
                prompt_reverb_vars "true"
            elif [[ "$needs_app" == "true" ]]; then
                prompt_reverb_vars "false"
            fi
            [[ "$WIZ_GO_BACK" == "true" ]] && continue

            if [[ "$needs_app" == "true" ]]; then
                prompt_mail_vars
                [[ "$WIZ_GO_BACK" == "true" ]] && continue
                if has_component "nodo"; then
                    set_q_meta \
                        "En arquitectura distribuida, ejecuta las migraciones SOLO desde el primer nodo." \
                        "(artisan migrate)"
                    ask_yes_no RUN_MIGRATIONS "¿Ejecutar migraciones desde este nodo?" "n"
                    [[ "$WIZ_GO_BACK" == "true" ]] && continue
                    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
                        Q_TOTAL=$(( Q_TOTAL + 1 ))
                        set_q_meta \
                            "Carga roles, permisos y catálogos iniciales (--seed)." \
                            "(artisan db:seed)"
                        ask_yes_no RUN_SEEDER "¿Ejecutar seeders iniciales (--seed)?" "n"
                        [[ "$WIZ_GO_BACK" == "true" ]] && continue
                    else
                        RUN_SEEDER="false"
                    fi
                else
                    RUN_MIGRATIONS="false"
                    RUN_SEEDER="false"
                fi
            fi
        fi

        break
    done

    cleanup_wizard_inputrc
    WIZ_ACTIVE=false
    clear_wizard_screen

    # Garantizar límites consistentes también en modo no interactivo / personalizado
    validate_upload_limits
}

print_summary() {
    log_section "Resumen de la instalación"
    printf '  Modo:           %b%s%b\n' "$C_BOLD" "$INSTALL_MODE" "$C_RESET"
    printf '  Componentes:    %b%s%b\n' "$C_BOLD" "${SELECTED_COMPONENTS[*]}" "$C_RESET"
    printf '  Servidor:       %s (%s)\n' "$SERVER_IP" "$OS_PRETTY"

    if has_component "nodo" || has_component "horizon" || has_component "reverb"; then
        printf '  App:            %s | %s | Usuario: %s\n' "$APP_DIR" "$APP_URL" "$APP_USER"
        if [[ "$APP_CLONE_REPO" == "true" ]]; then
            printf '  Repositorio:    %s (%s, %s)\n' "$APP_REPO_URL" "$APP_BRANCH" "$([[ "$APP_REPO_PRIVATE" == "true" ]] && echo 'privado con PAT' || echo 'público')"
        fi
        printf '  Entorno:        APP_ENV=%s | APP_DEBUG=%s\n' "$APP_ENV" "$APP_DEBUG"
        printf '  Límites carga:  upload=%s / post=%s / nginx=%s\n' "$UPLOAD_MAX_FILESIZE" "$POST_MAX_SIZE" "$CLIENT_MAX_BODY_SIZE"
        printf '  MariaDB:        %s@%s:%s/%s\n' "$DB_USERNAME" "$DB_HOST" "$DB_PORT" "$DB_DATABASE"
        printf '  Redis:          %s:%s (auth=%s)\n' "$REDIS_HOST" "$REDIS_PORT" "$([[ -n "$REDIS_PASSWORD" ]] && echo 'sí' || echo 'no')"
        printf '  MongoDB:        %s:%s/%s (auth=%s)\n' "$MONGO_HOST" "$MONGO_PORT" "$MONGO_DATABASE" "$MONGO_AUTH_ENABLED"
        printf '  MinIO:          %s (bucket: %s)\n' "$MINIO_ENDPOINT" "$MINIO_BUCKET"
        printf '  Reverb:         %s:%s (VITE=%s:%s)\n' "$REVERB_HOST" "$REVERB_PORT" "$VITE_REVERB_HOST" "$VITE_REVERB_PORT"
        printf '  Ring Code:      HTTPS=%s | Coturn=%s | FCM=%s | Rol=%s\n' "${RINGCODE_HTTPS_MODE:-hybrid}" "${COTURN_INSTALL:-false}" "${FCM_ENABLED:-false}" "${RINGCODE_DEFAULT_APP_ROLE:-Usuario RingCode}"
    fi

    if has_component "balanceador"; then
        printf '  Balanceador:    %s:%s | método=%s\n' "$LB_DOMAIN" "$LB_PORT" "$LB_STICKY_METHOD"
        printf '  Nodos Mañutí:   %s\n' "${LB_NODES:-<ninguno>}"
        printf '  Nodos Reverb:   %s\n' "${LB_REVERB_NODES:-<ninguno>}"
    fi
    printf '  Log:            %s\n\n' "$LOG_FILE"
}
