import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});

/*
evitar harcodear ip en el build
no esta implementado por que funciona en monolito
pero debe funcionar en cluster

VITE_REVERB_HOST="192.168.1.153"
VITE_REVERB_PORT=8080
para evitar harcodear en el build

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// 1. Detectamos el puerto de la barra de direcciones
const urlPort = window.location.port;

// 2. Definimos el puerto de Reverb:
// - Si la URL tiene puerto (ej. 8080), usamos ese.
// - Si la URL NO tiene puerto (estamos en el 80), pero es el Monolito,
//   forzamos el 8080. Si es el Clúster, el Load Balancer lo manejará.
const reverbPort = urlPort ? parseInt(urlPort) : 8080;

console.log('--- CONFIGURACIÓN REVERB ---');
console.log('Host:', window.location.hostname);
console.log('Puerto asignado al Socket:', reverbPort);

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: window.location.hostname,
    wsPort: reverbPort,
    wssPort: reverbPort,
    forceTLS: window.location.protocol === 'https:',
    enabledTransports: ['ws', 'wss'],
});
*/