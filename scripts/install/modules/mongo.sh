#!/usr/bin/env bash
# =============================================================================
# Mañutí - Módulo MongoDB Server + Database Tools
# =============================================================================

configure_mongo_repo() {
    local codename="$OS_CODENAME"
    local repo_version="7.0"
    local key_file="/usr/share/keyrings/mongodb-server-${repo_version}.gpg"
    local list_file="/etc/apt/sources.list.d/mongodb-org-${repo_version}.list"

    if [[ ! -f "$key_file" ]]; then
        log_info "Importando llave GPG de MongoDB ${repo_version}..."
        curl -fsSL "https://www.mongodb.org/static/pgp/server-${repo_version}.asc" \
            | gpg --yes -o "$key_file" --dearmor
    fi

    # MongoDB 7.0 publica oficialmente para jammy (22.04). Si estamos en Ubuntu >= 24.04
    # y el repo no tiene release para el codename actual, probamos noble (8.0) o jammy (7.0).
    local mongo_repo_codename="jammy"
    if [[ "$codename" == "noble" || "$codename" == "jammy" ]]; then
        mongo_repo_codename="$codename"
    fi

    if [[ "$codename" == "noble" || "$codename" == "resolute" ]]; then
        # Usar MongoDB 8.0 en Ubuntu 24.04+ si el índice responde, sino fallback a 7.0 jammy
        local url_check="https://repo.mongodb.org/apt/ubuntu/dists/noble/mongodb-org/8.0/Release"
        if curl -fsI "$url_check" >/dev/null 2>&1; then
            repo_version="8.0"
            mongo_repo_codename="noble"
            key_file="/usr/share/keyrings/mongodb-server-${repo_version}.gpg"
            list_file="/etc/apt/sources.list.d/mongodb-org-${repo_version}.list"
            rm -f /etc/apt/sources.list.d/mongodb-org-7.0.list
            curl -fsSL "https://www.mongodb.org/static/pgp/server-${repo_version}.asc" \
                | gpg --yes -o "$key_file" --dearmor
            log_info "Ubuntu ${OS_VERSION_ID} (${codename}) detectado: usando repositorio MongoDB ${repo_version} (${mongo_repo_codename})."
        else
            log_warn "Usando repositorio MongoDB ${repo_version} (${mongo_repo_codename}) como respaldo."
        fi
    fi

    echo "deb [ arch=amd64,arm64 signed-by=${key_file} ] https://repo.mongodb.org/apt/ubuntu ${mongo_repo_codename}/mongodb-org/${repo_version} multiverse" \
        > "$list_file"

    APT_UPDATED=false
    apt_update_once
}

