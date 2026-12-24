Limpiar reglas

```
sudo ufw reset
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow ssh
```

1. 🛡️ El Guardián: Load Balancer (192.168.1.143)
Es el único que debe estar expuesto "al mundo" (Anywhere) en puertos HTTP/HTTPS.

```
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

2. 👻 Los Invisibles: Web Cluster (147, 148, 149)
Estos servidores actualmente tienen el firewall apagado. Idealmente, nadie debería poder cargar la web poniendo http://192.168.1.147. Todo el tráfico debe pasar forzosamente por el Load Balancer para garantizar SSL y balanceo.

Ejecutar en Web-01, Web-02, Web-03:

```
sudo ufw allow ssh
sudo ufw allow from 192.168.1.143 to any port 80 proto tcp
sudo ufw enable
```

3. 💎 La Bóveda: MariaDB (192.168.1.144)
Aquí cerramos filas. Solo las aplicaciones que necesitan datos pueden entrar.

```
sudo ufw allow ssh
sudo ufw allow from 192.168.1.147 to any port 3306 proto tcp
sudo ufw allow from 192.168.1.148 to any port 3306 proto tcp
sudo ufw allow from 192.168.1.149 to any port 3306 proto tcp
sudo ufw allow from 192.168.1.150 to any port 3306 proto tcp
sudo ufw allow from 192.168.1.151 to any port 3306 proto tcp
sudo ufw enable
```

4. ⚡ Caché: Redis (192.168.1.146)
Actualmente lo tienes abierto a toda la red (192.168.1.0/24). Lo ideal es restringirlo igual que la base de datos para evitar que un dispositivo infectado en la red local intente inyectar comandos en Redis.

```
sudo ufw allow ssh
sudo ufw allow from 192.168.1.147 to any port 6379 proto tcp
sudo ufw allow from 192.168.1.148 to any port 6379 proto tcp
sudo ufw allow from 192.168.1.149 to any port 6379 proto tcp
sudo ufw allow from 192.168.1.150 to any port 6379 proto tcp
sudo ufw allow from 192.168.1.151 to any port 6379 proto tcp
sudo ufw enable
```

5. 📜 Auditoría: MongoDB (192.168.1.145)
Igual que Redis, cerramos la red local y abrimos solo a quien escribe logs.

```
sudo ufw allow ssh
sudo ufw allow from 192.168.1.147 to any port 27017 proto tcp
sudo ufw allow from 192.168.1.148 to any port 27017 proto tcp
sudo ufw allow from 192.168.1.149 to any port 27017 proto tcp
sudo ufw allow from 192.168.1.150 to any port 27017 proto tcp
sudo ufw enable
```

6. 📡 Realtime: Reverb (192.168.1.151)
Reverb necesita recibir conexiones WebSockets de los usuarios finales.

```
sudo ufw allow ssh
sudo ufw allow 8080/tcp
sudo ufw enable
```

7. 🏗️ Worker: Horizon (192.168.1.150)
Los workers suelen ser consumidores pasivos (salen a buscar trabajo, no reciben peticiones), excepto por SSH.

```
sudo ufw allow ssh
sudo ufw enable
```

8. 📦 Storage: MinIO (192.168.1.132)

```
sudo ufw allow ssh
sudo ufw allow 9000/tcp
sudo ufw allow from 192.168.1.0/24 to any port 9001 proto tcp
sudo ufw enable
```