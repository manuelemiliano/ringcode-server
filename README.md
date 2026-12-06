### Laravel 13
# 1. Mongo DB

```
# Instalar dependencias necesarias
sudo apt-get install gnupg curl

# Importar la llave GPG de MongoDB
curl -fsSL https://www.mongodb.org/static/pgp/server-7.0.asc | \
   sudo gpg -o /usr/share/keyrings/mongodb-server-7.0.gpg \
   --dearmor

# Añadir el repositorio a tu lista de fuentes
echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-7.0.gpg ] https://repo.mongodb.org/apt/ubuntu jammy/mongodb-org/7.0 multiverse" | sudo tee /etc/apt/sources.list.d/mongodb-org-7.0.list

sudo apt-get update
sudo apt-get install -y mongodb-org

# Recargar el demonio de control de servicios
sudo systemctl daemon-reload

# Iniciar el servicio
sudo systemctl start mongod

# Verificar estado
sudo systemctl status mongod

#Inicio Automático
sudo systemctl enable mongod

#Connector php
sudo apt install software-properties-common -y
sudo apt-get install php8.4-mongodb
sudo phpenmod -v 8.4 mongodb
```

# 2. Instalar Maria DB

```
sudo apt install mariadb-server mariadb-client
sudo mysql_secure_installation
```

### Opciones durante la ejecución de mysql_secure_installation:

```
Enter current password for root (enter for none): (presiona Enter si no hay contraseña)
Switch to unix_socket authentication [Y/n]: n
Change the root password? [Y/n]: Y
Remove anonymous users? [Y/n]: Y
Disallow root login remotely? [Y/n]: n 
Remove test database and access to it? [Y/n]: Y
Reload privilege tables now? [Y/n]: Y
```

# 3. Instalar Redis

```
sudo apt install redis
```

# 4. PHP
```
sudo add-apt-repository ppa:ondrej/php && sudo apt-get update
sudo apt install php8.4-fpm php8.4-mysql php8.4-redis php8.4-mongodb php8.4-sqlite3 php8.4-soap php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl php8.4-gd -y
```

### Límites de carga de archivos en PHP-FPM (configuración sugerida)
Edita `/etc/php/8.4/fpm/php.ini` y ajusta los valores de acuerdo con las reglas de negocio de cada implementación (por defecto PHP usa `upload_max_filesize = 2M` y `post_max_size = 8M`):
```ini
upload_max_filesize = 10M
post_max_size = 12M
```

> **Nota:** Estos valores son una **configuración base sugerida**. Ajústalos según la finalidad del proyecto del cliente y mantén siempre la jerarquía `upload_max_filesize < post_max_size <= client_max_body_size` (en Nginx) para evitar errores `413 Request Entity Too Large`:
>
> | Escenario / Regla de negocio | `upload_max_filesize` | `post_max_size` | `client_max_body_size` (Nginx) |
> | :--- | :---: | :---: | :---: |
> | Solo identidad gráfica (logotipos, portadas) e imágenes | `5M` | `8M` | `10M` |
> | Uso general: imágenes + documentos PDF/Office (sugerido) | `10M` | `12M` | `16M` |
> | Expedientes pesados o cargas masivas de archivos | `25M` – `50M` | `30M` – `60M` | `32M` – `64M` |

```
sudo systemctl reload php8.4-fpm.service
sudo systemctl status php8.4-fpm
```

# 5. Nginx

```
sudo apt-get update
sudo apt-get upgrade
sudo apt install nginx
```

### Configurar Nginx

#### Crea el archivo de configuración del sitio:

```
sudo nano /etc/nginx/sites-available/framedev
```
#### Y agrega el siguiente contenido:

```
server {
    listen 80;
    server_name tu_dominio.com www.tu_dominio.com; # O la IP de tu servidor
    root /var/www/framedev13/public;

    index index.php index.html;

    # Límite sugerido acorde a las reglas de negocio (Nginx limita a 1M por defecto; mantener >= post_max_size de PHP)
    client_max_body_size 16M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock; # Verifica tu versión de PHP
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

#### Habilita el sitio y recarga Nginx:

```
sudo ln -s /etc/nginx/sites-available/framedev /etc/nginx/sites-enabled/

