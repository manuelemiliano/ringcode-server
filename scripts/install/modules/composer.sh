#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Composer + dependencias de sistema para Python (composer.json)
# =============================================================================

install_composer() {
    log_section "Instalando Composer y dependencias auxiliares (Python/Graphviz)"

    # Dependencias referenciadas por composer.json -> post-install-cmd: python/install_dependencies.sh
    apt_install python3 python3-pip graphviz python3-pathspec python3-graphviz python3-pyparsing \
        || log_warn "Alguna dependencia opcional de Python/Graphviz no se pudo instalar desde apt."

    if command -v composer >/dev/null 2>&1; then
        log_info "Composer ya está instalado: $(COMPOSER_ALLOW_SUPERUSER=1 composer --version --no-ansi --no-interaction </dev/null 2>/dev/null | head -n1)"
        return 0
    fi

    local tmp_installer
    tmp_installer="$(mktemp)"
    curl -fsSL https://getcomposer.org/installer -o "$tmp_installer" \
        || die "No se pudo descargar el instalador de Composer."

    php "$tmp_installer" --install-dir=/usr/local/bin --filename=composer \
        || die "Falló la instalación de Composer."
    rm -f "$tmp_installer"

    log_ok "Composer instalado: $(COMPOSER_ALLOW_SUPERUSER=1 composer --version --no-ansi --no-interaction </dev/null 2>/dev/null | head -n1)"
}
