#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Reverb (WebSockets con Supervisor)
# =============================================================================

install_reverb() {
    log_section "Configurando Laravel Reverb con Supervisor"

    apt_install supervisor

    local reverb_bind="0.0.0.0"
    [[ "$INSTALL_MODE" == "monolito" ]] && reverb_bind="127.0.0.1"

    [[ "$APP_DIR" == /* ]] || die "APP_DIR debe ser una ruta absoluta para Supervisor. Valor actual: '${APP_DIR}'"
    mkdir -p "${APP_DIR}/storage/logs"
    chown "${APP_USER}:www-data" "${APP_DIR}/storage/logs" 2>/dev/null || true

    cat > /etc/supervisor/conf.d/reverb.conf <<EOF
[program:reverb]
process_name=%(program_name)s
command=/usr/bin/php ${APP_DIR}/artisan reverb:start --host=${reverb_bind} --port=${REVERB_PORT}
autostart=true
autorestart=true
user=${APP_USER}
redirect_stderr=true
stdout_logfile=${APP_DIR}/storage/logs/reverb.log
EOF

    systemctl enable supervisor
    systemctl start supervisor
    supervisorctl reread
    supervisorctl update
    supervisorctl restart reverb || supervisorctl start reverb

    log_ok "Reverb configurado en Supervisor (/etc/supervisor/conf.d/reverb.conf) puerto ${REVERB_PORT}."
}
