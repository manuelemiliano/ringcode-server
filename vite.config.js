// vite.config.js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',

                // --- NUEVOS MÓDULOS ADMINISTRATIVOS ---
                'resources/js/admin/audit.js',
                'resources/js/admin/audit-policies.js',
                'resources/js/admin/catalogos.js',
                'resources/js/admin/logs.js',
                'resources/js/admin/sessions.js',
                'resources/js/admin/users.js',
                'resources/js/admin/legal.js',
                'resources/js/admin/roles.js',
                'resources/js/admin/permissions.js',
                'resources/js/admin/system-errors.js',
                'resources/js/admin/organigrama.js',
                'resources/js/admin/organigrama-areas.js',
                'resources/js/admin/organigrama-importacion.js',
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
    },
    server: {
        // 1. Escuchar en red
        host: '0.0.0.0',

        // 2. Forzar el puerto 5173 (Si está ocupado, fallará en lugar de cambiar a 5176)
        port: 5173,
        strictPort: true,

        // 3. LA SOLUCIÓN AL ERROR: Permitir CORS explícitamente
        cors: true,

        // 4. Configuración para que el navegador sepa dónde buscar (Tu IP real)
        hmr: {
            host: '192.168.1.64',
        },
    },
});