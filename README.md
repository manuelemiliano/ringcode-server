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

sudo add-apt-repository ppa:ondrej/php
sudo apt-get update
sudo apt-get install php8.3-mongodb
```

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

## 19.  En desarrollo, en lugar de usar php artisan queue:work, ahora usarás:

```bash
php artisan horizon
```


--- 

> 💡 **Nota:** Asegúrate de reemplazar `tu_dominio.com` por tu dominio real o la IP del servidor, y verifica la versión exacta de PHP-FPM que estás usando en la configuración de Nginx.