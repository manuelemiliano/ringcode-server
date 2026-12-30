'use strict';

/**
 * Web Worker del mismo origen (compatible con CSP default-src/script-src 'self')
 * para emitir pulsos constantes de verificación de inactividad incluso cuando la
 * pestaña del navegador está en segundo plano o sin foco.
 */
let timerId = null;

self.onmessage = function (event) {
    const data = event && event.data ? event.data : {};

    if (data.type === 'start') {
        if (timerId !== null) {
            clearInterval(timerId);
        }

        const intervalMs = typeof data.intervalMs === 'number' && data.intervalMs >= 250
            ? data.intervalMs
            : 500;

        timerId = setInterval(function () {
            self.postMessage({
                type: 'tick',
                now: Date.now(),
            });
        }, intervalMs);
    } else if (data.type === 'stop') {
        if (timerId !== null) {
            clearInterval(timerId);
            timerId = null;
        }
    }
};
