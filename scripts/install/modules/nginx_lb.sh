#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Nginx Load Balancer (Arquitectura Distribuida)
# =============================================================================

install_nginx_lb() {
    log_section "Instalando y configurando Nginx Load Balancer"

    apt_install nginx

    local site_name="manuti-lb"
    local site_avail="/etc/nginx/sites-available/${site_name}"
    local site_enabled="/etc/nginx/sites-enabled/${site_name}"

    local nodes_upstream=""
    local node_list="${LB_NODES//,/ }"
    local n
    for n in $node_list; do
        n="${n// /}"
        [[ -n "$n" ]] && nodes_upstream="${nodes_upstream}    server ${n} max_fails=3 fail_timeout=10s;\n"
    done

    if [[ -z "$nodes_upstream" ]]; then
        die "Debe especificar al menos un nodo Mañutí en LB_NODES."
    fi

    local algo_directive=""
    case "$LB_STICKY_METHOD" in
        least_conn) algo_directive="    least_conn;\n" ;;
        ip_hash)    algo_directive="    ip_hash;\n" ;;
        *)          algo_directive="" ;;
    esac

    local reverb_upstream_block=""
    local reverb_location_block=""
    if [[ -n "${LB_REVERB_NODES// /}" ]]; then
        local reverb_servers=""
        local rn
        for rn in ${LB_REVERB_NODES//,/ }; do
            rn="${rn// /}"
            [[ -n "$rn" ]] && reverb_servers="${reverb_servers}    server ${rn};\n"
        done

        reverb_upstream_block="$(printf 'upstream manuti_reverb {\n%b}\n\n' "$reverb_servers")"
        reverb_location_block="$(cat <<'REVEOF'
    location /app {
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header Scheme $scheme;
        proxy_set_header SERVER_PORT $server_port;
        proxy_set_header REMOTE_ADDR $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_read_timeout 60s;
        proxy_pass http://manuti_reverb;
    }

    location /apps {
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_pass http://manuti_reverb;
    }
REVEOF
)"
    fi

    {
        printf 'upstream manuti_nodes {\n'
        printf '%b' "$algo_directive"
        printf '%b' "$nodes_upstream"
        printf '}\n\n'
        printf '%s' "$reverb_upstream_block"
        cat <<EOF
server {
    listen ${LB_PORT};
    server_name ${LB_DOMAIN};

    client_max_body_size ${CLIENT_MAX_BODY_SIZE};

${reverb_location_block}

    location / {
        proxy_pass http://manuti_nodes;
        proxy_http_version 1.1;
        proxy_set_header Host \$http_host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Host \$host;
        proxy_set_header X-Forwarded-Port \$server_port;
        proxy_read_timeout 120s;
        proxy_connect_timeout 10s;
    }
}
EOF
    } > "$site_avail"

    ln -sf "$site_avail" "$site_enabled"
    rm -f /etc/nginx/sites-enabled/default

    nginx -t || die "Error en la sintaxis de configuración del Balanceador Nginx."
    systemctl enable nginx
    systemctl restart nginx

    log_ok "Balanceador Nginx activo en ${LB_DOMAIN}:${LB_PORT} (método: ${LB_STICKY_METHOD})."
}