# elimina la configuracion por default
sudo rm /etc/nginx/sites-enabled/default
# verifica la validez de la configuración
sudo nginx -t
# reinicia el servicio
sudo systemctl restart nginx
# se paciente aun no existen las rutas
```

# 6. Instalar NVM, Node, Node.js y NVM

```
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.39.7/install.sh | bash
source ~/.bashrc
nvm --version
nvm install node
sudo apt install nodejs
sudo apt install npm
node -v
npm -v
```

# 7. Instalar Composer

```
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/bin --filename=composer
```

## Clonar repositorio

```
# preparar permisos para clonar
sudo chown -R manuelaguado:manuelaguado /var/www

# movernos a la carpeta www
cd /var/www

# seguro ya esta instalado pero si no instala git
sudo apt install git

# en caso de desarrollo para no ingresar credenciales en cada actividad de git
git config --global credential.helper store

# clonar el proyecto
git clone https://github.com/activemediacdmx/Framedev12.git framedev12
```

# 8. Permisos

```
# 1. Asegurar que TU usuario pertenece al grupo del servidor web
# (Si ya lo hiciste, no pasa nada por repetirlo)
sudo usermod -aG www-data $USER

# 2. Asignar Dueño y Grupo (El paso definitivo)
# Tú eres el dueño (para editar sin sudo) y www-data es el grupo (para que Nginx lea)
sudo chown -R $USER:www-data /var/www/framedev12

# 3. Permisos Inteligentes (Directorios vs Archivos)
# Directorios a 775 (Dueño y Grupo pueden hacer todo, Otros solo leer)
sudo find /var/www/framedev12 -type d -exec chmod 775 {} \;

# Archivos a 664 (Dueño y Grupo leen/escriben, Nadie ejecuta)
sudo find /var/www/framedev12 -type f -exec chmod 664 {} \;

# 4. Permisos Críticos de Laravel (Donde la app escribe logs y caché)
# Estos necesitan permiso total para el grupo
sudo chmod -R 775 /var/www/framedev12/storage
sudo chmod -R 775 /var/www/framedev12/bootstrap/cache

# 5. Configuración del Entorno y Seguridad
cd /var/www/framedev12
cp .env.example .env

# 6. Seguridad del .env
# 640: Tú lees/escribes, Nginx lee. NADIE MÁS tiene acceso.
sudo chmod 640 .env
```

## Opcional pero recomendado (ACLs) - Para respetar permisos

```
# 1. Instalar herramienta ACL (si no la tienes)
sudo apt install acl -y

# 2. Forzar permisos heredados para $USER Y www-data
# Esto significa: "Cualquier archivo nuevo que se cree aquí, dale permisos rwx a ambos usuarios automáticamente"
sudo setfacl -R -m u:www-data:rwx storage bootstrap/cache
sudo setfacl -R -m u:$USER:rwx storage bootstrap/cache

# 3. Establecer como "Default" (para futuros archivos)
sudo setfacl -R -d -m u:www-data:rwx storage bootstrap/cache
sudo setfacl -R -d -m u:$USER:rwx storage bootstrap/cache
```

# 9. Instalacion de componentes y dependencias

```
composer install
npm install
npm install
php artisan key:generate

```

# 10. Instalacion y configuracion de min.io

### FASE 1: Instalación y Configuración del Servidor MinIO (Ubuntu 24.04)

MinIO es un binario estático escrito en Go. Aunque se puede ejecutar directamente, en Ubuntu 24.04 la forma más limpia y mantenible es mediante el paquete `.deb` oficial, que configura automáticamente `systemd`.

#### 1. Actualización del Sistema y Prerrequisitos
Accede a tu servidor Ubuntu donde alojarás MinIO (el servidor 192.168.1.XX).

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install wget -y
```
#### 2. Descarga e Instalación del Paquete Oficial
MinIO no está en los repositorios predeterminados de Ubuntu (o las versiones suelen ser obsoletas). Descargaremos la última versión estable oficial.

```bash
# Descargar el paquete .deb más reciente para arquitectura AMD64
wget https://dl.min.io/server/minio/release/linux-amd64/minio_20250907161309.0.0_amd64.deb -O minio.deb

# Instalar el paquete
sudo dpkg -i minio.deb
```

MinIO necesita una carpeta física (o un disco montado) para guardar los objetos, asumiremos que la carpeta /mnt/data es en realidad un disco montado, verificar documentacion referente a montajes para este punto.

