# MANUAL TÉCNICO: AUTOMATIZACIÓN DE DESPLIEGUE (CD)

Definición de Alcance y Arquitectura de Despliegue
Establezca los parámetros de configuración del manual operando bajo un entorno de Zero Trust (Confianza Cero) como estado inicial.

Ejecute la implementación observando las siguientes directrices estructurales:

*Protocolo de Acceso:* Opere bajo la premisa estricta de ausencia de credenciales. Descarte cualquier presunción sobre la existencia previa de llaves SSH configuradas o la asignación automática de permisos.

*Ubicación del Controlador:* Aloje el script de ejecución en el NODO BALANCEADOR (LB).

*Rol de Infraestructura:* Configure dicho nodo para operar como "Bastión de Despliegue", centralizando la orquestación y emisión de comandos hacia los nodos restantes de la arquitectura.

Proceda con la consulta del Manual Técnico de Implementación de Despliegue Automatizado (CD).

---

**Objetivo:** Desplegar cambios de código simultáneamente en Nodos Web, Worker y Realtime con un solo comando desde el Balanceador de Carga, minimizando el tiempo de inactividad y error humano.

**Alcance:**
*   **Origen:** Nodo Load Balancer (LB).
*   **Destinos:** Nodo Web (.64), Nodo Worker (.126), Nodo Realtime (.127).

---

## FASE 1: PRE-REQUISITOS DE CONECTIVIDAD (SSH)

Para que el script funcione sin pedirte contraseña 3 veces cada vez que lo ejecutas, debemos establecer una **Relación de Confianza** mediante llaves criptográficas.

**Realiza estos pasos ESTRICTAMENTE en el NODO BALANCEADOR (LB):**

### 1.1. Verificar Cliente SSH
Asegúrate de tener el cliente instalado (usualmente viene por defecto, pero verificamos).
```bash
sudo apt update && sudo apt install -y openssh-client sshpass
```
*(Instalamos `sshpass` por si necesitamos automatizar la primera copia de llaves, aunque usaremos el método estándar).*

### 1.2. Generar Llave Maestra de Despliegue
Crearemos una llave específica para el despliegue, sin contraseña (passphrase), para que el script sea autónomo.

```bash
# Ejecuta esto con tu usuario normal (NO como root, a menos que despliegues como root)
ssh-keygen -t ed25519 -C "deploy@framedev-cluster" -f ~/.ssh/id_ed25519_deploy -N ""
```

### 1.3. Propagar la Llave a los Nodos (Trust Handshake)
Ahora autorizaremos a esta llave entrar a los servidores de aplicación.
*Sustituye `usuario` por tu usuario real en los servidores (ej: `manuelaguado` o `ubuntu`).*

```bash
# Copiar llave al Nodo WEB
ssh-copy-id -i ~/.ssh/id_ed25519_deploy.pub usuario@192.168.1.64

# Copiar llave al Nodo WORKER
ssh-copy-id -i ~/.ssh/id_ed25519_deploy.pub usuario@192.168.1.126

# Copiar llave al Nodo REALTIME (Corrección IP aplicada)
ssh-copy-id -i ~/.ssh/id_ed25519_deploy.pub usuario@192.168.1.127
```
*(Te pedirá la contraseña de cada servidor una única vez).*

### 1.4. Validación de Conectividad
Prueba la conexión sin contraseña para asegurar que funciona:
```bash
ssh -i ~/.ssh/id_ed25519_deploy usuario@192.168.1.64 "echo 'Conexión Exitosa'"
```
*Si devuelve "Conexión Exitosa" sin pedir password, procedemos.*

### Gestión de Credenciales y Configuración Remota en Git

Incorpore el siguiente procedimiento a la documentación técnica para estandarizar el almacenamiento de credenciales en entornos de desarrollo y la corrección de configuraciones de origen remoto.

---

#### 1. Configuración de Almacenamiento de Credenciales (HTTPS)

Ejecute este procedimiento para habilitar la persistencia de usuario y contraseña en disco, eliminando la solicitud recurrente de autenticación en operaciones de Git.

1. **Activación del Asistente:**
Ingrese el siguiente comando para configurar el almacenamiento permanente:
```bash
git config --global credential.helper store

```


2. **Captura de Credenciales:**
Inicie una operación de lectura o escritura contra el repositorio para detonar la solicitud de autenticación:
```bash
git pull

```


*Nota: Ingrese el nombre de usuario y la contraseña (o Personal Access Token) cuando el sistema lo solicite. Esta acción guardará los datos automáticamente en el archivo local `.git-credentials`.*
3. **Validación Operativa:**
Ejecute nuevamente el comando `git pull`. Verifique que el sistema procesa la solicitud sin requerir intervención manual.

---

#### 2. Corrección y Reasignación de URL Remota

Utilice este procedimiento en caso de error en la definición del protocolo (ej. uso incorrecto de SSH en lugar de HTTPS) o para modificar el destino del repositorio.

1. **Diagnóstico de Configuración:**
Visualice la URL actual asignada al origen remoto:
```bash
git remote -v

```


