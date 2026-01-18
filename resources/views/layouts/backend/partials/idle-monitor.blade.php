<!-- VARIABLES DE CONFIGURACIÓN DESDE PHP -->
@php
    // Obtenemos configuración (en minutos y segundos)
    $idleTimeMinutes = \App\Models\ConfiguracionSistema::getValor('security_idle_timeout', 15);
    $warningSeconds = \App\Models\ConfiguracionSistema::getValor('security_idle_warning', 60);
    
    // Convertimos todo a milisegundos para JS
    $idleTimeMs = $idleTimeMinutes * 60 * 1000; 
    $warningTimeMs = $warningSeconds * 1000;
@endphp





  <div class="kt-modal kt-modal-center" data-kt-modal="true" id="idle_warning_modal">
    <div class="kt-modal-content max-w-[500px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Su sesión se bloqueará</h3>
            <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body">
            <div class="rounded-lg w-full grow h-[200px]">
                <div class="sm:flex sm:items-start">
                    <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-yellow-100 sm:mx-0 sm:h-10 sm:w-10">
                        <svg class="h-16 w-16 text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <p class="text-sm text-gray-500">
                        Tu sesión está a punto de bloquearse por seguridad debido a la falta de actividad.
                    </p><br><br>


                    <!-- Barra de Progreso -->
                    <div class="flex flex-col gap-3.5 grow">
                        <div class="text-sm text-secondary-foreground">
                            Bloqueo en:
                            <span id="idle_countdown" class="text-sm font-medium text-mono">
                                {{ $warningSeconds }}
                            </span>
                            segundos.
                        </div>
                        <div class="kt-progress kt-progress-primary max-w-2xl w-full">
                            <div id="idle_progress_bar" class="kt-progress-indicator" style="width: 100%">
                            </div>
                        </div>
                    </div>


                </div>
            </div>
        </div>

      <div class="kt-modal-body">
        <div class="rounded-lg bg-muted w-full grow h-[200px]"></div>
      </div>
       <div class="kt-modal-footer">
        <div></div>
        <div class="flex gap-4">
          <button id="btn_stay_active" class="kt-btn" data-kt-modal-dismiss="#idle_warning_modal">
            Mantener Sesión Activa
        </button>
        </div>
       </div>
    </div>
  </div>

<script>
    (function() {
        // CONFIGURACIÓN
        const IDLE_TIMEOUT = {{ $idleTimeMs }}; // Tiempo para mostrar advertencia
        const WARNING_DURATION = {{ $warningTimeMs }}; // Tiempo de la cuenta regresiva
        
        let idleTimer;
        let warningTimer;
        let countdownInterval;
        let isWarningShown = false;

        // Elementos DOM
        const modal = document.getElementById('idle_warning_modal');
        const progressBar = document.getElementById('idle_progress_bar');
        const countdownText = document.getElementById('idle_countdown');
        const btnStay = document.getElementById('btn_stay_active');

        // 1. INICIAR EL MONITOR DE INACTIVIDAD
        function startIdleTimer() {
            clearTimeout(idleTimer);
            // Solo reiniciamos si NO estamos mostrando la advertencia
            // Si el modal ya salió, ignoramos el mouse (el usuario debe dar clic en el botón forzosamente)
            if (!isWarningShown) {
                idleTimer = setTimeout(showWarning, IDLE_TIMEOUT);
            }
        }

        // 2. MOSTRAR ADVERTENCIA
        function showWarning() {
            isWarningShown = true;
            const modalw = KTModal.getInstance(modal);
		    modalw?.show();
            
            // Iniciar cuenta regresiva visual
            let timeLeft = WARNING_DURATION;
            let totalTime = WARNING_DURATION;
            
            // Actualizar barra y texto cada segundo
            countdownInterval = setInterval(() => {
                timeLeft -= 1000;
                
                // Cálculo de porcentaje
                let percent = (timeLeft / totalTime) * 100;
                progressBar.style.width = percent + '%';
                countdownText.innerText = Math.ceil(timeLeft / 1000);

                if (timeLeft <= 0) {
                    lockSystem();
                }
            }, 1000);
        }

        // 3. BLOQUEAR SISTEMA (AJAX + REDIRECT)
        function lockSystem() {
            clearInterval(countdownInterval);
            
            // Enviar petición al backend para marcar sesión como bloqueada
            fetch('{{ route("api.system.lock") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ current_url: window.location.href })
            }).then(() => {
                // Redirigir a la pantalla de bloqueo
                window.location.href = "{{ route('system.lock.show') }}";
            });
        }

        // 4. RESETEAR (Usuario dio clic en "Mantener Activa")
        btnStay.addEventListener('click', function() {
            isWarningShown = false;
            modal.classList.add('hidden');
            clearInterval(countdownInterval);
            
            // Reiniciamos barra visual
            progressBar.style.width = '100%';
            countdownText.innerText = {{ $warningSeconds }};
            
            startIdleTimer(); // Reiniciar reloj principal
        });

        // 5. DETECTAR ACTIVIDAD (Mouse, Teclado, Touch)
        // Estos eventos reinician el contador de los 15 minutos, 
        // pero NO cierran el modal si ya se abrió.
        ['mousemove', 'mousedown', 'keypress', 'touchmove', 'scroll', 'visibilitychange', 'focus'].forEach(evt => {
            document.addEventListener(evt, () => {
                // Throttling simple: Solo reinicia si no está el modal abierto
                if (!isWarningShown) startIdleTimer();
            });
        });

        // Arranque inicial
        startIdleTimer();
    })();
</script>