```
Si es tu server de desarrollo crea la carpeta

sudo mkdir /mnt/data/
```

Primero necesitamos que exista el grupo con el ID 988 para poder asignárselo al usuario. Le llamaremos `minio-group` (o `minio-user` si prefieres que el grupo se llame igual que el usuario).

```
sudo groupadd -g 988 minio-user
```
Crear el Usuario (UID 999)

```
sudo useradd -u 999 -g 988 -d /home/minio-user -m -s /bin/sh minio-user
```

#### Solo si existe el usuario


MinIO necesita poder escribir en ese disco. Si estás corriendo MinIO con un usuario específico (ej. `minio-user`) o mediante Docker, necesitas ajustar los permisos.

**Caso A: Si vas a usar Docker:**
Simplemente dale permisos a tu usuario actual o al ID que usará el contenedor:

```bash
# Permite lectura/escritura total (útil para empezar)
sudo chmod 777 /mnt/data 

```

**Caso B: Si instalaste MinIO como servicio (Systemd):**

```bash
sudo chown -R minio-user:minio-user /mnt/data
sudo chmod 750 /mnt/data
```
#### Configuración del Entorno (`/etc/default/minio`)

El paquete `.deb` crea un archivo de configuración en `/etc/default/minio`. Vamos a editarlo para definir las credenciales y el puerto de escucha.

```
sudo nano /etc/default/minio
```
Reemplaza el contenido (o edita) con lo siguiente:
```
# Volumen de almacenamiento
MINIO_VOLUMES="/mnt/data"

# Opciones de inicio
# --address : Puerto para la API (S3) -> Usaremos 9000
# --console-address : Puerto para el Panel Web -> Usaremos 9001
MINIO_OPTS="--address :9000 --console-address :9001"

# Credenciales de Administrador (Root)
# ¡CAMBIA ESTO POR CONTRASEÑAS SEGURAS!
MINIO_ROOT_USER=minioadmin
MINIO_ROOT_PASSWORD=CAMBIA_ESTA_CONTRASENA_SEGURA

# URL del servidor (Importante para que los enlaces de compartir funcionen)
# Usa la IP de tu servidor LAN
MINIO_SERVER_URL="http://192.168.1.125:9000"
```
*Nota: Reemplaza `192.168.1.XX` con la IP real de tu servidor MinIO.*

#### Aplicar Cambios y Levantar el Servicio

Ubuntu 24.04 usa `systemd`. El servicio se llama `minio`.

```
# Recargar demonio de sistema
sudo systemctl daemon-reload

# Iniciar MinIO
sudo systemctl start minio

# Habilitar para que inicie automáticamente al arrancar el servidor
sudo systemctl enable minio

# Verificar estado (debe decir "active (running)")
sudo systemctl status minio
```
#### Creación del Bucket (Contenedor de Archivos)

Antes de conectar Laravel, necesitamos crear el "Bucket" donde se guardarán los archivos.

1.  Abre tu navegador web e ingresa a: `http://192.168.1.XX:9001`
2.  Inicia sesión con `minioadmin` / `minioadmin_password_segura`.
3.  Ve al menú **Administrator** -> **Buckets**.
4.  Haz clic en **Create Bucket**.
5.  Nombre del Bucket: `framedev-bucket` (debe ser minúsculas, sin espacios).
6.  Haz clic en **Create Bucket**.
7.  **(Opcional pero recomendado para pruebas)**: Entra al bucket creado, busca la configuración de **Access Policy** y cámbiala a `Public` si quieres que los avatares sean visibles sin firmar URLs (o mantenla `Private` para mayor seguridad y usar URLs temporales). Para este ejemplo, asumiremos un bucket **Privado** (Private).

#### Instalar Cliente MinIO

Utilería para administrar el servicio de min.io

##### Descarga del Binario

Descarga del ejecutable oficial para arquitectura Linux AMD64 utilizando la herramienta `wget`.

```bash
wget https://dl.min.io/client/mc/release/linux-amd64/mc

```
##### Configuración de Permisos y Ruta (Path)

Para integrar el comando `mc` al sistema globalmente, se realizaron dos acciones críticas:

1. Asignación de permisos de ejecución.
2. Despliegue del binario en la ruta de binarios locales (`/usr/local/bin`), lo cual permite su ejecución desde cualquier directorio sin necesidad de variables de entorno adicionales.

