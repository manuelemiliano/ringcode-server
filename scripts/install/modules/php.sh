#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo PHP 8.5 (CLI + FPM + extensiones + límites de carga)
# =============================================================================

configure_php_repo() {
    log_info "Configurando repositorio oficial de PHP (https://packages.sury.org/php/) para '${OS_CODENAME}'..."

    # Si el servidor tenía agregado el antiguo ppa:ondrej/php (congelado), lo retiramos para evitar advertencias.
    if grep -rqs "ppa.launchpadcontent.net/ondrej/php" /etc/apt/sources.list /etc/apt/sources.list.d/ 2>/dev/null; then
        if command -v add-apt-repository >/dev/null 2>&1; then
            log_info "Removiendo antiguo ppa:ondrej/php congelado..."
            add-apt-repository -y --remove ppa:ondrej/php >/dev/null 2>&1 || true
        fi
    fi

    apt_install ca-certificates curl

    local keyring_deb
    keyring_deb="$(mktemp /tmp/debsuryorg-archive-keyring.XXXXXX.deb)"

    if ! curl -fsSLo "$keyring_deb" "https://packages.sury.org/debsuryorg-archive-keyring.deb"; then
        rm -f "$keyring_deb"
        log_warn "No se pudo descargar debsuryorg-archive-keyring.deb desde packages.sury.org."
        return 1
    fi

    if ! dpkg -i "$keyring_deb"; then
        rm -f "$keyring_deb"
        log_warn "No se pudo instalar debsuryorg-archive-keyring.deb."
        return 1
    fi
    rm -f "$keyring_deb"

    rm -f /etc/apt/sources.list.d/php.list
    cat > /etc/apt/sources.list.d/php.sources <<EOF
Types: deb
URIs: https://packages.sury.org/php/
Suites: ${OS_CODENAME}
Components: main
Signed-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg
EOF

    APT_UPDATED=false
    apt_update_once
}

install_php() {
    log_section "Instalando y configurando PHP ${PHP_VERSION}"

    # Verificar si php8.5 ya existe en los repositorios nativos o si usamos packages.sury.org/php
    if ! apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then
        log_info "php${PHP_VERSION}-fpm no está en repositorios nativos; agregando repositorio packages.sury.org/php..."
        if ! configure_php_repo; then
            log_warn "No se pudo agregar packages.sury.org/php (puede no tener soporte aún para '${OS_CODENAME}')."
        fi
    fi

    if ! apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then
        die "El paquete php${PHP_VERSION}-fpm no está disponible en apt para ${OS_PRETTY} (${OS_CODENAME})."
    fi

    apt_install \
        "php${PHP_VERSION}-cli" \
        "php${PHP_VERSION}-fpm" \
        "php${PHP_VERSION}-mysql" \
        "php${PHP_VERSION}-redis" \
        "php${PHP_VERSION}-mongodb" \
        "php${PHP_VERSION}-sqlite3" \
        "php${PHP_VERSION}-soap" \
        "php${PHP_VERSION}-mbstring" \
        "php${PHP_VERSION}-xml" \
        "php${PHP_VERSION}-curl" \
        "php${PHP_VERSION}-zip" \
        "php${PHP_VERSION}-bcmath" \
        "php${PHP_VERSION}-intl" \
        "php${PHP_VERSION}-gd"

    phpenmod -v "$PHP_VERSION" mongodb >/dev/null 2>&1 || true

    # Asegurar que CLI por defecto apunte a PHP_VERSION
    if [[ -x "/usr/bin/php${PHP_VERSION}" ]]; then
        update-alternatives --set php "/usr/bin/php${PHP_VERSION}" >/dev/null 2>&1 || true
    fi

    # Configurar límites de carga en PHP-FPM según perfil (README.md)
    local fpm_ini="/etc/php/${PHP_VERSION}/fpm/php.ini"
    if [[ -f "$fpm_ini" ]]; then
        log_info "Ajustando upload_max_filesize=${UPLOAD_MAX_FILESIZE} y post_max_size=${POST_MAX_SIZE} en ${fpm_ini}..."
        python3 - "$fpm_ini" "$UPLOAD_MAX_FILESIZE" "$POST_MAX_SIZE" <<'PYEOF'
import sys, re

path, upload_max, post_max = sys.argv[1], sys.argv[2], sys.argv[3]
with open(path, 'r', encoding='utf-8') as f:
    text = f.read()

text = re.sub(r'^;?\s*upload_max_filesize\s*=.*$', f'upload_max_filesize = {upload_max}', text, flags=re.MULTILINE)
text = re.sub(r'^;?\s*post_max_size\s*=.*$', f'post_max_size = {post_max}', text, flags=re.MULTILINE)

with open(path, 'w', encoding='utf-8') as f:
    f.write(text)
PYEOF
    fi

    systemctl enable "php${PHP_VERSION}-fpm"
    systemctl restart "php${PHP_VERSION}-fpm"

    log_ok "PHP $(php -r 'echo PHP_VERSION;') y php${PHP_VERSION}-fpm activos."
}
