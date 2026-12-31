#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo de despliegue de aplicación Laravel, .env, permisos y build
# =============================================================================

build_mongo_dsn() {
    if [[ "$MONGO_AUTH_ENABLED" == "true" && -n "$MONGO_USERNAME" && -n "$MONGO_PASSWORD" ]]; then
        printf 'mongodb://%s:%s@%s:%s/%s?authSource=admin' \
            "$MONGO_USERNAME" "$MONGO_PASSWORD" "$MONGO_HOST" "$MONGO_PORT" "$MONGO_DATABASE"
    else
        printf 'mongodb://%s:%s/%s' "$MONGO_HOST" "$MONGO_PORT" "$MONGO_DATABASE"
    fi
}

apply_app_permissions() {
    log_info "Aplicando propietarios, permisos y ACLs en ${APP_DIR}..."
    usermod -aG www-data "$APP_USER" 2>/dev/null || true

    chown -R "${APP_USER}:www-data" "$APP_DIR"
    find "$APP_DIR" -type d -exec chmod 775 {} +
    find "$APP_DIR" -type f -exec chmod 664 {} +
    chmod g+s "$APP_DIR"

    mkdir -p "${APP_DIR}/storage/logs" \
             "${APP_DIR}/storage/framework/cache/data" \
             "${APP_DIR}/storage/framework/sessions" \
             "${APP_DIR}/storage/framework/views" \
             "${APP_DIR}/bootstrap/cache"

    chmod -R 775 "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

    [[ -f "${APP_DIR}/artisan" ]] && chmod +x "${APP_DIR}/artisan"
    if [[ -d "${APP_DIR}/node_modules/.bin" ]]; then
        chmod +x "${APP_DIR}/node_modules/.bin/"* 2>/dev/null || true
    fi

    if [[ -f "${APP_DIR}/.env" ]]; then
        chown "${APP_USER}:www-data" "${APP_DIR}/.env"
        chmod 640 "${APP_DIR}/.env"
    fi

    if command -v setfacl >/dev/null 2>&1; then
        setfacl -R -m "u:www-data:rwx" -m "u:${APP_USER}:rwx" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
        setfacl -R -d -m "u:www-data:rwx" -m "u:${APP_USER}:rwx" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
    fi
}