```bash
# Asignar permisos de ejecución
chmod +x mc

# Mover a la ruta de sistema
sudo mv mc /usr/local/bin/mc

# Validación de la instalación
mc --version

```
##### Configuración de Conectividad (Alias)

Para permitir la comunicación entre el cliente y el servidor MinIO local, se estableció un "Alias". Este paso guarda las credenciales y la dirección IP para evitar su ingreso repetitivo.

**Comando ejecutado:**

```
mc alias set local http://localhost:9000 minioadmin CAMBIA_ESTA_CONTRASENA_SEGURA
```

Hacer publica la carpeta de avatares

```
mc anonymous set download local/framedev-bucket/avatars
```

Hacer pública la carpeta de logotipos e identidad gráfica (Parametrización)

El prefijo `branding/` dentro del bucket `framedev-bucket` almacena los logotipos parametrizables del sistema (tema claro y oscuro) de forma centralizada para entornos distribuidos. Se crea automáticamente al subir el primer logotipo desde el módulo de **Parametrización → Logotipos**, o puede inicializar la política de lectura pública de inmediato con:

```bash
mc anonymous set download local/framedev-bucket/branding
```

Para verificar que los permisos públicos (`readonly`) se aplicaron correctamente en el bucket:

```bash
mc anonymous list local/framedev-bucket
```
# 11. Modificar el archivo .env

```
APP_NAME='Mañutí v12'		<== Nombre de la Aplicacion
APP_ENV=production			<== Si estas en production o local
APP_KEY=<genera-con-php-artisan-key:generate>		<== genera una clave nueva
APP_DEBUG=false		<== Si es tas en produccion regularmente va en false si es local true
APP_URL=http://192.168.1.122  <== la ip, dominio, subdominio, url de tu app


# Modifica esta seccion para tu conexopn a la base de datos

DB_CONNECTION=mysql
DB_HOST=192.168.1.123
DB_PORT=3306
DB_DATABASE=framedev_db
DB_USERNAME=framedev_user
DB_PASSWORD=<secreto-de-la-base-de-datos>


# Modifica tus credenciales Redis
REDIS_CLIENT=phpredis
REDIS_HOST=localhost
REDIS_PASSWORD=
REDIS_PORT=6379

# Modifica tus credenciales para el correo electronico
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=<usuario-smtp>
MAIL_PASSWORD=<secreto-smtp>
MAIL_FROM_ADDRESS="no-reply@framedev.com"
MAIL_FROM_NAME="${APP_NAME}"


# tu conexion con Mongo dependiendo si tienes o no autentificación
# Conexión por defecto de MongoDB
DB_MONGO_CONNECTION=mongodb
# MongoDB Connection
# MONGODB_DSN="mongodb://127.0.0.1:27017/framedev_logs"
MONGODB_DSN="mongodb://<usuario>:<password>@<host>:27017/framedev_logs?authSource=admin"

# Fallback individual variables (solo si DSN falla)
DB_MONGO_HOST=192.168.1.120
DB_MONGO_PORT=27017
DB_MONGO_DATABASE=framedev_logs
DB_MONGO_USERNAME=<usuario-mongodb>
DB_MONGO_PASSWORD=<secreto-mongodb>
DB_MONGO_AUTH_DATABASE=admin

#Configuracion Vite depende, si esta balanceado, cambia a la IP del LB y pto 80
VITE_REVERB_HOST="192.168.1.153"
VITE_REVERB_PORT=8080
VITE_REVERB_SCHEME="http"

#Credenciales de min.io para persistencia de Archivos
FILESYSTEM_DISK=s3

# Credenciales que definiste en /etc/default/minio
AWS_ACCESS_KEY_ID=<usuario-minio>
AWS_SECRET_ACCESS_KEY=<secreto-minio>
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=framedev-bucket
AWS_ENDPOINT=http://192.168.1.153:9000
AWS_URL=http://192.168.1.153:9000/framedev-bucket
AWS_USE_PATH_STYLE_ENDPOINT=true
```

**Siempre después de cambios en .env**

```
php artisan config:clear
sudo supervisorctl restart all
```

# 12. Supervisor

### Paso 1: Instalar Supervisor

```
sudo apt-get install supervisor
```
### Paso 2: Crear el archivo de configuración

