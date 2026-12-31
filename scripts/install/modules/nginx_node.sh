#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Nginx para Monolito o Nodo Mañutí
# =============================================================================

install_nginx_node() {
    log_section "Instalando y configurando Nginx (Nodo Mañutí)"

    apt_install nginx

    local site_name="manuti"
    local site_avail="/etc/nginx/sites-available/${site_name}"
    local site_enabled="/etc/nginx/sites-enabled/${site_name}"
    local fpm_sock="/run/php/php${PHP_VERSION}-fpm.sock"
    local reverb_proxy_block=""

    if has_component "reverb"; then
        reverb_proxy_block="$(cat <<REVEOF

    # Reverb / WebSockets proxy (mismo origen en 80/443, compatible con Cloudflare)
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:${REVERB_PORT};
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 60s;
        proxy_connect_timeout 60s;
    }
REVEOF
)"
    fi

    cat > "$site_avail" <<EOF
server {
    listen 80;
    server_name ${APP_DOMAIN};
    root ${APP_DIR}/public;

    index index.php index.html;

    # Límite acorde a las reglas de negocio (mantener >= post_max_size de PHP)
    client_max_body_size ${CLIENT_MAX_BODY_SIZE};

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # Assets estáticos — servir directo con caché (amigable con Cloudflare)
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)\$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }
${reverb_proxy_block}
    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${fpm_sock};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
EOF

    ln -sf "$site_avail" "$site_enabled"
    rm -f /etc/nginx/sites-enabled/default

    nginx -t || die "Error en la sintaxis de configuración de Nginx."
    systemctl enable nginx
    systemctl restart "php${PHP_VERSION}-fpm"
    systemctl restart nginx

    log_ok "Nginx configurado para ${APP_DOMAIN} -> ${APP_DIR}/public (client_max_body_size ${CLIENT_MAX_BODY_SIZE})."
}
