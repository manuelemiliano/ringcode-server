#!/usr/bin/env bash
# =============================================================================
# Ring Code — Instalador / Configurador sobre Framework Base Mañutí
#
# Úsalo cuando el servidor ya cuenta con el framework base instalado
# (PHP 8.5, Nginx, MariaDB, Redis, MongoDB, Horizon, Reverb) y deseas dejar
# completamente funcional Ring Code:
#   - Dependencias Composer/NPM y permisos de directorios
#   - Variables de entorno (.env) de Ring Code, WebRTC/Coturn y FCM
#   - Migraciones y Seeder de roles/permisos (php artisan ringcode:seed:
#     'Usuario RingCode' + Super Admin)
#   - Cron del Laravel Scheduler (limpieza automática de snapshots)
#   - Instalación opcional de Coturn (STUN/TURN para WebRTC fuera de LAN)
#   - Certificado autofirmado X.509 v3 + HTTPS en Nginx (modo --hybrid o --strict)
#   - Recarga de Horizon (colas high/default/low) y Reverb
#
# Uso:
#   sudo bash packages/ringcode/scripts/install-ringcode.sh
#   sudo bash packages/ringcode/scripts/install-ringcode.sh --config packages/ringcode/scripts/ringcode-install.conf
#   sudo bash packages/ringcode/scripts/install-ringcode.sh --config packages/ringcode/scripts/ringcode-install.conf --non-interactive
# =============================================================================

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../../.." && pwd)"
INSTALL_DIR="${ROOT_DIR}/scripts/install"

# shellcheck source=/dev/null
source "${INSTALL_DIR}/lib/common.sh"
# shellcheck source=modules/ringcode.sh
source "${SCRIPT_DIR}/modules/ringcode.sh"

CONFIG_FILE=""
NON_INTERACTIVE="false"
SELECTED_COMPONENTS=(nodo horizon reverb)
INSTALL_MODE="monolito"

usage() {
    cat <<EOF
Uso: sudo bash $0 [opciones]

Opciones:
  -c, --config ARCHIVO     Cargar parámetros desde archivo (ej. packages/ringcode/scripts/ringcode-install.conf)
  -n, --non-interactive    Ejecutar sin preguntas (requiere --config)
  -h, --help               Mostrar esta ayuda
EOF
}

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
        -h|--help)
            usage
            exit 0
            ;;
        *)
            die "Opción desconocida: $1 (usa --help)"
            ;;
    esac
done

require_root
init_logging
detect_os

# Valores por defecto
APP_DIR="${APP_DIR:-${ROOT_DIR}}"
APP_USER="${APP_USER:-${SUDO_USER:-manuelaguado}}"
[[ "$APP_USER" == "root" ]] && APP_USER="manuelaguado"
APP_DOMAIN="${APP_DOMAIN:-${SERVER_IP}}"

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
COTURN_REALM="${COTURN_REALM:-${APP_DOMAIN}}"
COTURN_PORT="${COTURN_PORT:-3478}"
COTURN_MIN_PORT="${COTURN_MIN_PORT:-49152}"
COTURN_MAX_PORT="${COTURN_MAX_PORT:-65535}"
COTURN_EXTERNAL_IP="${COTURN_EXTERNAL_IP:-}"
COTURN_PUBLIC_HOST="${COTURN_PUBLIC_HOST:-${APP_DOMAIN}}"
COTURN_STUN_URLS="${COTURN_STUN_URLS:-stun:stun.l.google.com:19302}"
COTURN_TURN_URLS="${COTURN_TURN_URLS:-}"
COTURN_STATIC_AUTH_SECRET="${COTURN_STATIC_AUTH_SECRET:-}"
COTURN_CREDENTIAL_TTL="${COTURN_CREDENTIAL_TTL:-3600}"

FCM_ENABLED="${FCM_ENABLED:-false}"
FCM_PROJECT_ID="${FCM_PROJECT_ID:-}"
FCM_CREDENTIALS_PATH="${FCM_CREDENTIALS_PATH:-}"
FCM_TIMEOUT="${FCM_TIMEOUT:-5}"