configure_env_file() {
    local env_file="${APP_DIR}/.env"

    if [[ ! -f "$env_file" ]]; then
        if [[ -f "${APP_DIR}/.env.example" ]]; then
            cp "${APP_DIR}/.env.example" "$env_file"
        else
            die "No existe .env ni .env.example en ${APP_DIR}."
        fi
    fi

    log_info "Escribiendo variables de entorno en ${env_file}..."

    local mongo_dsn
    mongo_dsn="$(build_mongo_dsn)"

    # App
    set_env_var "$env_file" "APP_NAME" "$(env_quote "$APP_NAME")"
    set_env_var "$env_file" "APP_ENV" "$APP_ENV"
    set_env_var "$env_file" "APP_DEBUG" "$APP_DEBUG"
    set_env_var "$env_file" "APP_URL" "$APP_URL"
    set_env_var "$env_file" "TRUST_PROXIES" "$TRUST_PROXIES"

    # MariaDB
    set_env_var "$env_file" "DB_CONNECTION" "mysql"
    set_env_var "$env_file" "DB_HOST" "$DB_HOST"
    set_env_var "$env_file" "DB_PORT" "$DB_PORT"
    set_env_var "$env_file" "DB_DATABASE" "$DB_DATABASE"
    set_env_var "$env_file" "DB_USERNAME" "$DB_USERNAME"
    set_env_var "$env_file" "DB_PASSWORD" "$(env_quote "$DB_PASSWORD")"

    # Redis (sesiones, caché y colas compartidas)
    set_env_var "$env_file" "SESSION_DRIVER" "redis"
    set_env_var "$env_file" "QUEUE_CONNECTION" "redis"
    set_env_var "$env_file" "CACHE_STORE" "redis"
    set_env_var "$env_file" "REDIS_CLIENT" "phpredis"
    set_env_var "$env_file" "REDIS_HOST" "$REDIS_HOST"
    set_env_var "$env_file" "REDIS_PORT" "$REDIS_PORT"
    set_env_var "$env_file" "REDIS_PASSWORD" "$(env_quote "$REDIS_PASSWORD")"

    # Correo
    set_env_var "$env_file" "MAIL_MAILER" "$MAIL_MAILER"
    set_env_var "$env_file" "MAIL_HOST" "$MAIL_HOST"
    set_env_var "$env_file" "MAIL_PORT" "$MAIL_PORT"
    set_env_var "$env_file" "MAIL_USERNAME" "$(env_quote "$MAIL_USERNAME")"
    set_env_var "$env_file" "MAIL_PASSWORD" "$(env_quote "$MAIL_PASSWORD")"
    set_env_var "$env_file" "MAIL_FROM_ADDRESS" "$(env_quote "$MAIL_FROM_ADDRESS")"
    set_env_var "$env_file" "MAIL_FROM_NAME" '"${APP_NAME}"'

    # MongoDB
    set_env_var "$env_file" "DB_MONGO_CONNECTION" "mongodb"
    set_env_var "$env_file" "MONGODB_DSN" "$(env_quote "$mongo_dsn")"
    set_env_var "$env_file" "DB_MONGO_HOST" "$MONGO_HOST"
    set_env_var "$env_file" "DB_MONGO_PORT" "$MONGO_PORT"
    set_env_var "$env_file" "DB_MONGO_DATABASE" "$MONGO_DATABASE"
    set_env_var "$env_file" "DB_MONGO_USERNAME" "$(env_quote "$MONGO_USERNAME")"
    set_env_var "$env_file" "DB_MONGO_PASSWORD" "$(env_quote "$MONGO_PASSWORD")"
    set_env_var "$env_file" "DB_MONGO_AUTH_DATABASE" "$([[ "$MONGO_AUTH_ENABLED" == "true" ]] && echo 'admin' || echo '')"

    # Reverb + Vite
    set_env_var "$env_file" "BROADCAST_CONNECTION" "reverb"
    set_env_var "$env_file" "REVERB_APP_ID" "$REVERB_APP_ID"
    set_env_var "$env_file" "REVERB_APP_KEY" "$REVERB_APP_KEY"
    set_env_var "$env_file" "REVERB_APP_SECRET" "$REVERB_APP_SECRET"
    set_env_var "$env_file" "REVERB_HOST" "$(env_quote "$REVERB_HOST")"
    set_env_var "$env_file" "REVERB_PORT" "$REVERB_PORT"
    set_env_var "$env_file" "REVERB_SCHEME" "$REVERB_SCHEME"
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
    set_env_var "$env_file" "AWS_ENDPOINT" "$MINIO_ENDPOINT"
    set_env_var "$env_file" "AWS_URL" "$MINIO_PUBLIC_URL"
    set_env_var "$env_file" "AWS_USE_PATH_STYLE_ENDPOINT" "true"

    # Database Backup (README.md sección 16)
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

    chown "${APP_USER}:www-data" "$env_file"
    chmod 640 "$env_file"
}

