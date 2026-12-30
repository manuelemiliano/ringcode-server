# Instalador Universal de Mañutí (Ubuntu 24.04 / 26.04.1)

Conjunto de scripts modulares para instalar **Mañutí** de forma guiada o desatendida en modo **Monolito** (todo en un servidor) o **Distribuido / Balanceado** (eligiendo exactamente qué componentes instalar en cada servidor).

## Estructura

- `install.sh`: punto de entrada universal.
- `lib/common.sh`: helpers de logging, menús interactivos, validaciones y edición segura de `.env`.
- `lib/config.sh`: preguntas condicionales para **Monolito** o **Distribuido**.
- `modules/`:
  - `base.sh`: paquetes base del sistema y usuario dueño de la app.
  - `mongo.sh`: MongoDB + `mongodb-database-tools` (`mongodump`/`mongorestore`) + autenticación opcional.
  - `mariadb.sh`: MariaDB + aseguramiento desatendido + creación de BD/usuario (y permisos opcionales de preflight).
  - `redis.sh`: Redis con `bind`, `protected-mode` y contraseña opcional.
  - `minio.sh`: MinIO `.deb`, usuario/volumen, `/etc/default/minio`, cliente `mc`, bucket y políticas `avatars`/`branding`/`architecture`.
  - `php.sh`: PHP 8.5-FPM + extensiones + perfil de límites (`upload_max_filesize` / `post_max_size`).
  - `node.sh`: Node.js y npm.
  - `composer.sh`: Composer global + dependencias Python/Graphviz requeridas por `composer.json`.
  - `app.sh`: clonación/uso de repo, `.env`, permisos/ACLs, `composer install`, `npm install/build`, `key:generate`, migraciones/seeders opcionales.
  - `horizon.sh`: Supervisor + `horizon.conf` + herramientas cliente SQL/Mongo para Database Backup.
  - `reverb.sh`: Supervisor + `reverb.conf`.
  - `nginx_node.sh`: Virtual host Nginx para Monolito o Nodo Mañutí.
  - `nginx_lb.sh`: Nginx Load Balancer con `upstream` de nodos Mañutí y WebSockets Reverb (`/app`, `/apps`).
  - `ringcode.sh`: configuración integral de **Ring Code** (variables `.env`, instalación opcional de Coturn STUN/TURN para WebRTC, cron del Scheduler, permisos/rol `Usuario RingCode`, HTTPS híbrido/estricto en Nginx y recarga de Horizon/Reverb).

## Scripts complementarios de Ring Code (en `scripts/`)

- `scripts/install-ringcode.sh`: instala y configura **Ring Code** encima de una instalación base ya existente del framework Mañutí (usa `scripts/ringcode-install.conf.example`).
- `scripts/enable-https-selfsigned.sh`: genera CA raíz local + certificado X.509 v3 con SAN y alterna Nginx entre `--hybrid` (API móvil en HTTP :80 + Chrome `/q/*` en HTTPS :443) y `--strict` (todo HTTPS :443).

## Uso rápido

En el servidor nuevo y limpio:

```bash
sudo bash scripts/install/install.sh
```

El asistente guardará opcionalmente tus respuestas en `scripts/install/manuti-install.conf` (con permisos `600` e ignorado por git).

### Re-ejecución desatendida (o clonado en otro nodo)

```bash
sudo bash scripts/install/install.sh --config scripts/install/manuti-install.conf --non-interactive
```

## Logs

Cada ejecución genera un log completo en:

```text
/var/log/manuti-install-YYYYMMDD-HHMMSS.log
```

## Orden recomendado para despliegue distribuido

1. Servidores de datos: `maria`, `mongo`, `redis`, `minio`
2. Primer `nodo` Mañutí (ejecutando migraciones y seeders)
3. Nodos `nodo` adicionales (sin ejecutar migraciones)
4. Workers: `horizon` y `reverb`
5. `balanceador` (Nginx Load Balancer apuntando a las IPs de los nodos y Reverb)