install_mongo() {
    log_section "Instalando y configurando MongoDB"

    # MongoDB 7.0 y 8.0 en x86_64 requieren soporte de instrucciones AVX en el CPU.
    # En máquinas virtuales (Proxmox/KVM/QEMU) con CPU tipo "kvm64" o genérico,
    # mongod se cierra con signal=ILL (Illegal Instruction).
    if [[ "$SERVER_ARCH" == "amd64" ]] && ! grep -qm1 -E '\bavx\b' /proc/cpuinfo; then
        log_error "El CPU de este servidor NO reporta soporte para instrucciones AVX."
        log_error "MongoDB 7.0 y 8.0 requieren AVX en amd64; sin ello mongod falla con 'signal=ILL'."
        log_error "Solución en VM (Proxmox/KVM/QEMU): cambia el tipo de CPU a 'host' (o activa AVX) y reinicia la VM."
        log_error "Puedes verificarlo ejecutando: grep -m1 -E 'avx|flags' /proc/cpuinfo"
        die "Abortando instalación de MongoDB por falta de AVX en el CPU."
    fi

    configure_mongo_repo
    apt_install mongodb-org

    # Intentar instalar mongodb-database-tools (mongodump / mongorestore para Database Backup)
    if ! command -v mongodump >/dev/null 2>&1; then
        DEBIAN_FRONTEND=noninteractive apt-get install -y mongodb-database-tools \
            || log_warn "No se pudo instalar mongodb-database-tools desde apt (mongodump/mongorestore)."
    fi

    # Configurar bindIp y puerto
    local mongod_conf="/etc/mongod.conf"
    if [[ -f "$mongod_conf" ]]; then
        [[ -f "${mongod_conf}.bak" ]] || cp "$mongod_conf" "${mongod_conf}.bak"
        python3 - "$mongod_conf" "$MONGO_PORT" "$MONGO_BIND_ADDRESS" <<'PYEOF'
import sys, re

conf_path, port, bind_ip = sys.argv[1], sys.argv[2], sys.argv[3]
with open(conf_path, 'r', encoding='utf-8') as f:
    text = f.read()

text = re.sub(r'(^\s*port:\s*)\d+', rf'\g<1>{port}', text, flags=re.MULTILINE)
text = re.sub(r'(^\s*bindIp:\s*).*$', rf'\g<1>{bind_ip}', text, flags=re.MULTILINE)

with open(conf_path, 'w', encoding='utf-8') as f:
    f.write(text)
PYEOF
    fi

    systemctl daemon-reload
    systemctl enable mongod
    systemctl restart mongod

    # Esperar a que MongoDB esté disponible
    log_info "Esperando a que MongoDB responda en 127.0.0.1:${MONGO_PORT}..."
    local retries=20
    local ready=false
    while (( retries > 0 )); do
        if mongosh --quiet --port "$MONGO_PORT" --eval "db.runCommand({ ping: 1 }).ok" >/dev/null 2>&1; then
            ready=true
            break
        fi
        sleep 1
        ((retries--))
    done

    if [[ "$ready" != "true" ]]; then
        log_error "MongoDB no respondió tras iniciar. Estado:"
        systemctl status mongod --no-pager || true
        die "Falló el arranque de mongod."
    fi

    # Configurar usuario administrador si se solicitó autenticación
    if [[ "$MONGO_AUTH_ENABLED" == "true" && -n "$MONGO_USERNAME" && -n "$MONGO_PASSWORD" ]]; then
        log_info "Creando/verificando usuario administrador '${MONGO_USERNAME}' en MongoDB..."
        # Intentar crear solo si todavía no está activada la autenticación o no existe
        mongosh --quiet --port "$MONGO_PORT" admin <<JSEOF >/dev/null 2>&1 || true
const existing = db.getUser("${MONGO_USERNAME}");
if (!existing) {
  db.createUser({
    user: "${MONGO_USERNAME}",
    pwd: "${MONGO_PASSWORD}",
    roles: [
      { role: "userAdminAnyDatabase", db: "admin" },
      { role: "readWriteAnyDatabase", db: "admin" },
      { role: "dbAdminAnyDatabase", db: "admin" },
      { role: "backup", db: "admin" },
      { role: "restore", db: "admin" }
    ]
  });
} else {
  db.updateUser("${MONGO_USERNAME}", { pwd: "${MONGO_PASSWORD}" });
}
JSEOF

        # Habilitar authorization en /etc/mongod.conf si no está ya habilitado
        python3 - "$mongod_conf" <<'PYEOF'
import sys, re

conf_path = sys.argv[1]
with open(conf_path, 'r', encoding='utf-8') as f:
    text = f.read()

if re.search(r'^security:\s*$', text, flags=re.MULTILINE):
    if 'authorization:' not in text:
        text = re.sub(r'^security:\s*$', 'security:\n  authorization: enabled', text, flags=re.MULTILINE)
    else:
        text = re.sub(r'^\s*authorization:\s*.*$', '  authorization: enabled', text, flags=re.MULTILINE)
else:
    text += "\nsecurity:\n  authorization: enabled\n"

with open(conf_path, 'w', encoding='utf-8') as f:
    f.write(text)
PYEOF
        systemctl restart mongod
    fi

    log_ok "MongoDB instalado y activo en ${MONGO_BIND_ADDRESS}:${MONGO_PORT}."
}