RUN_COMPOSER_INSTALL="${RUN_COMPOSER_INSTALL:-true}"
RUN_MIGRATIONS="${RUN_MIGRATIONS:-true}"
RUN_SEEDER="${RUN_SEEDER:-true}"

if [[ -n "$CONFIG_FILE" ]]; then
    log_info "Cargando configuración desde ${CONFIG_FILE}..."
    # shellcheck source=/dev/null
    source "$CONFIG_FILE"
fi

if [[ "$NON_INTERACTIVE" != "true" ]]; then
    log_section "Asistente de configuración de Ring Code"
    read -r -p "Directorio de la aplicación [${APP_DIR}]: " inp && [[ -n "$inp" ]] && APP_DIR="$inp"
    read -r -p "Usuario dueño de la aplicación [${APP_USER}]: " inp && [[ -n "$inp" ]] && APP_USER="$inp"
    read -r -p "IP o dominio de acceso [${APP_DOMAIN}]: " inp && [[ -n "$inp" ]] && APP_DOMAIN="$inp"
    read -r -p "Modo HTTPS en Nginx (hybrid / strict / none) [${RINGCODE_HTTPS_MODE}]: " inp && [[ -n "$inp" ]] && RINGCODE_HTTPS_MODE="$inp"
    read -r -p "¿Instalar servidor Coturn (TURN para WebRTC fuera de LAN)? (true/false) [${COTURN_INSTALL}]: " inp && [[ -n "$inp" ]] && COTURN_INSTALL="$inp"
    if [[ "$COTURN_INSTALL" == "true" ]]; then
        read -r -p "IP pública externa para Coturn (vacío si es red local) [${COTURN_EXTERNAL_IP}]: " inp && [[ -n "$inp" ]] && COTURN_EXTERNAL_IP="$inp"
        COTURN_REALM="${APP_DOMAIN}"
        COTURN_PUBLIC_HOST="${APP_DOMAIN}"
    fi
    read -r -p "¿Habilitar notificaciones push Firebase FCM HTTP v1? (true/false) [${FCM_ENABLED}]: " inp && [[ -n "$inp" ]] && FCM_ENABLED="$inp"
    if [[ "$FCM_ENABLED" == "true" ]]; then
        read -r -p "Firebase Project ID [${FCM_PROJECT_ID}]: " inp && [[ -n "$inp" ]] && FCM_PROJECT_ID="$inp"
        read -r -p "Ruta al JSON de cuenta de servicio Firebase [${FCM_CREDENTIALS_PATH}]: " inp && [[ -n "$inp" ]] && FCM_CREDENTIALS_PATH="$inp"
    fi
fi

[[ -f "${APP_DIR}/artisan" ]] || die "No se encontró ${APP_DIR}/artisan."
[[ -f "${APP_DIR}/.env" ]] || die "No se encontró ${APP_DIR}/.env. Instala primero el framework base o copia .env.example y agrega packages/ringcode/.env.ringcode.example."

if [[ "$RUN_COMPOSER_INSTALL" == "true" ]]; then
    log_section "Verificando dependencias PHP (Composer) y Node (npm)"
    run_as_app_user "cd '${APP_DIR}' && composer install --no-interaction --optimize-autoloader --no-scripts"
    run_as_app_user "cd '${APP_DIR}' && php artisan package:discover --ansi"
    if [[ ! -d "${APP_DIR}/node_modules" ]]; then
        run_as_app_user "cd '${APP_DIR}' && npm install"
    fi
fi

install_ringcode

log_section "Verificación final de Ring Code"
for svc in nginx "php8.5-fpm" redis-server mariadb mongod supervisor; do
    if systemctl is-active --quiet "$svc" 2>/dev/null; then
        log_ok "Servicio ${svc}: activo"
    fi
done
if [[ "$COTURN_INSTALL" == "true" ]]; then
    systemctl is-active --quiet coturn && log_ok "Servicio coturn: activo" || log_warn "Servicio coturn: revisar systemctl status coturn"
fi
if command -v supervisorctl >/dev/null 2>&1; then
    supervisorctl status || true
fi

log_ok "Ring Code configurado y listo en ${APP_DOMAIN} (modo HTTPS: ${RINGCODE_HTTPS_MODE})."
