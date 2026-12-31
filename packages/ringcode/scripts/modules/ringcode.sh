#!/usr/bin/env bash
# =============================================================================
# Ring Code - Módulo de configuración de servicios Ring Code, WebRTC/Coturn,
# HTTPS (híbrido/estricto), Scheduler, permisos/roles y reinicio de workers.
#
# Diseñado para invocarse desde packages/ringcode/scripts/install-ringcode.sh
# (sobre framework base Mañutí ya instalado) o desde scripts/install/install.sh.
# =============================================================================

configure_ringcode_env() {
    local env_file="${APP_DIR}/.env"
    [[ -f "$env_file" ]] || die "No existe ${env_file}."

    log_info "Escribiendo variables de Ring Code en ${env_file}..."

    set_env_var "$env_file" "RINGCODE_ANDROID_APP_URL" "$(env_quote "${RINGCODE_ANDROID_APP_URL:-}")"
    set_env_var "$env_file" "RINGCODE_PUBLIC_QR_PREFIX" "${RINGCODE_PUBLIC_QR_PREFIX:-q}"
    set_env_var "$env_file" "RINGCODE_DEFAULT_APP_ROLE" "$(env_quote "${RINGCODE_DEFAULT_APP_ROLE:-Usuario RingCode}")"
    set_env_var "$env_file" "RINGCODE_SNAPSHOT_DISK" "${RINGCODE_SNAPSHOT_DISK:-local}"
    set_env_var "$env_file" "RINGCODE_SNAPSHOT_RETENTION_HOURS" "${RINGCODE_SNAPSHOT_RETENTION_HOURS:-24}"
    set_env_var "$env_file" "RINGCODE_EMAIL_VERIFICATION_TTL" "${RINGCODE_EMAIL_VERIFICATION_TTL:-900}"
    set_env_var "$env_file" "RINGCODE_PASSWORD_RESET_TTL" "${RINGCODE_PASSWORD_RESET_TTL:-900}"
    set_env_var "$env_file" "RINGCODE_INVITE_CODE_TTL" "${RINGCODE_INVITE_CODE_TTL:-900}"
    set_env_var "$env_file" "RINGCODE_VISITOR_TOKEN_TTL" "${RINGCODE_VISITOR_TOKEN_TTL:-7200}"
    set_env_var "$env_file" "SECURITY_HSTS_ENABLED" "${SECURITY_HSTS_ENABLED:-false}"

    # Firebase Cloud Messaging (HTTP v1)
    set_env_var "$env_file" "FCM_ENABLED" "${FCM_ENABLED:-false}"
    set_env_var "$env_file" "FCM_PROJECT_ID" "$(env_quote "${FCM_PROJECT_ID:-}")"
    set_env_var "$env_file" "FCM_CREDENTIALS_PATH" "$(env_quote "${FCM_CREDENTIALS_PATH:-}")"
    set_env_var "$env_file" "FCM_TIMEOUT" "${FCM_TIMEOUT:-5}"

    # WebRTC STUN / TURN (Coturn)
    set_env_var "$env_file" "COTURN_STUN_URLS" "$(env_quote "${COTURN_STUN_URLS:-stun:stun.l.google.com:19302}")"
    set_env_var "$env_file" "COTURN_TURN_URLS" "$(env_quote "${COTURN_TURN_URLS:-}")"
    set_env_var "$env_file" "COTURN_STATIC_AUTH_SECRET" "$(env_quote "${COTURN_STATIC_AUTH_SECRET:-}")"
    set_env_var "$env_file" "COTURN_CREDENTIAL_TTL" "${COTURN_CREDENTIAL_TTL:-3600}"

    chown "${APP_USER}:www-data" "$env_file"
    chmod 640 "$env_file"
}

