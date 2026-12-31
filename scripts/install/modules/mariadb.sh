#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo MariaDB Server (desatendido, reemplaza mysql_secure_installation)
# =============================================================================

install_mariadb() {
    log_section "Instalando y configurando MariaDB"

    apt_install mariadb-server mariadb-client

    # Configurar bind-address y puerto
    local custom_cnf="/etc/mysql/mariadb.conf.d/60-manuti.cnf"
    cat > "$custom_cnf" <<EOF
[mysqld]
bind-address = ${DB_BIND_ADDRESS}
port = ${DB_PORT}
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
EOF

    systemctl enable mariadb
    systemctl restart mariadb

    # Esperar a que MariaDB acepte conexiones
    local retries=20
    while (( retries > 0 )); do
        if mariadb-admin ping --silent >/dev/null 2>&1 || mysqladmin ping --silent >/dev/null 2>&1; then
            break
        fi
        sleep 1
        ((retries--))
    done

    local sql_cmd="mariadb"
    command -v mariadb >/dev/null 2>&1 || sql_cmd="mysql"

    # Ejecutar SQL como root (en instalación limpia funciona por socket local;
    # si ya se cambió la contraseña previamente, intentar con DB_ROOT_PASSWORD)
    local root_auth=""
    if "$sql_cmd" -u root -e "SELECT 1;" >/dev/null 2>&1; then
        root_auth="-u root"
    elif [[ -n "$DB_ROOT_PASSWORD" ]] && "$sql_cmd" -u root -p"${DB_ROOT_PASSWORD}" -e "SELECT 1;" >/dev/null 2>&1; then
        root_auth="-u root -p${DB_ROOT_PASSWORD}"
    else
        die "No se pudo autenticar como root en MariaDB."
    fi

    local user_host="localhost"
    [[ "$INSTALL_MODE" == "distribuido" || "$DB_BIND_ADDRESS" == "0.0.0.0" ]] && user_host="%"

    log_info "Asegurando MariaDB (equivalente desatendido a mysql_secure_installation)..."
    "$sql_cmd" $root_auth <<SQL
-- Eliminar usuarios anónimos
DELETE FROM mysql.user WHERE User='';
-- Eliminar base de datos de prueba
DROP DATABASE IF EXISTS test;
DELETE FROM mysql.db WHERE Db='test' OR Db='test\\_%';

-- Configurar contraseña de root (usando mysql_native_password / password)
ALTER USER 'root'@'localhost' IDENTIFIED BY '${DB_ROOT_PASSWORD}';

-- Crear base de datos de la aplicación
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Crear usuario local y/o remoto según modo
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'localhost';
SQL

    if [[ "$user_host" == "%" ]]; then
        "$sql_cmd" -u root -p"${DB_ROOT_PASSWORD}" <<SQL
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'%';
SQL
    fi

    if [[ "$DB_ALLOW_PREFLIGHT_GRANTS" == "true" ]]; then
        log_info "Otorgando permisos CREATE/DROP para validación profunda de backups..."
        "$sql_cmd" -u root -p"${DB_ROOT_PASSWORD}" <<SQL
GRANT CREATE, DROP, ALTER, INDEX, INSERT, UPDATE, DELETE, SELECT, REFERENCES ON \`backup_preflight_%\`.* TO '${DB_USERNAME}'@'localhost';
SQL
        if [[ "$user_host" == "%" ]]; then
            "$sql_cmd" -u root -p"${DB_ROOT_PASSWORD}" <<SQL
GRANT CREATE, DROP, ALTER, INDEX, INSERT, UPDATE, DELETE, SELECT, REFERENCES ON \`backup_preflight_%\`.* TO '${DB_USERNAME}'@'%';
SQL
        fi
    fi

    "$sql_cmd" -u root -p"${DB_ROOT_PASSWORD}" -e "FLUSH PRIVILEGES;"

    systemctl restart mariadb
    log_ok "MariaDB configurado. Base: '${DB_DATABASE}', Usuario: '${DB_USERNAME}' (${DB_BIND_ADDRESS}:${DB_PORT})."
}
