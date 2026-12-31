#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo Redis Server
# =============================================================================

install_redis() {
    log_section "Instalando y configurando Redis"

    apt_install redis-server

    local redis_conf="/etc/redis/redis.conf"
    if [[ -f "$redis_conf" ]]; then
        [[ -f "${redis_conf}.bak" ]] || cp "$redis_conf" "${redis_conf}.bak"

        python3 - "$redis_conf" "$REDIS_BIND_ADDRESS" "$REDIS_PORT" "$REDIS_PASSWORD" <<'PYEOF'
import sys, re

conf_path, bind_addr, port, password = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4]
with open(conf_path, 'r', encoding='utf-8') as f:
    text = f.read()

# bind
if re.search(r'^bind\s+', text, flags=re.MULTILINE):
    text = re.sub(r'^bind\s+.*$', f'bind {bind_addr}', text, count=1, flags=re.MULTILINE)
else:
    text += f'\nbind {bind_addr}\n'

# port
if re.search(r'^port\s+\d+', text, flags=re.MULTILINE):
    text = re.sub(r'^port\s+\d+', f'port {port}', text, count=1, flags=re.MULTILINE)
else:
    text += f'\nport {port}\n'

# supervised systemd
if re.search(r'^supervised\s+', text, flags=re.MULTILINE):
    text = re.sub(r'^supervised\s+.*$', 'supervised systemd', text, count=1, flags=re.MULTILINE)
else:
    text += '\nsupervised systemd\n'

# protected-mode y requirepass
if password:
    if re.search(r'^#?\s*requirepass\s+', text, flags=re.MULTILINE):
        text = re.sub(r'^#?\s*requirepass\s+.*$', f'requirepass {password}', text, count=1, flags=re.MULTILINE)
    else:
        text += f'\nrequirepass {password}\n'
    text = re.sub(r'^protected-mode\s+.*$', 'protected-mode yes', text, count=1, flags=re.MULTILINE)
else:
    if bind_addr.startswith('0.0.0.0'):
        text = re.sub(r'^protected-mode\s+.*$', 'protected-mode no', text, count=1, flags=re.MULTILINE)

with open(conf_path, 'w', encoding='utf-8') as f:
    f.write(text)
PYEOF
    fi

    systemctl enable redis-server
    systemctl restart redis-server

    if [[ -n "$REDIS_PASSWORD" ]]; then
        redis-cli -p "$REDIS_PORT" -a "$REDIS_PASSWORD" --no-auth-warning ping | grep -q PONG \
            || die "Redis no respondió PONG con autenticación."
    else
        redis-cli -p "$REDIS_PORT" ping | grep -q PONG \
            || die "Redis no respondió PONG."
    fi

    log_ok "Redis activo en ${REDIS_BIND_ADDRESS}:${REDIS_PORT}."
}
