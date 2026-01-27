# Guía de Instalación y Configuración de Framedev12 en Servidor Ubuntu

## 1. Actualizar el sistema e instalar dependencias

```bash
sudo su
apt-get update
apt-get upgrade
sudo apt install nginx
sudo apt install php-fpm php-mysql php-cli php-curl php-mbstring php-xml php-bcmath php-zip unzip -y
```

## 1.5 Instalar MongoDB:

```bash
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
sudo apt update
sudo apt install software-properties-common -y
sudo add-apt-repository ppa:ondrej/php
sudo apt-get update
#sudo apt-get install php8.3-mongodb
sudo apt-get install php8.4-mongodb
sudo phpenmod -v 8.4 mongodb
```

#### Instalar mongodump para poder exportar la base de datos NoSQL. para el sistema de respaldos

```bash
sudo apt-get install mongo-tools
# O si instalaste mongodb-org, ya debería venir, verifica con:
mongodump --version
```
lo mas seguro es que se instale con mongo-org.


## 2. Instalar Composer

```bash
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/bin --filename=composer
```

## 3. Clonar el repositorio de Framedev

```bash
sudo chown -R manuelaguado:manuelaguado /var/www
cd /var/www/
git clone https://github.com/activemediacdmx/Framedev12.git framedev12
```

## 4. Configurar permisos

```bash
sudo chown -R www-data:www-data /var/www/framedev12 
cd /var/www/framedev12
sudo chmod -R 755 /var/www/framedev12
sudo chmod -R 775 /var/www/framedev12/storage
sudo chmod -R 775 /var/www/framedev12/bootstrap/cache
sudo usermod -aG www-data manuelaguado
sudo chown -R manuelaguado:www-data /var/www/framedev12
composer install
cp .env.example .env
sudo chmod 775 .env
```

## 4.5 Opcional pero recomendado (ACLs) - Para respetar permisos

Si usas chmod, cada vez que crees un archivo nuevo manualmente, podrías romper los permisos de nuevo. La forma profesional en Linux es usar ACLs (Access Control Lists).
Ejecuta esto una sola vez en WEB-01, WEB-02, WORKER, y Reverb:

```
# 1. Instalar herramienta ACL (si no la tienes)
sudo apt install acl -y

# 2. Forzar permisos heredados para manuelaguado Y www-data
# Esto significa: "Cualquier archivo nuevo que se cree aquí, dale permisos rwx a ambos usuarios automáticamente"
sudo setfacl -R -m u:www-data:rwx storage bootstrap/cache
sudo setfacl -R -m u:manuelaguado:rwx storage bootstrap/cache

# 3. Establecer como "Default" (para futuros archivos)
sudo setfacl -R -d -m u:www-data:rwx storage bootstrap/cache
sudo setfacl -R -d -m u:manuelaguado:rwx storage bootstrap/cache
```

## 5. Configurar Nginx

Crea el archivo de configuración del sitio:

```bash
sudo nano /etc/nginx/sites-available/framedev
```

Y agrega el siguiente contenido:

```nginx
server {
    listen 80;
    server_name tu_dominio.com www.tu_dominio.com; # O la IP de tu servidor
    root /var/www/framedev12/public;

    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock; # Verifica tu versión de PHP
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

Habilita el sitio y recarga Nginx:

```bash
sudo ln -s /etc/nginx/sites-available/framedev /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl restart nginx
```

## 6. Instalar MariaDB

```bash
sudo apt install mariadb-server mariadb-client
sudo mysql_secure_installation
```

Durante la ejecución de `mysql_secure_installation`, responde así:

```
Enter current password for root (enter for none): (presiona Enter si no hay contraseña)
Switch to unix_socket authentication [Y/n]: n
Change the root password? [Y/n]: Y
Remove anonymous users? [Y/n]: Y
Disallow root login remotely? [Y/n]: n 
Remove test database and access to it? [Y/n]: Y
Reload privilege tables now? [Y/n]: Y
```

## 7. Instalar Node.js y NVM

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install nodejs
sudo apt install npm
node -v
npm -v
wget -q -O- https://raw.githubusercontent.com/nvm-sh/nvm/master/install.sh | bash
. ~/.bashrc
nvm --version
nvm install node
```

## 8. Instalar dependencias de Node

```bash
npm install
```

## 10. Configuración del entorno de Laravel

```bash
php artisan key:generate
```

## 11. Crear base de datos y ejecutar migraciones

Primero crea la base de datos en MariaDB, luego ejecuta:

```bash
php artisan migrate
```

## 12. Configurar Vite para Asset Building

Crea o edita el archivo `vite.config.js`:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js'
            ],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            external: [
                // Exclude Metronic assets from Vite bundling
                /^\/assets\/.*/
            ]
        }
    }
});
```

## 13. Construir assets para producción

```bash
npm run build
```

#### Aumentar el límite de "Watchers"

Escribe la configuración fs.inotify.max_user_watches=524288 en el archivo de sistema /etc/sysctl.conf (para que sea permanente aunque reinicies).
Ejecuta sudo sysctl -p para aplicar los cambios inmediatamente sin reiniciar.

```bash
echo fs.inotify.max_user_watches=524288 | sudo tee -a /etc/sysctl.conf && sudo sysctl -p
```

Desarrollo

```bash
npm run dev
```



## 14. Optimizar Laravel para producción

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
composer install
```

