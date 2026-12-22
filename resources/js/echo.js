import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// 1. Intentamos leer la variable de Vite
const envPort = import.meta.env.VITE_REVERB_PORT;

// 2. Lógica de Autodetección:
// Si envPort existe, lo usamos.
// Si NO existe (undefined), usamos el puerto actual del navegador (window.location.port).
// Si el puerto actual está vacío (es el 80 o 443 estándar), ponemos 80 por defecto.
const currentPort = window.location.port || (window.location.protocol === 'https:' ? 443 : 80);
const finalPort = envPort || currentPort;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: finalPort,
    wssPort: finalPort,
    forceTLS: window.location.protocol === 'https:',
    enabledTransports: ['ws', 'wss'],
});

console.log(`[Echo] Puerto detectado: ${finalPort}`);