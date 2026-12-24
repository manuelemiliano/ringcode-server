#!/bin/bash

# ==========================================
#  FRAMEDEV V12 - DISTRIBUTED DEPLOY v2.0
# ==========================================

# --- CONFIGURACIÓN ---
REMOTE_USER="manuelaguado"
SSH_KEY="~/.ssh/id_ed25519_deploy"
PROJECT_PATH="/var/www/framedev12"
LOCAL_ENV_PATH="/home/manuelaguado/scripts/.env.master"
TARGET_BRANCH="architecture/dist-v1"

# --- INVENTARIO DE NODOS ---
WEB_NODES=("192.168.1.64" "192.168.1.130")
WORKER_NODES=("192.168.1.126")
REALTIME_NODES=("192.168.1.127")

# Colores
GREEN='\033[0;32m'
CYAN='\033[0;36m'
RED='\033[0;31m'
NC='\033[0m'

echo -e "${CYAN}🚀 INICIANDO DESPLIEGUE DISTRIBUIDO + SINCRONIZACIÓN ENV...${NC}"
START_TIME=$(date +%s)

# Verificación de Seguridad
if [ ! -f "$LOCAL_ENV_PATH" ]; then
    echo -e "${RED}❌ ERROR CRÍTICO: No se encuentra el archivo maestro .env en $LOCAL_ENV_PATH${NC}"
    exit 1
fi

deploy_code() {
    local IP=$1
    local ROLE=$2
    echo -e "  Encargando nodo ${CYAN}$ROLE ($IP)${NC}..."
    
    # 1. INYECCIÓN DE .ENV (Sobrescribir el remoto con el maestro local)
    # Usamos scp para copiar el archivo de forma segura
    scp -i $SSH_KEY -o LogLevel=QUIET $LOCAL_ENV_PATH $REMOTE_USER@$IP:$PROJECT_PATH/.env
    
    # 2. COMANDOS REMOTOS
    ssh -i $SSH_KEY $REMOTE_USER@$IP <<EOF
        set -e
        cd $PROJECT_PATH
        
        # Ajustar permisos del .env recién copiado (Seguridad)
        #sudo chown www-data:www-data .env
        chmod 644 .env
        
        # Actualización de Código (Force Reset)
        git fetch origin $TARGET_BRANCH
        git reset --hard origin/$TARGET_BRANCH
        
        # Limpieza de Caché (CRUCIAL: Para que lea el nuevo .env)
        php artisan optimize:clear
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
EOF
}

restart_web() {
    ssh -i $SSH_KEY $REMOTE_USER@$1 "sudo systemctl reload php8.4-fpm"
}

restart_worker() {
    ssh -i $SSH_KEY $REMOTE_USER@$1 "sudo supervisorctl restart horizon"
}

restart_realtime() {
    ssh -i $SSH_KEY $REMOTE_USER@$1 "sudo supervisorctl restart reverb"
}

# --- EJECUCIÓN PARALELA ---

# NODOS WEB
for IP in "${WEB_NODES[@]}"; do
    (
        deploy_code $IP "WEB"
        restart_web $IP
        echo -e "${GREEN}  ✅ NODO WEB $IP ACTUALIZADO.${NC}"
    ) &
done

# NODOS WORKER
for IP in "${WORKER_NODES[@]}"; do
    (
        deploy_code $IP "WORKER"
        restart_worker $IP
        echo -e "${GREEN}  ✅ NODO WORKER $IP ACTUALIZADO.${NC}"
    ) &
done

# NODOS REALTIME
for IP in "${REALTIME_NODES[@]}"; do
    (
        deploy_code $IP "REALTIME"
        restart_realtime $IP
        echo -e "${GREEN}  ✅ NODO REALTIME $IP ACTUALIZADO.${NC}"
    ) &
done

wait
END_TIME=$(date +%s)
DURATION=$((END_TIME - START_TIME))
echo -e "${GREEN}✨ SISTEMA SINCRONIZADO EN ${DURATION} SEGUNDOS.${NC}"
