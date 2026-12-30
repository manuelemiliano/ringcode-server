#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Node.js y npm (necesario para Vite / npm run build)
# =============================================================================

install_node() {
    log_section "Instalando Node.js y npm"

    if command -v node >/dev/null 2>&1 && command -v npm >/dev/null 2>&1; then
        local current_major
        current_major="$(node -v | sed -E 's/^v([0-9]+).*/\1/')"
        if (( current_major >= 20 )); then
            log_info "Node.js $(node -v) y npm $(npm -v) ya están instalados."
            return 0
        fi
    fi

    # Instalar Node.js LTS vía NodeSource (más limpio para ejecución desatendida con sudo)
    log_info "Configurando repositorio NodeSource ${NODE_VERSION_MAJOR}.x..."
    if curl -fsSL "https://deb.nodesource.com/setup_${NODE_VERSION_MAJOR}.x" | bash -; then
        apt_install nodejs
    else
        log_warn "NodeSource falló; intentando instalar nodejs y npm desde repositorios de Ubuntu..."
        apt_install nodejs npm
    fi

    command -v node >/dev/null 2>&1 || die "No se pudo instalar Node.js."
    command -v npm >/dev/null 2>&1 || die "No se pudo instalar npm."

    log_ok "Node.js $(node -v) y npm $(npm -v) instalados."
}
