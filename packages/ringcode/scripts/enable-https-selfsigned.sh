#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Habilita HTTPS con certificado autofirmado (CA local + SAN X.509 v3) para
# RingCode en Nginx, actualiza .env y recompila los assets de Vite.
#
# Modos:
#   --strict (por defecto): Redirige TODO el puerto 80 a HTTPS (443).
#   --hybrid:               Mantiene API móvil (/api/*, /broadcasting/*, ws://)
#                           en HTTP (80) y redirige solo /q/* (visitante Chrome)
#                           a HTTPS (443). Ideal mientras la app Android usa HTTP.
#
# Uso:
#   sudo bash packages/ringcode/scripts/enable-https-selfsigned.sh [IP_O_DOMINIO] [--hybrid|--strict] [--regen-cert]
#
# Ejemplos:
#   sudo bash packages/ringcode/scripts/enable-https-selfsigned.sh 192.168.16.197 --hybrid
#   sudo bash packages/ringcode/scripts/enable-https-selfsigned.sh 192.168.16.197 --strict
# ==============================================================================

if [[ "${EUID}" -ne 0 ]]; then
    echo "ERROR: Ejecuta este script con sudo:" >&2
    echo "  sudo bash $0 $*" >&2
    exit 1
fi

TARGET_HOST="192.168.16.197"
MODE="strict"
REGEN_CERT="false"

for arg in "$@"; do
    case "${arg}" in
        --hybrid)
            MODE="hybrid"
            ;;
        --strict)
            MODE="strict"
            ;;
        --regen-cert)
            REGEN_CERT="true"
            ;;
        -*)
            echo "ERROR: Opción desconocida '${arg}'. Usa --hybrid, --strict o --regen-cert." >&2
            exit 1
            ;;
        *)
            TARGET_HOST="${arg}"
            ;;
    esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../../.." && pwd)"
APP_DIR="${APP_DIR:-${ROOT_DIR}}"
APP_USER="${APP_USER:-manuelaguado}"
APP_GROUP="www-data"
NGINX_SITE="/etc/nginx/sites-available/manuti"
SSL_DIR="/etc/nginx/ssl"
TIMESTAMP="$(date +%Y%m%d%H%M%S)"

CA_KEY="${SSL_DIR}/ringcode-root-ca.key"
CA_CERT="${SSL_DIR}/ringcode-root-ca.crt"
SERVER_KEY="${SSL_DIR}/ringcode.key"
SERVER_CSR="${SSL_DIR}/ringcode.csr"
SERVER_CERT="${SSL_DIR}/ringcode.crt"
FULLCHAIN_CERT="${SSL_DIR}/ringcode-fullchain.crt"

