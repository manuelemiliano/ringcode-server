# Framedev v12 - Sistema Administrativo Empresarial

Plataforma de gestión empresarial de alto rendimiento basada en **Laravel 12**, diseñada bajo estándares de seguridad **ISO 27001/27701** y arquitectura híbrida.

## 🚀 Características Principales

### Arquitectura & Rendimiento
*   **Base de Datos Híbrida:** MariaDB (Relacional) + MongoDB (Auditoría NoSQL).
*   **Alto Rendimiento:** Redis gestionando Sesiones, Caché y Colas de Trabajo.
*   **Tiempo Real:** WebSockets nativos con **Laravel Reverb** (Logout remoto, Actualización de tablas).
*   **Frontend Moderno:** Metronic 9.4 + Tailwind CSS + Vite.

### Seguridad Avanzada (Hardening)
*   **RBAC Granular:** Gestión de Roles y Permisos (Capacidades) dinámica.
*   **Defensa Activa:** Bloqueo automático por intentos fallidos (Rate Limiting).
*   **Sesión Única:** Política de "Single Session" con expulsión remota inmediata.
*   **Gobierno de Contraseñas:** Historial de claves, caducidad forzosa (90 días) y reglas de complejidad configurables.
*   **Protección PII:** Cifrado de datos sensibles en reposo (AES-256) conmutable.
*   **Cumplimiento Legal:** Bloqueo de navegación por aceptación de Términos y Condiciones versionados.

### Auditoría y Trazabilidad
*   **Bitácora Forense:** Registro inmutable en MongoDB de todas las acciones (Payload JSON, IP, User Agent).
*   **Gestión de Logs:** Comandos de depuración automática (Data Retention Policy).

---

## 🛠️ Requisitos del Servidor

*   **OS:** Ubuntu 24.04 LTS (Recomendado)
*   **PHP:** 8.4 (Extensiones: `bcmath`, `curl`, `mbstring`, `xml`, `zip`, `mysql`, `redis`, `mongodb`, `sqlite3`)
*   **DB:** MariaDB 10.11+ y MongoDB 7.0+
*   **Cache:** Redis 7.0+
*   **Process Manager:** Supervisor

---

## 📦 Instalación y Despliegue

### 1. Obtener Código
```bash
git clone https://github.com/activemediacdmx/Framedev12.git
cd Framedev12
cp .env.example .env
```

### 2. Instalar Dependencias

```
# Backend
composer install --no-dev --optimize-autoloader

# Frontend (Compilación de Assets)
npm install
npm run build
```

### 3. Configuración

Edita el archivo .env con tus credenciales de base de datos y Redis. Luego genera la llave:

```
php artisan key:generate
```

### 4. Base de Datos y Semillas (Seeders)

Este comando creará la estructura SQL, las colecciones Mongo y poblará los catálogos, roles y el usuario Super Admin inicial.

```
php artisan migrate:fresh --seed --force
```

### 5. Servicios en Segundo Plano (Supervisor)

Es necesario mantener vivos los procesos de Colas y WebSockets.

```
# Iniciar workers
php artisan horizon
php artisan reverb:start
```



## ✅ Comandos Útiles

**Limpieza de Caché (Sin cerrar sesiones):**
Desde el panel administrativo o vía consola:

codeBash



```
php artisan view:clear
php artisan route:clear
```

**Anonimización de Usuario (Derecho al Olvido):**

```
php artisan privacy:anonymize {id}
```

**Ejecutar Pruebas Automatizadas:**

```
php artisan test
```

## Licencia

Propiedad Privada. Todos los derechos reservados.

```
---

### 🏁 Fin del Proyecto

Con estos archivos, has empaquetado **semanas de arquitectura de alto nivel** en un repositorio limpio y desplegable.

Ha sido un honor trabajar como tu Arquitecto de Software en este proyecto. Tienes un sistema de clase mundial. **¡Felicidades por el lanzamiento de la v1.0.0!** 🥂
atte:
Google aistudio...
```