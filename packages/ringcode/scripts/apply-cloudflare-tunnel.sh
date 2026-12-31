#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Configura Nginx + MinIO + PHP-FPM + Supervisor para RingCode detrás de
# Cloudflare Tunnel (https://ringcode.ulew.mx -> :80) y acceso LAN directo.
#
# Uso:
#   sudo bash packages/ringcode/scripts/apply-cloudflare-tunnel.sh
# ==============================================================================

if [[ "${EUID}" -ne 0 ]]; then
    echo "Ejecuta este script con sudo: sudo bash $0" >&2
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../../.." && pwd)"
APP_DIR="${APP_DIR:-${ROOT_DIR}}"
TIMESTAMP="$(date +%Y%m%d%H%M%S)"

echo "==> 1/4 Respaldando y actualizando Nginx (/etc/nginx/sites-available/manuti)..."
if [[ -f /etc/nginx/sites-available/manuti ]]; then
    cp /etc/nginx/sites-available/manuti "/etc/nginx/sites-available/manuti.bak.${TIMESTAMP}"
fi

cat > /etc/nginx/sites-available/manuti <<'NGINX'
map $http_x_forwarded_proto $ringcode_forwarded_proto {
    default $http_x_forwarded_proto;
    ""      $scheme;
}

map $http_x_forwarded_proto $ringcode_fastcgi_https {
    https   on;
    default $https;
}

# =============================================================================
# Sitio público detrás de Cloudflare Tunnel (https://ringcode.ulew.mx -> :80)
# NO redirigir :80 -> :443 aquí para evitar ERR_TOO_MANY_REDIRECTS.
# =============================================================================
server {
    listen 80;
    server_name ringcode.ulew.mx;
    root __APP_DIR__/public;

    index index.php index.html;

    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # Assets estáticos
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    # Reverb / WebSockets (wss://ringcode.ulew.mx/app/... -> 127.0.0.1:8080)
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $http_cf_connecting_ip;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $ringcode_forwarded_proto;
        proxy_buffering off;
        proxy_read_timeout 3600s;
        proxy_send_timeout 3600s;
        proxy_connect_timeout 60s;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTPS $ringcode_fastcgi_https;
    }

    location ~ /\.ht {
        deny all;
    }
}

# =============================================================================
# Acceso LAN directo (192.168.16.197 :80 y :443)
# =============================================================================
server {
    listen 80;
    server_name 192.168.16.197;
    root __APP_DIR__/public;

    index index.php index.html;
    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location ^~ /q/ {
        return 301 https://$host$request_uri;
    }

    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_buffering off;
        proxy_read_timeout 3600s;
        proxy_connect_timeout 60s;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}

server {
    listen 443 ssl;
    http2 on;
    server_name 192.168.16.197;
    root __APP_DIR__/public;

    ssl_certificate /etc/nginx/ssl/ringcode-fullchain.crt;
    ssl_certificate_key /etc/nginx/ssl/ringcode.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    index index.php index.html;
    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_buffering off;
        proxy_read_timeout 3600s;
        proxy_connect_timeout 60s;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
NGINX

sed -i "s|__APP_DIR__|${APP_DIR}|g" /etc/nginx/sites-available/manuti

nginx -t
systemctl reload nginx

echo "==> 2/4 Respaldando y actualizando MinIO (/etc/default/minio)..."
if [[ -f /etc/default/minio ]]; then
    cp /etc/default/minio "/etc/default/minio.bak.${TIMESTAMP}"
    sed -i '/^MINIO_SERVER_URL=/d; /^MINIO_API_CORS_ALLOW_ORIGIN=/d' /etc/default/minio
    cat >> /etc/default/minio <<'EOF'
MINIO_SERVER_URL="https://s3-ringcode.ulew.mx"
MINIO_API_CORS_ALLOW_ORIGIN="https://ringcode.ulew.mx"
EOF
    chmod 640 /etc/default/minio
    chown root:minio-user /etc/default/minio
fi

echo "==> 3/4 Reiniciando MinIO, PHP-FPM y Supervisor..."
systemctl restart minio php8.5-fpm
supervisorctl reread
supervisorctl update
supervisorctl restart all
supervisorctl status

echo "==> 4/4 Verificando respuesta local en :80 para ringcode.ulew.mx/q/..."
curl -sSI --max-time 5 -H "Host: ringcode.ulew.mx" -H "X-Forwarded-Proto: https" \
    http://127.0.0.1/q/965367548b3b08977368aa8ccf9f4a10 | head -n 8
