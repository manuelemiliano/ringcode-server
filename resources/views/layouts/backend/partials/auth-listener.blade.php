@auth
    <form id="kill-switch-logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
        @csrf
        <input type="hidden" name="type" value="local">
        <input type="hidden" name="reason" value="session_terminated">
    </form>

    <script>
        (function() {
            console.log('🔍 Auth Listener: Script cargado en el DOM.');

            const channelName = @json(\App\Events\UserSessionTerminated::channelName(auth()->id()));
            const currentSsoSessionId = @json(session('sso_session_id'));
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
                            const targetSsoSessionId = e && e.ssoSessionId !== undefined && e.ssoSessionId !== null
                                ? Number(e.ssoSessionId)
                                : null;

                            if (targetSsoSessionId !== null) {
                                if (currentSsoSessionId === null || Number(currentSsoSessionId) !== targetSsoSessionId) {
                                    console.info('ℹ️ Auth Listener: Evento .session.terminated ignorado (corresponde a otra sesión SSO).', {
                                        currentSsoSessionId,
                                        targetSsoSessionId,
                                        jti: e ? e.jti : null,
                                    });
                                    return;
                                }
                            }

                            console.warn('🔥 Auth Listener: ¡KILL SWITCH ACTIVADO!', e);
                            const killSwitchForm = document.getElementById('kill-switch-logout-form');
                            if (killSwitchForm) {
                                killSwitchForm.submit();
                                return;
                            }

                            const fallbackForm = document.getElementById('logout-form');
                            if (fallbackForm) {
                                let typeInput = fallbackForm.querySelector('input[name="type"]');
                                if (!typeInput) {
                                    typeInput = document.createElement('input');
                                    typeInput.type = 'hidden';
                                    typeInput.name = 'type';
                                    fallbackForm.appendChild(typeInput);
                                }
                                typeInput.value = 'local';
                                fallbackForm.submit();
                            }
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