if [[ "${TARGET_HOST}" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
    SAN_ENTRY="IP:${TARGET_HOST}"
else
    SAN_ENTRY="DNS:${TARGET_HOST}"
fi

echo "==> [1/6] Verificando certificado autofirmado X.509 v3 para '${TARGET_HOST}' (modo: ${MODE})..."
mkdir -p "${SSL_DIR}"
chmod 755 "${SSL_DIR}"

if [[ ! -f "${CA_KEY}" || ! -f "${CA_CERT}" ]]; then
    openssl genrsa -out "${CA_KEY}" 2048
    openssl req -x509 -new -nodes \
        -key "${CA_KEY}" \
        -sha256 -days 3650 \
        -subj "/C=MX/ST=CDMX/O=RingCode Local/CN=RingCode Local Root CA" \
        -addext "basicConstraints=critical,CA:TRUE" \
        -addext "keyUsage=critical,keyCertSign,cRLSign" \
        -out "${CA_CERT}"
    chmod 600 "${CA_KEY}"
    chmod 644 "${CA_CERT}"
    echo "    CA raíz local creada: ${CA_CERT}"
else
    echo "    Reutilizando CA raíz local existente: ${CA_CERT}"
fi

if [[ "${REGEN_CERT}" == "true" || ! -f "${SERVER_KEY}" || ! -f "${FULLCHAIN_CERT}" ]]; then
    TMP_EXT="$(mktemp)"
    trap 'rm -f "${TMP_EXT}" "${SERVER_CSR}" "${SSL_DIR}/ringcode-root-ca.srl"' EXIT

    cat > "${TMP_EXT}" <<EOF
authorityKeyIdentifier=keyid,issuer
basicConstraints=CA:FALSE
keyUsage = digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = ${SAN_ENTRY},IP:127.0.0.1,DNS:localhost
EOF

    openssl genrsa -out "${SERVER_KEY}" 2048
    openssl req -new \
        -key "${SERVER_KEY}" \
        -subj "/C=MX/ST=CDMX/O=RingCode Local/CN=${TARGET_HOST}" \
        -out "${SERVER_CSR}"

    openssl x509 -req \
        -in "${SERVER_CSR}" \
        -CA "${CA_CERT}" \
        -CAkey "${CA_KEY}" \
        -CAcreateserial \
        -out "${SERVER_CERT}" \
        -days 365 \
        -sha256 \
        -extfile "${TMP_EXT}"

    cat "${SERVER_CERT}" "${CA_CERT}" > "${FULLCHAIN_CERT}"
    chmod 600 "${SERVER_KEY}"
    chmod 644 "${SERVER_CERT}" "${FULLCHAIN_CERT}"
    echo "    Certificado del servidor creado: ${FULLCHAIN_CERT}"
else
    echo "    Reutilizando certificado del servidor existente: ${FULLCHAIN_CERT}"
fi

echo "==> [2/6] Configurando Nginx (${NGINX_SITE}) en modo '${MODE}'..."
BACKUP_NGINX="${NGINX_SITE}.bak.${TIMESTAMP}"
if [[ -f "${NGINX_SITE}" ]]; then
    cp -a "${NGINX_SITE}" "${BACKUP_NGINX}"
    echo "    Respaldo guardado en: ${BACKUP_NGINX}"
fi

if [[ "${MODE}" == "hybrid" ]]; then
    cat > "${NGINX_SITE}" <<EOF
server {
    listen 80;
    server_name ${TARGET_HOST};
    root ${APP_DIR}/public;

    index index.php index.html;

    # Límite acorde a las reglas de negocio (mantener >= post_max_size de PHP)
    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # Solo el módulo web público de visitantes (/q/*) redirige a HTTPS
    # para habilitar cámara, micrófono y GPS en Google Chrome.
    location ^~ /q/ {
        return 301 https://\$host\$request_uri;
    }

    # Assets estáticos
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    # Reverb / WebSockets proxy en HTTP (ws:// para la app Android en pruebas)
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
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

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}

server {
    listen 443 ssl;
    http2 on;
    server_name ${TARGET_HOST};
    root ${APP_DIR}/public;

    ssl_certificate ${FULLCHAIN_CERT};
    ssl_certificate_key ${SERVER_KEY};
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    index index.php index.html;

    # Límite acorde a las reglas de negocio (mantener >= post_max_size de PHP)
    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # Assets estáticos
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    # Reverb / WebSockets proxy en HTTPS (wss:// para Chrome en /q/*)
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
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

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
EOF
else
    cat > "${NGINX_SITE}" <<EOF
server {
    listen 80;
    server_name ${TARGET_HOST};

    # Redirigir todo el tráfico HTTP a HTTPS para contexto seguro (Chrome cámara/mic/GPS)
    return 301 https://\$host\$request_uri;
}

server {
    listen 443 ssl;
    http2 on;
    server_name ${TARGET_HOST};
    root ${APP_DIR}/public;

    ssl_certificate ${FULLCHAIN_CERT};
    ssl_certificate_key ${SERVER_KEY};
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    index index.php index.html;

    # Límite acorde a las reglas de negocio (mantener >= post_max_size de PHP)
    client_max_body_size 64M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # Assets estáticos — servir directo con caché (amigable con Cloudflare)
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot|map)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
        try_files \$uri =404;
    }

    # Reverb / WebSockets proxy (mismo origen en 443/WSS, compatible con Cloudflare)
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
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

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
EOF
fi

if ! nginx -t; then
    echo "ERROR: nginx -t falló. Restaurando respaldo..." >&2
    if [[ -f "${BACKUP_NGINX}" ]]; then
        cp -a "${BACKUP_NGINX}" "${NGINX_SITE}"
    fi
    exit 1
fi

systemctl reload nginx
echo "    Nginx recargado correctamente."

echo "==> [3/6] Verificando firewall (UFW)..."
if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
    ufw allow 80/tcp >/dev/null
    ufw allow 443/tcp >/dev/null
    echo "    Puertos 80/tcp y 443/tcp permitidos en UFW."
else
    echo "    UFW no está activo (sin cambios necesarios)."
fi

echo "==> [4/6] Actualizando ${APP_DIR}/.env..."
ENV_FILE="${APP_DIR}/.env"
if [[ -f "${ENV_FILE}" ]]; then
    cp -a "${ENV_FILE}" "${ENV_FILE}.bak.${TIMESTAMP}"

    upsert_env() {
        local key="$1"
        local val="$2"
        if grep -qE "^${key}=" "${ENV_FILE}"; then
            sed -i "s|^${key}=.*|${key}=${val}|" "${ENV_FILE}"
        else
            printf '\n%s=%s\n' "${key}" "${val}" >> "${ENV_FILE}"
        fi
    }

    if [[ "${MODE}" == "hybrid" ]]; then
        upsert_env "APP_URL" "http://${TARGET_HOST}"
        upsert_env "VITE_REVERB_HOST" "${TARGET_HOST}"
        upsert_env "VITE_REVERB_PORT" "80"
        upsert_env "VITE_REVERB_SCHEME" "http"
    else
        upsert_env "APP_URL" "https://${TARGET_HOST}"
        upsert_env "VITE_REVERB_HOST" "${TARGET_HOST}"
        upsert_env "VITE_REVERB_PORT" "443"
        upsert_env "VITE_REVERB_SCHEME" "https"
    fi
    upsert_env "SECURITY_HSTS_ENABLED" "false"

    chown "${APP_USER}:${APP_GROUP}" "${ENV_FILE}"
    chmod 640 "${ENV_FILE}"
    echo "    .env actualizado para modo '${MODE}' (respaldo en ${ENV_FILE}.bak.${TIMESTAMP})."
else
    echo "ADVERTENCIA: No se encontró ${ENV_FILE}." >&2
fi

echo "==> [5/6] Recompilando assets de Vite y limpiando caché de Laravel..."
su - "${APP_USER}" -s /bin/bash -c "cd '${APP_DIR}' && npm run build && php artisan optimize:clear"

echo "==> [6/6] Verificando respuestas HTTP y HTTPS locales..."
HTTP_API_CODE="$(curl -s -o /dev/null -w '%{http_code}' "http://${TARGET_HOST}/api/v1/health" || true)"
HTTPS_CODE="$(curl -sk -o /dev/null -w '%{http_code}' "https://${TARGET_HOST}/up" || true)"
QR_REDIRECT="$(curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}' "http://${TARGET_HOST}/q/test" || true)"

echo "    HTTP  /api/v1/health -> ${HTTP_API_CODE}"
echo "    HTTPS /up            -> ${HTTPS_CODE}"
echo "    HTTP  /q/test        -> ${QR_REDIRECT}"

if [[ "${MODE}" == "hybrid" ]]; then
    cat <<EOF

================================================================================
 MODO HÍBRIDO ACTIVO EN ${TARGET_HOST}
================================================================================
 - App Android (API + Snapshots + WS):
     http://${TARGET_HOST}/api/v1/...
     ws://${TARGET_HOST}:80/app/...
   (Sin errores de certificado autofirmado)

 - Visitante en Google Chrome (/q/*):
     http://${TARGET_HOST}/q/<qr_hash>  --> redirige automáticamente a:
     https://${TARGET_HOST}/q/<qr_hash> (con cámara, micrófono, GPS y wss://)
================================================================================
EOF
else
    cat <<EOF

================================================================================
 HTTPS ESTRICTO ACTIVO EN https://${TARGET_HOST}
================================================================================
 - Todo el tráfico redirige a https://${TARGET_HOST} (puerto 443)
 - CA raíz local: ${CA_CERT}
================================================================================
EOF
fi
