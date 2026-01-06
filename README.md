1. Actualizar Sistema e Instalar Dependencias 
sudo su
apt-get update
apt-get upgrade
sudo apt install nginx
sudo apt install php-fpm php-mysql php-cli php-curl php-mbstring php-xml php-bcmath php-zip unzip -y

2. Instalar Composer 
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/bin --filename=composer

3. clonar framedev
sudo chown -R manuelaguado:manuelaguado /var/www
cd /var/www/
git clone https://github.com/activemediacdmx/Framedev12.git framedev12

4. Permisos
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

5. Configurar Nginx 
sudo nano /etc/nginx/sites-available/framedev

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

sudo ln -s /etc/nginx/sites-available/framedev /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl restart nginx

6. Instalar MariaDB
sudo apt install mariadb-server mariadb-client
sudo mysql_secure_installation

      Enter current password for root (enter for none): (root SO password)
      Switch to unix_socket authentication [Y/n]: n
      Change the root password? [Y/n]: Y
      Remove anonymous users? [Y/n]: Y
      Disallow root login remotely? [Y/n]: n 
      Remove test database and access to it? [Y/n]: Y
      Reload privilege tables now? [Y/n]: Y

7. Instalar Node
sudo apt update && sudo apt upgrade -y
sudo apt install nodejs
sudo apt install npm
node -v
npm -v
wget -q -O- https://raw.githubusercontent.com/nvm-sh/nvm/master/install.sh | bash
. ~/.bashrc
nvm --version
nvm install node

8. Instalar dependencias adicionales
npm install

10. Configuracion de ambiente
php artisan key:generate

11. crear base de datos y ejecutar:
php artisan migrate

12. Configurar Vite para Asset Building
// vitels.config.js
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

13. Construir assets para produccion

npm run build

14. Optimize Laravel for production

php artisan config:cache
php artisan route:cache
php artisan view:cache

composer install --optimize-autoloader --no-dev