install_coturn_webrtc() {
    if [[ "${COTURN_INSTALL:-false}" != "true" ]]; then
        log_info "Instalación local de Coturn omitida (COTURN_INSTALL=${COTURN_INSTALL:-false}). Se usarán los STUN/TURN configurados en .env."
        return 0
    fi

    log_section "Instalando y configurando Coturn (STUN/TURN para WebRTC)"

    apt_install coturn

    local realm="${COTURN_REALM:-${APP_DOMAIN:-$SERVER_IP}}"
    local listen_port="${COTURN_PORT:-3478}"
    local min_port="${COTURN_MIN_PORT:-49152}"
    local max_port="${COTURN_MAX_PORT:-65535}"
    local secret="${COTURN_STATIC_AUTH_SECRET:-}"
    if [[ -z "$secret" ]]; then
        secret="$(rand_secret 32)"
        COTURN_STATIC_AUTH_SECRET="$secret"
    fi

    local external_ip_line=""
    if [[ -n "${COTURN_EXTERNAL_IP:-}" ]]; then
        external_ip_line="external-ip=${COTURN_EXTERNAL_IP}"
    fi

    if [[ -f /etc/default/coturn ]]; then
        sed -i 's/^#\?TURNSERVER_ENABLED=.*/TURNSERVER_ENABLED=1/' /etc/default/coturn
    fi

    if [[ -f /etc/turnserver.conf ]]; then
        cp -a /etc/turnserver.conf "/etc/turnserver.conf.bak.$(date +%Y%m%d%H%M%S)"
    fi

    cat > /etc/turnserver.conf <<EOF
# =============================================================================
# Coturn — Servidor STUN/TURN para Ring Code (WebRTC)
# Generado automáticamente por el instalador de Ring Code
# =============================================================================
listening-port=${listen_port}
fingerprint
lt-cred-mech
use-auth-secret
static-auth-secret=${secret}
realm=${realm}
min-port=${min_port}
max-port=${max_port}
${external_ip_line}
no-multicast-peers
no-cli
stale-nonce=600
simple-log
log-file=/var/log/turnserver.log
EOF

    chown turnserver:turnserver /etc/turnserver.conf 2>/dev/null || true
    chmod 640 /etc/turnserver.conf

    # Actualizar COTURN_TURN_URLS por defecto si estaba vacío
    if [[ -z "${COTURN_TURN_URLS:-}" ]]; then
        local turn_host="${COTURN_PUBLIC_HOST:-${APP_DOMAIN:-$SERVER_IP}}"
        COTURN_TURN_URLS="turn:${turn_host}:${listen_port}?transport=udp,turn:${turn_host}:${listen_port}?transport=tcp"
    fi

    if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
        ufw allow "${listen_port}/tcp" >/dev/null || true
        ufw allow "${listen_port}/udp" >/dev/null || true
        ufw allow "${min_port}:${max_port}/udp" >/dev/null || true
        log_ok "Puertos Coturn abiertos en UFW (${listen_port}/tcp, ${listen_port}/udp, ${min_port}:${max_port}/udp)."
    fi

    systemctl enable coturn
    systemctl restart coturn
    log_ok "Coturn activo en puerto ${listen_port} (realm=${realm})."
}

install_ringcode_scheduler() {
    log_info "Configurando cron del Laravel Scheduler (limpieza horaria de snapshots)..."
    cat > /etc/cron.d/ringcode-scheduler <<EOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
* * * * * ${APP_USER} cd ${APP_DIR} && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
EOF
    chmod 644 /etc/cron.d/ringcode-scheduler
    log_ok "Scheduler configurado en /etc/cron.d/ringcode-scheduler."
}

configure_ringcode_https() {
    local mode="${RINGCODE_HTTPS_MODE:-hybrid}"
    if [[ "$mode" == "none" ]]; then
        log_info "Configuración automática de HTTPS omitida (RINGCODE_HTTPS_MODE=none)."
        return 0
    fi

    local https_script="${APP_DIR}/packages/ringcode/scripts/enable-https-selfsigned.sh"
    if [[ ! -f "$https_script" ]]; then
        log_warn "No se encontró ${https_script}; omitiendo configuración HTTPS automática."
        return 0
    fi

    local flag="--hybrid"
    [[ "$mode" == "strict" ]] && flag="--strict"

    log_section "Configurando HTTPS en Nginx para Ring Code (modo: ${mode})"
    APP_DIR="${APP_DIR}" APP_USER="${APP_USER}" bash "$https_script" "${APP_DOMAIN:-$SERVER_IP}" "$flag"
}

install_ringcode() {
    log_section "Configurando módulo Ring Code (WebRTC, Permisos, Scheduler y HTTPS)"

    # 1. Coturn opcional (antes de escribir .env para persistir secret y TURN_URLS)
    install_coturn_webrtc

    # 2. Variables de entorno específicas de Ring Code
    configure_ringcode_env

    # 3. Migraciones idempotentes y seeder de permisos/rol Usuario RingCode
    if [[ "${RUN_MIGRATIONS:-true}" == "true" ]]; then
        log_info "Verificando migraciones pendientes de Ring Code..."
        run_as_app_user "cd '${APP_DIR}' && php artisan migrate --force"
    fi

    if [[ "${RUN_SEEDER:-true}" == "true" ]]; then
        log_info "Poblando permisos de Ring Code y rol '${RINGCODE_DEFAULT_APP_ROLE:-Usuario RingCode}'..."
        run_as_app_user "cd '${APP_DIR}' && php artisan ringcode:seed"
    fi

    # 4. Cron del Laravel Scheduler (CleanupCallSnapshotsJob cada hora)
    install_ringcode_scheduler

    # 5. HTTPS en Nginx (híbrido o estricto) + build de Vite + optimize:clear
    if has_component "nodo" || [[ "${INSTALL_MODE:-monolito}" == "monolito" ]]; then
        configure_ringcode_https
    else
        run_as_app_user "cd '${APP_DIR}' && php artisan optimize:clear"
    fi

    # 6. Recargar Horizon y Reverb para asegurar colas high/default/low y config actualizada
    if command -v supervisorctl >/dev/null 2>&1 && systemctl is-active --quiet supervisor; then
        run_as_app_user "cd '${APP_DIR}' && php artisan horizon:terminate" || true
        supervisorctl restart reverb || true
        log_ok "Horizon y Reverb recargados con la configuración de Ring Code."
    fi

    log_ok "Módulo Ring Code configurado correctamente."
}
