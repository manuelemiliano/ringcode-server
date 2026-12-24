#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo base del sistema
# =============================================================================

install_base() {
    log_section "1. Preparando dependencias base del sistema"
    apt_update_once
    apt_install \
        ca-certificates \
        curl \
        wget \
        gnupg \
        lsb-release \
        software-properties-common \
        git \
        unzip \
        acl \
        python3 \
        python3-pip \
        openssl

    # Asegurar que el usuario APP_USER exista cuando se va a desplegar la app o workers
    if [[ -n "${APP_USER:-}" && "$APP_USER" != "root" ]]; then
        if ! id "$APP_USER" >/dev/null 2>&1; then
            log_info "Creando usuario del sistema '${APP_USER}'..."
            useradd -m -s /bin/bash "$APP_USER"
        fi
    fi

    log_ok "Dependencias base listas."
}
