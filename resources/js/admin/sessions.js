'use strict';

document.addEventListener('DOMContentLoaded', () => {
    
    // Función de inicialización con reintento
    const initSessionsListener = () => {
        // Verificar si Echo ya cargó (desde app.js)
        if (!window.Echo) {
            // Si no, esperar 500ms y reintentar
            setTimeout(initSessionsListener, 500);
            return;
        }

        console.log('🔌 Monitor de Sesiones: Conectado.');

        // Suscripción al canal privado
        window.Echo.private('admin.sessions')
            .listen('.sessions.updated', (e) => {
                console.log('Cambio en sesiones:', e);

                // 1. Notificación Visual (Toast)
                let variant = 'info';
                if (e.type === 'login') variant = 'success';
                if (e.type === 'kill') variant = 'warning';

                if (typeof KTToast !== 'undefined') {
                    KTToast.show({
                        message: e.message,
                        variant: variant,
                    });
                }

                // 2. Lógica de Recarga (Reload)
                setTimeout(() => {
                    if (e.type === 'login' && e.userId) {
                        // Si es login, agregamos el parámetro highlight para el efecto CSS
                        const url = new URL(window.location.href);
                        url.searchParams.set('highlight', e.userId);
                        window.location.href = url.toString();
                    } else {
                        // Recarga simple para logout/kill
                        window.location.reload();
                    }
                }, 1000);
            });
    };

    // Arrancar
    initSessionsListener();
});