Crea un archivo para tu proyecto:
```
sudo touch /etc/supervisor/conf.d/horizon.conf
sudo touch /etc/supervisor/conf.d/reverb.conf
```

Pega el siguiente contenido (Ajusta user y /path/to/your/project con tus rutas reales):

**Horizon:**
```
sudo nano /etc/supervisor/conf.d/horizon.conf

[program:horizon]
process_name=%(program_name)s
# CAMBIA LA RUTA AL ARTISAN DE TU PROYECTO:
command=php /var/www/framedev12/artisan horizon
# ACTIVA EL REINICIO AUTOMÁTICO:
autostart=true
autorestart=true
# USUARIO LINUX QUE EJECUTA EL COMANDO (ej: manuelaguado o www-data):
user=manuelaguado
redirect_stderr=true
stdout_logfile=/var/www/framedev12/storage/logs/horizon.log
stopwaitsecs=3600
```
**Reverb:**
```
sudo nano /etc/supervisor/conf.d/reverb.conf

[program:reverb]
process_name=%(program_name)s
# Ruta a tu artisan
command=php /var/www/framedev12/artisan reverb:start
autostart=true
autorestart=true
user=manuelaguado
redirect_stderr=true
stdout_logfile=/var/www/framedev12/storage/logs/reverb.log
```
**Activar en supervisor:**
```
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start reverb
```

# 13. Ejecutar las migraciones

```
php artisan migrate:fresh --seed
```

# 14. Aseguramiento de permisos

```
sudo chown $USER:www-data /var/www/framedev12/.env
sudo chmod 640 /var/www/framedev12/.env
sudo chown :www-data /var/www/framedev12
sudo chmod g+s /var/www/framedev12
sudo chmod +x node_modules/.bin/*
sudo chown -R $USER:www-data storage
sudo chmod -R 775 storage
sudo chown -R $USER:www-data bootstrap/cache
sudo chmod -R 775 bootstrap/cache
php artisan view:clear
```

# 15. Reiniciar servicios

```
php artisan config:clear
sudo systemctl restart php8.4-fpm.service
sudo systemctl restart nginx
sudo supervisorctl restart all
```


# 16. Database Backup

La funcionalidad **Database Backup** permite crear, consultar, restaurar y eliminar respaldos de MySQL/MariaDB y MongoDB sin guardar el catálogo de respaldos en las bases que se están respaldando. El estado y los archivos se almacenan en MinIO, por lo que los nodos de una instalación distribuida consultan la misma información.

## 16.1 Componentes principales

- `app/Services/DatabaseBackupService.php`: manifiestos, dumps, restauración, estados y eliminación de objetos.
- `app/Services/DatabaseBackupIntegrityService.php`: validación de claves foráneas SQL, relaciones MongoDB declaradas y preflight profundo opcional.
- `app/Jobs/CreateDatabaseBackup.php`: creación asíncrona del respaldo.
- `app/Jobs/RestoreDatabaseBackup.php`: restauración asíncrona con una segunda validación dentro del worker.
- `app/Http/Controllers/Admin/DatabaseBackupController.php`: endpoints administrativos y autorización.
- `resources/views/admin/backups/index.blade.php`: selección, estados, modales y validación en la interfaz.
- `config/database_backups.php`: disco, prefijo, binarios, cola y opciones de integridad.
- `database/seeders/DatabaseBackupPermissionsSeeder.php`: permisos RBAC de la funcionalidad.

## 16.2 Variables de entorno

Agrega estas variables al `.env` real. Los valores de acceso son ejemplos y deben sustituirse por secretos administrados fuera del repositorio:

```env
DATABASE_BACKUP_DISK=s3
DATABASE_BACKUP_PREFIX=database-backups
BACKUP_PROCESS_TIMEOUT=3600
BACKUP_MYSQL_DUMP_BINARY=mysqldump
BACKUP_MYSQL_BINARY=mysql
BACKUP_MONGODB_DUMP_BINARY=mongodump
BACKUP_MONGODB_RESTORE_BINARY=mongorestore
DATABASE_BACKUP_QUEUE_CONNECTION=redis
DATABASE_BACKUP_QUEUE=default

# Desactivado por defecto; habilitar solo después de preparar permisos y espacio.
DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=false
DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX=backup_preflight_
```

