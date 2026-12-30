#!/usr/bin/env bash
# =============================================================================
# Mañutí - Instalador Universal (Monolito y Distribuido / Balanceado)
# Compatible con Ubuntu 24.04 / 26.04.1
#
# Uso:
#   sudo bash scripts/install/install.sh
#   sudo bash scripts/install/install.sh --config /ruta/manuti-install.conf
#   sudo bash scripts/install/install.sh --config /ruta/manuti-install.conf --non-interactive
# =============================================================================

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"
# shellcheck source=lib/config.sh
source "${SCRIPT_DIR}/lib/config.sh"
# shellcheck source=modules/base.sh
source "${SCRIPT_DIR}/modules/base.sh"
# shellcheck source=modules/mongo.sh
source "${SCRIPT_DIR}/modules/mongo.sh"
# shellcheck source=modules/mariadb.sh
source "${SCRIPT_DIR}/modules/mariadb.sh"
# shellcheck source=modules/redis.sh
source "${SCRIPT_DIR}/modules/redis.sh"
# shellcheck source=modules/minio.sh
source "${SCRIPT_DIR}/modules/minio.sh"
# shellcheck source=modules/php.sh
source "${SCRIPT_DIR}/modules/php.sh"
# shellcheck source=modules/node.sh
source "${SCRIPT_DIR}/modules/node.sh"
# shellcheck source=modules/composer.sh
source "${SCRIPT_DIR}/modules/composer.sh"
# shellcheck source=modules/app.sh
source "${SCRIPT_DIR}/modules/app.sh"
# shellcheck source=modules/horizon.sh
source "${SCRIPT_DIR}/modules/horizon.sh"
# shellcheck source=modules/reverb.sh
source "${SCRIPT_DIR}/modules/reverb.sh"
# shellcheck source=modules/nginx_node.sh
source "${SCRIPT_DIR}/modules/nginx_node.sh"
# shellcheck source=modules/nginx_lb.sh
source "${SCRIPT_DIR}/modules/nginx_lb.sh"
# shellcheck source=modules/ringcode.sh
source "${SCRIPT_DIR}/modules/ringcode.sh"

trap 'cleanup_wizard_inputrc 2>/dev/null || true; log_error "Error en línea $LINENO del comando: $BASH_COMMAND (log: $LOG_FILE)"' ERR
trap 'cleanup_wizard_inputrc 2>/dev/null || true' EXIT

CONFIG_FILE=""
NON_INTERACTIVE="false"
SAVE_CONFIG_PATH="${SCRIPT_DIR}/manuti-install.conf"

usage() {
    cat <<EOF
Uso: sudo bash $0 [opciones]

Opciones:
  -c, --config ARCHIVO     Cargar respuestas desde un archivo de configuración
  -n, --non-interactive    Ejecutar sin hacer preguntas (requiere --config)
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
        die "El modo --non-interactive requiere especificar --config ARCHIVO."
    fi
}

final_health_report() {
    log_section "Verificación final de servicios"
    local svc
    for svc in mongod mariadb redis-server minio "php${PHP_VERSION}-fpm" nginx supervisor coturn; do
        if systemctl list-unit-files "${svc}.service" >/dev/null 2>&1 && systemctl is-enabled "$svc" >/dev/null 2>&1; then
            if systemctl is-active --quiet "$svc"; then
                log_ok "Servicio ${svc}: activo"
            else
                log_warn "Servicio ${svc}: NO activo (revisa: sudo systemctl status ${svc})"
            fi
        fi
    done

    if command -v supervisorctl >/dev/null 2>&1 && systemctl is-active --quiet supervisor; then
        printf '\n%bEstado de Supervisor:%b\n' "$C_BOLD" "$C_RESET"
        supervisorctl status || true
    fi

    log_section "Instalación finalizada"
    log_info "Log completo guardado en: ${LOG_FILE}"
    if [[ -f "$SAVE_CONFIG_PATH" ]]; then
        log_info "Configuración reutilizable guardada en: ${SAVE_CONFIG_PATH}"
    fi
    if has_component "nodo" || [[ "$INSTALL_MODE" == "monolito" ]]; then
        log_info "URL de acceso: ${APP_URL}"
    fi
    if has_component "minio"; then
        log_info "Consola MinIO: http://${SERVER_IP}:${MINIO_CONSOLE_PORT}"
    fi
    if has_component "balanceador"; then
        log_info "Balanceador Nginx: http://${LB_DOMAIN}:${LB_PORT}"
    fi
}

main() {
    parse_args "$@"
    require_root
    init_logging
    detect_os

    if [[ -n "$CONFIG_FILE" ]]; then
        log_info "Cargando configuración desde ${CONFIG_FILE}..."
        # shellcheck source=/dev/null
        source "$CONFIG_FILE"
        set_defaults
    fi

    if [[ "$NON_INTERACTIVE" != "true" ]]; then
        collect_configuration
    fi

    if has_component "nodo" || has_component "horizon" || has_component "reverb"; then
        validate_app_dir
    fi

    print_summary

    if [[ "$NON_INTERACTIVE" != "true" ]]; then
        local proceed="true"
        ask_yes_no proceed "¿Deseas iniciar la instalación con esta configuración?" "y"
        [[ "$proceed" == "true" ]] || { log_warn "Instalación cancelada por el usuario."; exit 0; }

        local save_cfg="true"
        ask_yes_no save_cfg "¿Guardar estas respuestas en ${SAVE_CONFIG_PATH} para reusarlas o depurar?" "y"
        [[ "$save_cfg" == "true" ]] && save_config_file "$SAVE_CONFIG_PATH"
    fi

    # Redirigir salida también al archivo de log
    exec > >(tee -a "$LOG_FILE") 2>&1

    # 1. Base del sistema
    install_base

    # 2. Servicios de datos (solo los seleccionados)
    has_component "mongo" && install_mongo
    has_component "maria" && install_mariadb
    has_component "redis" && install_redis
    has_component "minio" && install_minio

    # 3. Runtime (PHP/Composer para nodo, horizon o reverb; Node solo para nodo/monolito)
    local needs_php=false
    local needs_app=false
    if has_component "nodo" || has_component "horizon" || has_component "reverb"; then
        needs_php=true
        needs_app=true
    fi

    [[ "$needs_php" == "true" ]] && install_php
    [[ "$needs_php" == "true" ]] && install_composer
    if has_component "nodo" || [[ "$INSTALL_MODE" == "monolito" ]]; then
        install_node
    fi

    # 4. Aplicación Laravel
    [[ "$needs_app" == "true" ]] && install_app

    # 5. Workers (Horizon / Reverb)
    has_component "horizon" && install_horizon
    has_component "reverb" && install_reverb

    # 6. Nginx (Nodo o Balanceador)
    has_component "nodo" && install_nginx_node
    has_component "balanceador" && install_nginx_lb

    # 6b. Configuración específica de Ring Code (WebRTC/Coturn, HTTPS, Scheduler, Permisos/Roles)
    if [[ "$needs_app" == "true" ]]; then
        install_ringcode
    fi

    # 7. Reinicio final limpio si hay servicios web/app
    if has_component "nodo" || [[ "$INSTALL_MODE" == "monolito" ]]; then
        systemctl restart "php${PHP_VERSION}-fpm" || true
        systemctl restart nginx || true
    fi

    final_health_report
}

main "$@"