install_app() {
    log_section "Desplegando aplicación Mañutí en ${APP_DIR}"

    mkdir -p "$(dirname "$APP_DIR")"
    chown "${APP_USER}:www-data" "$(dirname "$APP_DIR")" 2>/dev/null || true

    if [[ "$APP_CLONE_REPO" == "true" ]]; then
        if [[ -d "$APP_DIR" && -n "$(ls -A "$APP_DIR" 2>/dev/null)" ]]; then
            local backup_dir="${APP_DIR}.bak.$(date +%Y%m%d%H%M%S)"
            log_warn "${APP_DIR} no está vacío; respaldando en ${backup_dir}..."
            mv "$APP_DIR" "$backup_dir"
        fi
        if [[ "$APP_REPO_PRIVATE" == "true" && -n "$APP_REPO_PAT" && "$APP_REPO_URL" == https://* ]]; then
            log_info "Clonando ${APP_REPO_URL} (rama: ${APP_BRANCH}, autenticación con PAT)..."
            local tmp_cred repo_host clone_rc=0
            tmp_cred="$(mktemp)"
            repo_host="$(printf '%s' "$APP_REPO_URL" | sed -E 's|^https://([^/]+).*|\1|')"
            printf 'https://x-access-token:%s@%s\n' "$APP_REPO_PAT" "$repo_host" > "$tmp_cred"
            chown "${APP_USER}:www-data" "$tmp_cred" 2>/dev/null || chown "$APP_USER" "$tmp_cred" 2>/dev/null || true
            chmod 600 "$tmp_cred"
            run_as_app_user "GIT_TERMINAL_PROMPT=0 git -c credential.helper='store --file=${tmp_cred}' clone --branch '${APP_BRANCH}' '${APP_REPO_URL}' '${APP_DIR}'" || clone_rc=$?
            rm -f "$tmp_cred"
            (( clone_rc == 0 )) || die "No se pudo clonar el repositorio privado. Verifica el PAT, la URL o conectividad."
        else
            log_info "Clonando ${APP_REPO_URL} (rama: ${APP_BRANCH})..."
            run_as_app_user "GIT_TERMINAL_PROMPT=0 git clone --branch '${APP_BRANCH}' '${APP_REPO_URL}' '${APP_DIR}'" \
                || die "No se pudo clonar el repositorio. Verifica credenciales Git o conectividad."
        fi
    fi

    [[ -f "${APP_DIR}/artisan" ]] || die "No se encontró ${APP_DIR}/artisan."

    configure_env_file
    apply_app_permissions

    # Instalar dependencias Composer (sin disparar post-install-cmd si no se desea sudo interactivo)
    log_info "Ejecutando composer install..."
    local composer_flags="--no-interaction --optimize-autoloader"
    [[ "$APP_ENV" == "production" ]] && composer_flags="$composer_flags --no-dev"
    run_as_app_user "cd '${APP_DIR}' && composer install ${composer_flags} --no-scripts" \
        && run_as_app_user "cd '${APP_DIR}' && php artisan package:discover --ansi" \
        || die "Falló composer install."

    # Generar APP_KEY si está vacío
    local current_key
    current_key="$(grep -E '^APP_KEY=' "${APP_DIR}/.env" | head -n1 | cut -d'=' -f2-)"
    if [[ -z "$current_key" ]]; then
        log_info "Generando APP_KEY..."
        run_as_app_user "cd '${APP_DIR}' && php artisan key:generate --force"
    fi

    # Frontend build solo cuando este servidor sirve web (nodo / monolito)
    if has_component "nodo" || [[ "$INSTALL_MODE" == "monolito" ]]; then
        log_info "Instalando dependencias npm y compilando assets con Vite..."
        run_as_app_user "cd '${APP_DIR}' && npm install"
        chmod +x "${APP_DIR}/node_modules/.bin/"* 2>/dev/null || true
        run_as_app_user "cd '${APP_DIR}' && npm run build" \
            || die "Falló npm run build."
    fi

    # Migraciones y seeders opcionales
    if [[ "$RUN_MIGRATIONS" == "true" ]]; then
        log_info "Ejecutando migraciones de base de datos..."
        local migrate_cmd="php artisan migrate --force"
        if [[ "$INSTALL_MODE" == "monolito" ]]; then
            migrate_cmd="php artisan migrate:fresh --force"
        fi
        [[ "$RUN_SEEDER" == "true" ]] && migrate_cmd="${migrate_cmd} --seed"
        run_as_app_user "cd '${APP_DIR}' && ${migrate_cmd}" \
            || die "Fallaron las migraciones. Revisa credenciales de MariaDB/MongoDB."
    fi

    # Limpieza de cachés y permisos finales
    run_as_app_user "cd '${APP_DIR}' && php artisan optimize:clear"
    apply_app_permissions

    log_ok "Aplicación Mañutí desplegada correctamente en ${APP_DIR}."
}