En todos los nodos web y workers deben coincidir el bucket/prefijo de MinIO, la conexión Redis, la cola y las variables de Database Backup. El worker necesita tener instalados `mysqldump`, `mysql`, `mongodump` y `mongorestore`.

## 16.3 Ubicación de los archivos en MinIO

Cada respaldo se guarda bajo un UUID dentro del prefijo configurado:

```text
database-backups/
├── .keep
└── <uuid>/
    ├── manifest.json
    ├── database.sql
    └── mongo-<coleccion>.archive.gz
```

`manifest.json` contiene el identificador legible `DB-XXXXXXXX`, estado, fechas, selección, registros, peso, componentes, errores, `restored_at` y el reporte `integrity_check` cuando se ejecuta la validación.

## 16.4 Permisos RBAC y seeder

La pantalla y sus acciones están separadas por permisos:

- `backup.view`: mostrar el menú y consultar respaldos.
- `backup.create`: encolar respaldos totales o parciales.
- `backup.restore`: validar y encolar restauraciones.
- `backup.delete`: eliminar respaldos y sus objetos de MinIO.

En una instalación existente, ejecuta:

```bash
php artisan db:seed --class=DatabaseBackupPermissionsSeeder
```

En una instalación nueva, el seeder global debe incluir este seeder especializado.

## 16.5 Activar la validación profunda

La validación profunda importa temporalmente el dump SQL en una base aislada antes de una restauración. Para habilitarla:

1. Edita el `.env` real de cada nodo que ejecute la aplicación o Horizon:

   ```env
   DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=true
   DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX=backup_preflight_
   ```

2. Verifica que el usuario configurado en `DB_USERNAME` tenga permisos `CREATE DATABASE` y `DROP DATABASE`.
3. Verifica espacio temporal suficiente para descargar e importar el dump.
4. Confirma que `mysql` exista en el worker.
5. Limpia la configuración y reinicia Horizon:

   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan horizon:terminate
   ```

El supervisor debe levantar Horizon nuevamente. Si la importación temporal falla, el preflight genera un hallazgo crítico y bloquea la restauración. La base temporal y el directorio local se eliminan al terminar; si la creación falla, el cleanup no elimina una base que no haya sido creada por el proceso.

Para comprobar una prueba exitosa:

```bash
mysql -e "SHOW DATABASES LIKE 'backup_preflight_%';"
```

No deberían quedar bases temporales. Si una permanece después de un error, revisa primero los logs y confirma que corresponde al respaldo antes de eliminarla.

Para desactivar la validación profunda, cambia la variable a `false`, ejecuta `php artisan optimize:clear` y reinicia Horizon. La validación de claves foráneas SQL de la Etapa 1 seguirá activa.

## 16.6 Restauraciones parciales y MongoDB

Una restauración parcial puede omitir tablas padre o colecciones relacionadas. El preflight clasifica las dependencias de esta forma:

- `info`: la dependencia está incluida.
- `warning`: no está incluida, pero existe en la base destino; requiere aceptación explícita.
- `critical`: no está incluida y tampoco existe en destino; bloquea la restauración.

Las relaciones lógicas MongoDB no se descubren automáticamente. Solo se validan las relaciones declaradas en `config/database_backups.php`, por ejemplo:

```php
'mongodb_relations' => [
    [
        'from_collection' => 'orders',
        'from_field' => 'customer_id',
        'to_collection' => 'customers',
        'to_field' => '_id',
    ],
],
```

Para restauraciones de producción se recomienda utilizar un respaldo total, conservar el respaldo original y validar conteos, relaciones y funcionamiento de la aplicación después de restaurar.

## 16.7 Operación y monitoreo

La creación y restauración son jobs de Redis procesados por Horizon. El flujo visible en la pantalla es `pending` → `running` → `succeeded` o `failed`; una restauración pasa por `restoring` y termina en `restored` o `failed`.

Para revisar Horizon con Supervisor:

```bash
sudo supervisorctl status horizon
sudo supervisorctl restart horizon
```

Después de cambiar código o configuración, utiliza el procedimiento de despliegue de la instalación y verifica que los workers estén ejecutando la rama y configuración correctas. Consulta también:

- [Documentación técnica](docs/database-backup-tecnico.md)
- [Manual de usuario](docs/manual-usuario-database-backup.md)
- [Presentación](docs/database-backup-presentacion.pptx)
