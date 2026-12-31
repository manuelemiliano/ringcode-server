#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Horizon (Supervisor worker de colas Redis)
# =============================================================================

install_horizon() {
    log_section "Configurando Horizon con Supervisor"

    apt_install supervisor

    # Herramientas de cliente necesarias en el worker para Database Backup (README.md §16.2)
    if ! command -v mysqldump >/dev/null 2>&1 || ! command -v mysql >/dev/null 2>&1; then
        apt_install mariadb-client || true
    fi
    if ! command -v mongodump >/dev/null 2>&1 || ! command -v mongorestore >/dev/null 2>&1; then
        DEBIAN_FRONTEND=noninteractive apt-get install -y mongodb-database-tools \
            || log_warn "Recuerda instalar mongodb-database-tools si este worker ejecutará respaldos de MongoDB."
    fi

    [[ "$APP_DIR" == /* ]] || die "APP_DIR debe ser una ruta absoluta para Supervisor. Valor actual: '${APP_DIR}'"
    mkdir -p "${APP_DIR}/storage/logs"
    chown "${APP_USER}:www-data" "${APP_DIR}/storage/logs" 2>/dev/null || true

    cat > /etc/supervisor/conf.d/horizon.conf <<EOF
[program:horizon]
process_name=%(program_name)s
command=/usr/bin/php ${APP_DIR}/artisan horizon
autostart=true
autorestart=true
user=${APP_USER}
redirect_stderr=true
stdout_logfile=${APP_DIR}/storage/logs/horizon.log
stopwaitsecs=3600
EOF

    systemctl enable supervisor
    systemctl start supervisor
    supervisorctl reread
    supervisorctl update
    supervisorctl restart horizon || supervisorctl start horizon

    log_ok "Horizon configurado en Supervisor (/etc/supervisor/conf.d/horizon.conf)."
}
