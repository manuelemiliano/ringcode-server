# Orquestador Distribuido de Mañutí

Despliega un clúster completo de Mañutí en servidores **Ubuntu recién instalados** desde un solo equipo controlador, **sin modificar** ningún archivo dentro de `scripts/install/`.

## Topología soportada

- **Nodos Web (`nodo-1..N`, 3 por defecto):** Nginx + PHP-FPM + Node + Laravel.
- **Balanceador (`balanceador`):** Nginx Load Balancer (`upstream` de nodos web y proxy WebSocket `/app`, `/apps` hacia Reverb).
- **MariaDB (`maria`):** Base de datos SQL principal.
- **Redis (`redis`):** Sesiones, caché, colas Horizon y escalamiento Reverb.
- **MinIO (`minio`):** Almacenamiento S3 (bucket privado con lectura pública solo en `avatars/`, `branding/` y `architecture/`).
- **MongoDB (`mongo`, opcional):** Servidor dedicado para logs/auditoría (o conexión a uno existente con `MONGO_MANAGE=false`).
- **Horizon (`horizon`):** Copia acotada de Mañutí ejecutando solo workers de colas con Supervisor.
- **Reverb (`reverb`):** Copia acotada de Mañutí ejecutando solo WebSockets con Supervisor.

## Qué hace el orquestador (5 fases)

1. Recolecta (o carga desde `cluster.conf`) la configuración compartida, el inventario de servidores y las credenciales SSH/sudo.
2. Genera automáticamente:
   - Una **llave SSH dedicada (`ed25519`)** en `scripts/install-cluster/keys/id_ed25519_manuti` (ignorada por Git) si no existe la indicada en `SSH_KEY_PATH`.
   - Una sola **`APP_KEY` compartida** (si no se indicó una) para que sesiones, cookies y colas funcionen en todos los nodos web y workers.
3. Empaqueta `scripts/install/` intacto y un `.conf` individual por rol, copiándolos por SSH/SCP a cada servidor destino.
4. Ejecuta la instalación en **5 fases secuenciales** (uno a uno dentro de cada fase para no saturar disco/controladora ni red):
   - **Fase 1 — Servicios de datos:** `maria` → `redis` → `minio` → `mongo` (opcional).
   - **Fase 2 — Aplicación y workers:**
     - Primero `nodo-1` (con `RUN_MIGRATIONS` / `RUN_SEEDER` si están activos).
     - Luego uno a uno: `horizon`, `reverb` y `nodo-2..N` (con `RUN_MIGRATIONS=false`).
     - Sincroniza la misma `APP_KEY` en todos los nodos/workers y reinicia servicios.
   - **Fase 3 — Balanceador Nginx:** `balanceador` apuntando automáticamente a `LB_NODES` y `LB_REVERB_NODES`.
   - **Fase 4 — Firewall UFW (`APPLY_UFW=true`):** aplica la matriz de comunicación mínima por rol (uno a uno).
   - **Fase 5 — Deploy automatizado / CD en el LB (`SETUP_CD_BASTION=true`):** deja listo el bastión de despliegue en el Balanceador.
5. Guarda logs individuales por servidor en `scripts/install-cluster/logs/<fecha>/`.

## Matriz de reglas de comunicación UFW (Fase 4)

En todos los servidores se aplica primero `default deny incoming`, `default allow outgoing` y `allow ${SSH_DEFAULT_PORT}/tcp` antes de habilitar UFW:

| Rol | Puertos / Orígenes permitidos |
| :--- | :--- |
| **Balanceador** | `${LB_PORT}/tcp` y `443/tcp` (Anywhere). *(Si usas Cloudflare Tunnel puedes mantenerlos cerrados).* |
| **Nodos Web** (`nodo-1..N`) | `80/tcp` solo desde `LB_IP`. |
| **MariaDB** | `${DB_PORT}/tcp` solo desde `nodo-1..N`, `horizon` y `reverb`. |
| **Redis** | `${REDIS_PORT}/tcp` solo desde `nodo-1..N`, `horizon` y `reverb`. |
| **MongoDB** | `${MONGO_PORT}/tcp` solo desde `nodo-1..N`, `horizon` y `reverb`. |
| **Reverb** | `${REVERB_PORT}/tcp` **cerrado al mundo**; solo desde `LB_IP` (WebSockets de clientes), `nodo-1..N` y `horizon` (emisión interna). |
| **Horizon** | Solo SSH (consumidor pasivo). |
| **MinIO** | `${MINIO_PORT}/tcp` (API S3) y `${MINIO_CONSOLE_PORT}/tcp` solo desde `MINIO_CONSOLE_ALLOW_CIDR` (si se deja vacío, se deriva el `/24` de `MINIO_IP`). |