*Salida esperada para SSH (Incorrecta para este caso): `git@github.com:usuario/repo.git*`
*Salida esperada para HTTPS (Correcta): `https://github.com/usuario/repo.git*`
2. **Rectificación de URL:**
Si la dirección es incorrecta, sobrescriba la configuración del origen (`origin`) con la URL adecuada utilizando el protocolo HTTPS:
```bash
git remote set-url origin https://github.com/usuario/nombre-del-repositorio.git

```


3. **Confirmación de Cambio:**
Valide la aplicación de la nueva dirección:
```bash
git remote -v

```


---

## FASE 2: CREACIÓN DEL SCRIPT MAESTRO (`deploy.sh`)

Este script no es un simple `git pull`. Es un orquestador que ejecuta comandos específicos según el rol del servidor.

**Ubicación:** `/home/usuario/scripts/deploy.sh` (En el LB).

### 2.1. Crear el archivo
```bash
mkdir -p ~/scripts
nano ~/scripts/deploy.sh
```

### 2.2. Código Fuente del Script
Copia y pega el siguiente código. He incluido lógica para detectar errores y reiniciar solo los servicios necesarios por nodo.

```bash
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

```

### 2.3. Asignar Permisos de Ejecución
```bash
chmod +x ~/scripts/deploy.sh
```

---

## ️ FASE 3: GESTIÓN DE PERMISOS SUDO (Sudoers)

El script intenta ejecutar comandos `sudo` (reiniciar php-fpm, supervisor) en los servidores remotos. Si tu usuario remoto pide contraseña para sudo, el script fallará.

**Acción Requerida:** Debes permitir que tu usuario reinicie **SOLO esos servicios** sin contraseña en los nodos de destino.

### 3.1. En Nodo WEB (.64)
Ejecuta: `sudo visudo -f /etc/sudoers.d/deployer`
Agrega:
```text
manuelaguado ALL=(ALL) NOPASSWD: /usr/sbin/service php8.4-fpm reload, /usr/bin/systemctl reload php8.4-fpm
```

### 3.2. En Nodo WORKER (.126)
Ejecuta: `sudo visudo -f /etc/sudoers.d/deployer`
Agrega:
```text
manuelaguado ALL=(ALL) NOPASSWD: /usr/bin/supervisorctl restart horizon, /bin/supervisorctl restart horizon
```

### 3.3. En Nodo REALTIME (.127)
Ejecuta: `sudo visudo -f /etc/sudoers.d/deployer`
Agrega:
```text
manuelaguado ALL=(ALL) NOPASSWD: /usr/bin/supervisorctl restart reverb, /bin/supervisorctl restart reverb
```

---



### 4.0 Implementación de Gestión Centralizada de Configuración

Ejecute la estrategia de configuración centralizada observando estrictamente los siguientes protocolos de seguridad y arquitectura:

*Advertencia de Seguridad Crítica:* Absténgase terminantemente de ejecutar la copia de plantillas predeterminadas (comando cp .env.example .env) en los servidores remotos. Dicha acción sobrescribe las configuraciones vigentes con valores nulos o direcciones locales (127.0.0.1), provocando la eliminación de credenciales de producción y la caída inmediata del servicio.

*Protocolo de Solución y Sincronización:* Implemente el mecanismo de "Archivo Maestro" para garantizar la integridad y replicación de las variables de entorno:

*Definición de la Fuente de Verdad:* Aloje un archivo de configuración maestro (.env.master) exclusivamente en el Balanceador de Carga, el cual opera como Nodo Bastión y centro de control.

*Mecanismo de Inyección:* Configure el script de automatización para distribuir (inyectar) dicho archivo desde el nodo central hacia la totalidad de los servidores destino.

*Garantía de Consistencia:* Asegure que cualquier modificación de credenciales realizada en el Balanceador se replique automáticamente en el clúster, eliminando la gestión manual individualizada.

Proceda con la actualización del sistema de despliegue siguiendo las instrucciones detalladas a continuación.

---

### 🛠️ PASO 1: Crear el Archivo Maestro de Configuración

En tu **Load Balancer**, crearemos el archivo que contiene la "Verdad Absoluta" de la configuración.

1.  Crea el archivo en tu carpeta de scripts:
    ```bash
    nano ~/scripts/.env.master
    ```

2.  **Pega ahí el contenido COMPLETO de tu archivo `.env` de producción.**
    (Asegúrate de que tenga las IPs correctas que ya validamos: Redis `.124`, Mongo `.120`, Reverb `.127`, etc).

3.  Guárdalo (Ctrl+O, Enter, Ctrl+X).

---


## FASE 5: EJECUCIÓN Y PRUEBA

Ahora, desde tu **Nodo Balanceador**, tienes el poder absoluto.

Para desplegar en toda tu infraestructura:

```bash
~/scripts/deploy.sh
```

**Resultado Esperado:**
1.  Verás logs de "Encargando nodo WEB...", "Encargando nodo WORKER..." en paralelo.
2.  Verás los `git pull` ocurriendo.
3.  Verás la confirmación de reinicio de servicios específicos.
4.  Mensaje final: `✨ DESPLIEGUE FINALIZADO EN TODOS LOS NODOS...`

¿Procedemos a configurar esto en el LB o tienes alguna duda sobre la gestión de llaves SSH?