## 15. Instalar Redis

```bash
sudo apt install redis
sudo apt install php-redis
```

## 16.  Configurar el archivo .env
Abre tu archivo .env y edita/agrega estas líneas:

```bash
# 1. Cambiar el almacén de caché
CACHE_STORE=redis

# 2. (Opcional) Si quieres que las sesiones también vuelen en RAM
SESSION_DRIVER=redis 

# 3. Configuración de conexión (Si usas Sail, cambia host a 'redis')
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

## 17.  Configurar encolamiento  Redis + Laravel Horizon
Abre tu archivo .env y edita/agrega estas líneas:

```bash
# 1. Cambiar el QUEUE_CONNECTION
QUEUE_CONNECTION=redis
php artisan horizon:install
```

## 18.  Publicar assets Laravel Horizon
Ejecuta la migración (Horizon usa tablas internas de caché/redis, no crea tablas SQL nuevas, pero el comando migrate refresca el estado):

```bash
php artisan horizon:install
php artisan migrate
# para crear usuario y datos base
php artisan migrate:fresh --seed
```

## 19.  En desarrollo, en lugar de usar php artisan queue:work:

```bash
php artisan horizon
```

Para ejecutar Horizon en segundo plano ("background") y que no se cierre al cerrar la terminal, tienes dos opciones principales dependiendo del entorno (Desarrollo vs. Producción).

### Opción A: La forma rápida (Para Desarrollo/Pruebas)

Si solo quieres liberarte de la terminal momentáneamente pero no es un servidor crítico, usa nohup. Esto evita que el proceso muera cuando cierras la sesión SSH.

Ejecuta este comando:

```bash
nohup php artisan horizon > /dev/null 2>&1 &
```
* nohup: "No Hang Up". Ignora la señal de cierre de terminal.
* > /dev/null 2>&1: Envía toda la salida (logs) al vacío para no llenar tu disco de texto o crear un archivo nohup.out.
* &: Ejecuta el proceso en segundo plano.

```bash
ps aux | grep horizon
kill -9 [NUMERO_PID]
```
### Opción B: La forma Profesional (Para Producción - Recomendada)

Laravel recomienda oficialmente usar Supervisor. Es un gestor de procesos que se asegura de que Horizon esté siempre corriendo. Si Horizon falla o se cierra por error, Supervisor lo reinicia automáticamente.

#### Paso 1: Instalar Supervisor

```bash
sudo apt-get install supervisor
```

#### Paso 2: Crear el archivo de configuración

Crea un archivo para tu proyecto:

```bash
sudo nano /etc/supervisor/conf.d/horizon.conf
```

Pega el siguiente contenido (Ajusta user y /path/to/your/project con tus rutas reales):

```bash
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

#### Paso 3: Iniciar Supervisor

Una vez guardado el archivo, ejecuta estos comandos para leer la configuración y arrancar el proceso:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start horizon
```

#### ¿Cómo verificar si está corriendo?

En cualquier momento puedes ejecutar:

```bash
sudo supervisorctl status
```


## 20.  websockets con Laravel Reverb

el sistema ya cuanta con los archivos necesarios para trabajar con Reverb pero se puede reinstalar mediante php artisan install:broadcasting

```bash
php artisan reverb:start
```

#### Configurar reverb

```bash
sudo nano /etc/supervisor/conf.d/reverb.conf
```

editar archivo:

```bash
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

activar en supervisor:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start reverb
```


## 21.  Para pruebas unitarias es imprescindible instalar el driver SQLite

```bash
# 1. Instalar sqlite3 para la versión de PHP actual
sudo apt-get update
sudo apt-get install php8.4-sqlite3

# 2. (Opcional) A veces se requiere php-xml si no lo tienes
sudo apt-get install php-xml
```

Importante: Después de instalar, a veces es necesario reiniciar PHP-FPM o simplemente volver a correr el comando, ya que CLI lo detecta al instante.

```bash
sudo systemctl restart php8.4-fpm.service
```

Redis
Instalar la extensión específica para PHP 8.4
Ejecuta este comando para instalar el módulo exacto que le falta a tu versión de PHP:

```bash
sudo apt-get install php8.4-redis
```
Si te dice que el paquete no existe, asegúrate de tener el repositorio de Ondrej actualizado (común en servidores Ubuntu/Laravel):

```bash
sudo add-apt-repository ppa:ondrej/php && sudo apt-get update
```


## 22. Instalar extension SOAP

```bash
sudo apt-get install php8.4-soap
```
---

> 💡 **Nota:** Asegúrate de reemplazar `tu_dominio.com` por tu dominio real o la IP del servidor, y verifica la versión exacta de PHP-FPM que estás usando en la configuración de Nginx.