## Deploy automatizado (CD) en el Balanceador (Fase 5)

Cuando `SETUP_CD_BASTION=true`, el orquestador configura el Balanceador (`LB_IP`) como bastión de despliegue continuo:

- **Llave SSH de deploy:** genera `~/.ssh/id_ed25519_deploy` en el LB y autoriza su `.pub` en `authorized_keys` de todos los nodos web, `horizon` y `reverb`.
- **Sudoers mínimo (`/etc/sudoers.d/manuti-deployer`):**
  - **Web:** `NOPASSWD` solo para `systemctl reload php${PHP_VERSION}-fpm`.
  - **Horizon:** `NOPASSWD` solo para `supervisorctl restart horizon`.
  - **Reverb:** `NOPASSWD` solo para `supervisorctl restart reverb`.
- **Archivo maestro de entorno:** copia el `.env` real de `nodo-1` a `~/scripts/.env.master` en el LB con permisos `600`.
- **Script `~/scripts/deploy.sh`:** actualiza en paralelo nodos web, `horizon` y `reverb` (`git fetch`/`reset --hard`, `.env` con permisos **`640`**, limpieza/caché de Laravel, reinicio de servicios por rol y verificación de código de salida por PID).

### Cómo ejecutar el deploy automatizado desde el Balanceador

Conéctate por SSH al Balanceador **con el usuario de la aplicación (`APP_USER`, ej. `ubuntu` o `manuelaguado`, no `root`)**:

```bash
ssh <APP_USER>@<LB_IP>
```

#### 1. Desplegar cambios de código (o propagar `.env.master`)
```bash
~/scripts/deploy.sh
```
*(También puedes ejecutarlo con `bash ~/scripts/deploy.sh`.)*

#### 2. Actualizar una variable de entorno en todo el clúster
Si necesitas cambiar algo en `.env` (por ejemplo `REVERB_SCALING_ENABLED=false`), edita primero el archivo maestro en el Balanceador y luego lanza el script:

```bash
nano ~/scripts/.env.master
chmod 600 ~/scripts/.env.master
~/scripts/deploy.sh
```

`deploy.sh` copiará `.env.master` a todos los nodos web, `horizon` y `reverb` con permisos `640`, ejecutará `git fetch`/`git reset --hard origin/<rama>`, regenerará cachés de Laravel y recargará `php-fpm` / `supervisor` según cada rol.

#### 3. Distribuir el PAT de GitHub para `git fetch` (repositorios privados)
Durante la instalación inicial, `scripts/install/modules/app.sh` usa el PAT en un archivo temporal y lo borra al terminar el `git clone`. Por eso, antes del primer `~/scripts/deploy.sh` en un repositorio privado (o cuando rotes el token), debes guardar el PAT en `~/.git-credentials` de los nodos web, `horizon` y `reverb` desde el Balanceador:

```bash
read -r -s -p "GitHub PAT: " GH_PAT && echo

for IP in <WEB_1> <WEB_2> <WEB_3> <HORIZON_IP> <REVERB_IP>; do
  ssh -p <SSH_PORT> -i ~/.ssh/id_ed25519_deploy <APP_USER>@"$IP" "
    git config --global credential.helper store
    printf 'https://x-access-token:%s@github.com\n' '$GH_PAT' > ~/.git-credentials
    chmod 600 ~/.git-credentials
  " && echo "OK $IP"
done

unset GH_PAT
```

VGR:

```bash
read -r -s -p "GitHub PAT: " GH_PAT && echo

for IP in 192.168.16.148 192.168.16.138 192.168.16.189 192.168.16.227 192.168.16.104; do
  ssh -p 22 -i ~/.ssh/id_ed25519_deploy root@"$IP" "
    git config --global credential.helper store
    printf 'https://x-access-token:%s@github.com\n' '$GH_PAT' > ~/.git-credentials
    chmod 600 ~/.git-credentials
  " && echo "OK $IP"
done

unset GH_PAT
```


*(Como alternativa más segura para evitar guardar el PAT en cada servidor, puedes configurar una **Deploy Key SSH** de solo lectura en GitHub o pasar un token temporal solo durante la ejecución de `deploy.sh`.)*

