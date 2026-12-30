import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// 1. Intentamos leer la variable de Vite
const envPort = import.meta.env.VITE_REVERB_PORT;

// 2. Lógica de Autodetección:
// Si la página está en HTTPS y VITE_REVERB_PORT quedó en 80 (modo híbrido),
// promovemos automáticamente al puerto 443 para evitar Mixed Content en WSS.
const isHttps = window.location.protocol === 'https:';
const currentPort = window.location.port || (isHttps ? 443 : 80);
const finalPort = (isHttps && String(envPort) === '80') ? 443 : (envPort || currentPort);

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