#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo MinIO Server + Cliente mc
# =============================================================================

install_minio() {
    log_section "Instalando y configurando MinIO (S3)"

    local minio_arch="amd64"
    [[ "$SERVER_ARCH" == "arm64" ]] && minio_arch="arm64"

    # Crear grupo (GID 988 si está libre) y usuario (UID 999 si está libre)
    if ! getent group minio-user >/dev/null 2>&1; then
        if getent group 988 >/dev/null 2>&1; then
            groupadd minio-user
        else
            groupadd -g 988 minio-user
        fi
    fi

    if ! id minio-user >/dev/null 2>&1; then
        if getent passwd 999 >/dev/null 2>&1; then
            useradd -r -g minio-user -d /home/minio-user -m -s /bin/sh minio-user
        else
            useradd -r -u 999 -g minio-user -d /home/minio-user -m -s /bin/sh minio-user
        fi
    fi

    # Descargar e instalar paquete .deb de MinIO desde GitHub Releases
    # (dl.min.io devuelve 410 Gone tras el archivo del proyecto open-source).
    local tmp_dir
    tmp_dir="$(mktemp -d)"
    local minio_tag="RELEASE.2025-09-07T16-13-09Z"
    local minio_deb_ver="20250907161309.0.0"
    local deb_url="https://github.com/minio/minio/releases/download/${minio_tag}/minio_${minio_deb_ver}_${minio_arch}.deb"
    local deb_fallback="https://dl.min.io/server/minio/release/linux-${minio_arch}/minio_${minio_deb_ver}_${minio_arch}.deb"

    if ! command -v minio >/dev/null 2>&1; then
        log_info "Descargando paquete MinIO (${minio_arch}) desde GitHub Releases..."
        if ! curl -fsSL -o "${tmp_dir}/minio.deb" "$deb_url"; then
            log_warn "Falló la descarga desde GitHub Releases, intentando espejo dl.min.io..."
            curl -fsSL -o "${tmp_dir}/minio.deb" "$deb_fallback" \
                || die "No se pudo descargar MinIO desde ${deb_url}."
        fi
        dpkg -i "${tmp_dir}/minio.deb" || apt-get install -f -y
    else
        log_info "MinIO ya está instalado: $(minio --version | head -n1)"
    fi

    # Directorio de datos
    mkdir -p "$MINIO_DATA_DIR"
    chown -R minio-user:minio-user "$MINIO_DATA_DIR"
    chmod 750 "$MINIO_DATA_DIR"

    # Archivo de entorno /etc/default/minio
    cat > /etc/default/minio <<EOF
# Volumen de almacenamiento
MINIO_VOLUMES="${MINIO_DATA_DIR}"

# Puertos de API S3 y Consola Web
MINIO_OPTS="--address :${MINIO_PORT} --console-address :${MINIO_CONSOLE_PORT}"

# Credenciales de Administrador (Root)
MINIO_ROOT_USER=${MINIO_ROOT_USER}
MINIO_ROOT_PASSWORD=${MINIO_ROOT_PASSWORD}

# URL alcanzable del servidor MinIO
MINIO_SERVER_URL="${MINIO_SERVER_URL}"
EOF
    chmod 640 /etc/default/minio
    chown root:minio-user /etc/default/minio

    systemctl daemon-reload
    systemctl enable minio
    systemctl restart minio

    # Esperar healthcheck de MinIO
    log_info "Esperando a que MinIO responda en http://127.0.0.1:${MINIO_PORT}/minio/health/live..."
    local retries=25
    local ready=false
    while (( retries > 0 )); do
        if curl -fsS "http://127.0.0.1:${MINIO_PORT}/minio/health/live" >/dev/null 2>&1; then
            ready=true
            break
        fi
        sleep 1
        ((retries--))
    done

    if [[ "$ready" != "true" ]]; then
        systemctl status minio --no-pager || true
        die "MinIO no respondió al healthcheck."
    fi

    # Instalar cliente MinIO (mc) desde GitHub Releases
    if ! command -v mc >/dev/null 2>&1; then
        local mc_tag="RELEASE.2025-08-13T08-35-41Z"
        local mc_url="https://github.com/minio/mc/releases/download/${mc_tag}/mc.linux-${minio_arch}.${mc_tag}"
        log_info "Descargando cliente MinIO (mc) desde GitHub Releases..."
        curl -fsSL -o "${tmp_dir}/mc" "$mc_url" \
            || die "No se pudo descargar el cliente mc desde ${mc_url}."
        chmod +x "${tmp_dir}/mc"
        mv "${tmp_dir}/mc" /usr/local/bin/mc
    fi

    rm -rf "$tmp_dir"

    # Configurar alias, bucket y políticas públicas (avatars, branding y architecture)
    # El resto del bucket (ej. database-backups y exportaciones) permanece privado.
    log_info "Configurando alias 'local' y bucket '${MINIO_BUCKET}'..."
    mc alias set local "http://127.0.0.1:${MINIO_PORT}" "$MINIO_ROOT_USER" "$MINIO_ROOT_PASSWORD" >/dev/null
    mc mb --ignore-existing "local/${MINIO_BUCKET}" >/dev/null

    mc anonymous set download "local/${MINIO_BUCKET}/avatars" >/dev/null 2>&1 || true
    mc anonymous set download "local/${MINIO_BUCKET}/branding" >/dev/null 2>&1 || true
    mc anonymous set download "local/${MINIO_BUCKET}/architecture" >/dev/null 2>&1 || true

    log_ok "MinIO activo en API :${MINIO_PORT} / Consola :${MINIO_CONSOLE_PORT} (bucket: ${MINIO_BUCKET})."
}
