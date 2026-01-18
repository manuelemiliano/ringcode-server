@auth
    <script>
        (function() {
            console.log('🔍 Auth Listener: Script cargado en el DOM.');

            const userId = "{{ auth()->id() }}";
            const channelName = 'user.' + userId;
            const eventName = '.session.terminated'; // El punto inicial es clave si no usas namespace en broadcastAs

            const initAuthListener = () => {
                // 1. Verificar si window.Echo existe (Cargado por Vite/app.js)
                if (!window.Echo) {
                    console.warn('⚠️ Auth Listener: window.Echo no está listo. Reintentando en 500ms...');
                    setTimeout(initAuthListener, 500);
                    return;
                }

                console.log('✅ Auth Listener: Echo detectado via Reverb.');

                try {
                    // 2. Suscripción
                    console.log(`📡 Auth Listener: Suscribiendo a canal privado [${channelName}]...`);
                    
                        window.Echo.private(channelName)
                        .listen(eventName, (e) => {
                            console.warn('🔥 Auth Listener: ¡KILL SWITCH ACTIVADO!', e);
                            window.location.href = '{{ route("administracion.index") }}';
                        })
                        .listen('.user.updated', (e) => {
                            console.log('🔄 Configuración actualizada:', e.message);

                            // Notificación visual (Si usas KTToast)
                            if (typeof KTToast !== 'undefined') {
                                KTToast.show({
                                    message: e.message,
                                    variant: "info",
                                });
                            }

                            // Esperamos 1.5 segundos para que lea el mensaje y recargamos
                            setTimeout(() => {
                                window.location.reload();
                            }, 1500);
                        })
                        .error((error) => {
                            console.error('❌ Auth Listener: Error de suscripción (Posible 403 Forbidden):', error);
                        });
                        

                    console.log('🎧 Auth Listener: Escuchando eventos...');

                } catch (error) {
                    console.error('❌ Auth Listener: Error crítico en ejecución:', error);
                }
            };

            // Iniciar
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initAuthListener);
            } else {
                initAuthListener();
            }
        })();
    </script>
@endauth