> **Nota:** si entraste como `root` al Balanceador, cambia primero al usuario dueño del script (`su - <APP_USER>`) porque la llave `~/.ssh/id_ed25519_deploy` y `~/scripts/.env.master` viven en el `home` de `APP_USER`.

## Requisitos

### En el equipo controlador
- `bash`, `ssh`, `scp`, `tar`, `openssl`, `ssh-keygen`
- `sshpass` (solo si usas autenticación SSH por contraseña; el script ofrece instalarlo con `apt` si falta)

### En cada servidor destino
- Ubuntu 24.04 / 26.04 recién instalado con acceso SSH y usuario con permisos `sudo`.

## Llave SSH del controlador (opcional si usas `auth_mode: "password"`)

En `servers.json.example`, el modo por defecto es `"auth_mode": "password"` (no requiere llave previa, solo `sshpass`).

Si prefieres conectarte con llave (`"auth_mode": "key"`):
- Si la llave no existe y `SSH_AUTO_GENERATE_KEY=true`, el script la crea automáticamente en `SSH_KEY_PATH`.
- **Importante:** una llave recién creada debe copiarse primero a cada servidor destino (`authorized_keys`) para que el controlador pueda entrar sin contraseña.

Comandos para crear y propagar la llave manualmente:

```bash
# 1. Crear carpeta y generar llave dedicada ed25519
mkdir -p scripts/install-cluster/keys && chmod 700 scripts/install-cluster/keys
ssh-keygen -t ed25519 -N "" -C "manuti-cluster-deploy" -f scripts/install-cluster/keys/id_ed25519_manuti

# 2. Copiar la llave pública a cada servidor destino (repetir por cada IP)
ssh-copy-id -i scripts/install-cluster/keys/id_ed25519_manuti.pub usuario@192.168.16.100

# 3. Probar acceso sin contraseña
ssh -i scripts/install-cluster/keys/id_ed25519_manuti usuario@192.168.16.100 "echo OK"
```

## Uso

### Modo interactivo (recomendado la primera vez)

```bash
bash scripts/install-cluster/deploy-cluster.sh
```

Al final podrás guardar toda la configuración en `scripts/install-cluster/cluster.conf` (ignorado por Git) para reutilizarla o depurar.

### Modo desatendido

```bash
cp scripts/install-cluster/cluster.conf.example scripts/install-cluster/cluster.conf
# Edita cluster.conf con tus IPs y credenciales
bash scripts/install-cluster/deploy-cluster.sh --config scripts/install-cluster/cluster.conf --non-interactive
```

### Usando inventario JSON de servidores (`servers.json`)

Puedes definir `ip`, `port`, `user`, `password`, `sudo_password`, `auth_mode`, `key_path` y `type` (`lb`, `web`, `db`, `redis`, `mongo`, `minio`, `horizon`, `reverb`) por servidor en un solo JSON:

```bash
cp scripts/install-cluster/servers.json.example scripts/install-cluster/servers.json
# Edita servers.json con tus IPs, usuarios y contraseñas reales
bash scripts/install-cluster/deploy-cluster.sh \
  --inventory scripts/install-cluster/servers.json \
  --config scripts/install-cluster/cluster.conf \
  --non-interactive
```

*(Alias aceptados para `type`: `balanceador`/`lb`, `nodo`/`web`, `maria`/`mariadb`/`mysql`/`db`, `redis`, `mongo`/`mongodb`, `storage`/`minio`, `worker`/`horizon`, `realtime`/`reverb`. `servers.json` está en `.gitignore`.)*

### Verificar plan sin instalar (`--dry-run`)

```bash
bash scripts/install-cluster/deploy-cluster.sh --config scripts/install-cluster/cluster.conf --dry-run
```

Genera los `.conf` por servidor en la carpeta de logs para revisarlos antes de tocar ningún servidor remoto.

## Logs generados

Cada ejecución crea `scripts/install-cluster/logs/<YYYYMMDD-HHMMSS>/` con:

- `configs/<rol>.conf`: archivo exacto enviado a cada servidor.
- `<rol>.log`: salida completa de `install.sh` en ese servidor.
- `ufw-<rol>.log`: reglas aplicadas y `ufw status numbered`.
- `cd-bastion.log`: configuración de la Fase 5 en el Balanceador.
