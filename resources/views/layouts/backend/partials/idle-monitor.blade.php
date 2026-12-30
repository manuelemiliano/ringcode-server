<!-- VARIABLES DE CONFIGURACIÓN DESDE PHP -->
@auth
@php
    $idleTimeoutSeconds = \App\Http\Middleware\CheckSessionLock::getIdleTimeoutSeconds();
    $warningSeconds = \App\Http\Middleware\CheckSessionLock::getWarningDurationSeconds();

    // Convertimos todo a milisegundos para JS
    $idleTimeMs = $idleTimeoutSeconds * 1000;
    $warningTimeMs = $warningSeconds * 1000;
    $idleUserId = auth()->id();
@endphp

@if ($idleTimeoutSeconds > 0)
  <div
    class="kt-modal kt-modal-center"
    data-kt-modal="true"
    data-kt-modal-backdrop-static="true"
    data-kt-modal-keyboard="false"
    data-kt-modal-persistent="true"
    id="idle_warning_modal"
  >
    <div class="kt-modal-content max-w-[500px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Su sesión se bloqueará</h3>
        </div>
        <div class="kt-modal-body">
            <div class="rounded-lg w-full grow">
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
                    </p><br>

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
                        <p id="idle_status_message" class="text-xs text-red-600 hidden"></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="kt-modal-footer">
            <div></div>
            <div class="flex gap-4">
                <button type="button" id="btn_stay_active" class="kt-btn">
                    Mantener Sesión Activa
                </button>
            </div>
        </div>
    </div>
  </div>

<script>
    (function() {
        'use strict';

        // CONFIGURACIÓN (en milisegundos, sincronizada con CheckSessionLock)
        const IDLE_TIMEOUT = {{ $idleTimeMs }};
        const WARNING_DURATION = {{ $warningTimeMs }};
        const LOCK_API_URL = "{{ route('api.system.lock') }}";
        const KEEP_ALIVE_URL = "{{ route('api.system.keep_alive') }}";
        const LOCK_SHOW_URL = "{{ route('system.lock.show') }}";
        const WORKER_URL = "{{ asset('assets/js/idle-worker.js') }}";
        const FALLBACK_CSRF_TOKEN = "{{ csrf_token() }}";

        // Sincronización multi-pestaña por usuario
        const STORAGE_ACTIVITY_KEY = "idle_monitor_last_activity_{{ $idleUserId }}";
        const STORAGE_LOCKED_KEY = "idle_monitor_locked_{{ $idleUserId }}";
        const STORAGE_WRITE_THROTTLE_MS = 1000;

        // Control de sincronización keep-alive hacia servidor SOLO cuando hay actividad real
        const SYNC_THROTTLE_MS = Math.min(30000, Math.max(5000, Math.floor(IDLE_TIMEOUT / 4)));
        const SYNC_DEBOUNCE_MS = Math.min(5000, Math.max(1000, Math.floor(SYNC_THROTTLE_MS / 3)));

        // Elementos DOM
        const modal = document.getElementById('idle_warning_modal');
        const progressBar = document.getElementById('idle_progress_bar');
        const countdownText = document.getElementById('idle_countdown');
        const btnStay = document.getElementById('btn_stay_active');
        const statusMessage = document.getElementById('idle_status_message');

        if (!modal || !progressBar || !countdownText || !btnStay) {
            return;
        }

        // Estado basado en timestamps absolutos (independiente de throttling del navegador)
        const pageBootAt = Date.now();
        let lastActivityAt = pageBootAt;
        let lastServerSyncAt = pageBootAt;
        let lastStorageWriteAt = 0;
        let hasUnsyncedActivity = false;
        let isWarningShown = false;
        let isLocking = false;
        let isKeepAliveInFlight = false;
        let syncDebounceTimer = null;
        let fallbackInterval = null;
        let lockRetryTimer = null;
        let worker = null;

        function getCsrfToken() {
            const meta = document.querySelector('meta[name="csrf-token"]');
            return (meta && meta.getAttribute('content')) || FALLBACK_CSRF_TOKEN;
        }

        function safeStorageSet(key, value) {
            try {
                window.localStorage.setItem(key, String(value));
            } catch (e) {
                // Ignorar en navegación privada o almacenamiento restringido
            }
        }

        function safeStorageRemove(key) {
            try {
                window.localStorage.removeItem(key);
            } catch (e) {
                // Ignorar
            }
        }

        function setStatusMessage(text) {
            if (!statusMessage) return;
            if (text) {
                statusMessage.innerText = text;
                statusMessage.classList.remove('hidden');
            } else {
                statusMessage.innerText = '';
                statusMessage.classList.add('hidden');
            }
        }

        function getModalInstance() {
            if (typeof KTModal === 'undefined') {
                return null;
            }
            return KTModal.getInstance(modal) || KTModal.getOrCreateInstance?.(modal) || null;
        }

        function showWarningModal() {
            isWarningShown = true;
            const instance = getModalInstance();
            if (instance && typeof instance.show === 'function') {
                instance.show();
            } else {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        }

        function hideWarningModal() {
            isWarningShown = false;
            setStatusMessage('');
            btnStay.disabled = false;
            btnStay.classList.remove('hidden');

            const instance = getModalInstance();
            if (instance && typeof instance.hide === 'function') {
                instance.hide();
            } else {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }

            progressBar.style.width = '100%';
            countdownText.innerText = String(Math.ceil(WARNING_DURATION / 1000));
        }

        function clearSyncDebounce() {
            if (syncDebounceTimer !== null) {
                clearTimeout(syncDebounceTimer);
                syncDebounceTimer = null;
            }
        }

        function stopTickers() {
            clearSyncDebounce();
            if (worker) {
                try {
                    worker.postMessage({ type: 'stop' });
                    worker.terminate();
                } catch (e) {
                    // Ignorar
                }
                worker = null;
            }
            if (fallbackInterval !== null) {
                clearInterval(fallbackInterval);
                fallbackInterval = null;
            }
        }

        function startFallbackInterval() {
            if (fallbackInterval !== null || isLocking) {
                return;
            }
            fallbackInterval = setInterval(() => {
                evaluateIdleState(Date.now());
            }, 500);
        }

        function startTicker() {
            if (typeof Worker !== 'undefined') {
                try {
                    worker = new Worker(WORKER_URL);
                    worker.onmessage = function () {
                        evaluateIdleState(Date.now());
                    };
                    worker.onerror = function () {
                        if (worker) {
                            try {
                                worker.terminate();
                            } catch (e) {
                                // Ignorar
                            }
                            worker = null;
                        }
                        startFallbackInterval();
                    };
                    worker.postMessage({ type: 'start', intervalMs: 500 });
                    return;
                } catch (e) {
                    worker = null;
                }
            }
            startFallbackInterval();
        }

        // 1. EVALUACIÓN CENTRAL POR RELOJ REAL (Date.now)
        function evaluateIdleState(now) {
            if (isLocking) {
                return;
            }

            const warningAt = lastActivityAt + IDLE_TIMEOUT;
            const lockAt = warningAt + WARNING_DURATION;

            // A. Tiempo agotado: bloquear de inmediato (sin dar oportunidad de clic)
            if (now >= lockAt) {
                lockSystem();
                return;
            }

            // B. Dentro de la ventana de advertencia: actualizar cuenta regresiva real
            if (now >= warningAt) {
                clearSyncDebounce();
                hasUnsyncedActivity = false;

                const remainingMs = Math.max(0, lockAt - now);
                const remainingSec = Math.ceil(remainingMs / 1000);
                const percent = WARNING_DURATION > 0
                    ? Math.max(0, Math.min(100, (remainingMs / WARNING_DURATION) * 100))
                    : 0;

                progressBar.style.width = percent + '%';
                countdownText.innerText = String(remainingSec);

                if (!isWarningShown) {
                    showWarningModal();
                }
                return;
            }

            // C. Sesión activa (por ejemplo, renovada desde otra pestaña)
            if (isWarningShown) {
                hideWarningModal();
            }
        }

        // 2. BLOQUEAR SISTEMA EN SERVIDOR + REDIRECCIÓN SEGURA
        function lockSystem() {
            if (isLocking) {
                return;
            }

            isLocking = true;
            stopTickers();

            // Ocultar/deshabilitar control y cubrir pantalla inmediatamente
            progressBar.style.width = '0%';
            countdownText.innerText = '0';
            btnStay.disabled = true;
            btnStay.classList.add('hidden');
            setStatusMessage('Sesión bloqueada por inactividad. Redirigiendo...');
            if (!isWarningShown) {
                showWarningModal();
            }

            // Notificar a otras pestañas abiertas
            safeStorageSet(STORAGE_LOCKED_KEY, Date.now());

            executeLockRequest();
        }

        function executeLockRequest() {
            if (lockRetryTimer !== null) {
                clearTimeout(lockRetryTimer);
                lockRetryTimer = null;
            }

            fetch(LOCK_API_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken()
                },
                body: JSON.stringify({ current_url: window.location.href }),
                keepalive: true
            })
            .then(async (response) => {
                if (response.ok || response.status === 423) {
                    let targetUrl = LOCK_SHOW_URL;
                    try {
                        const data = await response.json();
                        if (data && typeof data.redirect === 'string' && data.redirect.length > 0) {
                            targetUrl = data.redirect;
                        }
                    } catch (e) {
                        // Usar fallback LOCK_SHOW_URL
                    }
                    window.location.replace(targetUrl);
                    return;
                }

                // 401/419/5xx: recargar para que CheckSessionLock o Auth redirijan en servidor
                window.location.reload();
            })
            .catch(() => {
                // Sin red: mantener la pantalla bloqueada y reintentar automáticamente
                setStatusMessage('Sin conexión. La sesión permanece bloqueada; reintentando...');
                lockRetryTimer = setTimeout(executeLockRequest, 5000);
            });
        }

        // 3. SINCRONIZACIÓN KEEP-ALIVE CON SERVIDOR
        function syncKeepAlive(fromUserButton) {
            if (isLocking || isKeepAliveInFlight) {
                return;
            }

            const now = Date.now();
            if (!fromUserButton && (isWarningShown || now >= lastActivityAt + IDLE_TIMEOUT)) {
                return;
            }

            isKeepAliveInFlight = true;
            if (fromUserButton) {
                btnStay.disabled = true;
                setStatusMessage('');
            }

            fetch(KEEP_ALIVE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken()
                },
                body: JSON.stringify({ current_url: window.location.href })
            })
            .then(async (response) => {
                if (response.ok) {
                    const syncedAt = Date.now();
                    lastServerSyncAt = syncedAt;
                    hasUnsyncedActivity = false;

                    if (fromUserButton) {
                        lastActivityAt = syncedAt;
                        safeStorageSet(STORAGE_ACTIVITY_KEY, syncedAt);
                        hideWarningModal();
                    }
                    return;
                }

                if (response.status === 423) {
                    // El servidor ya marcó la sesión como expirada/bloqueada
                    let redirectUrl = LOCK_SHOW_URL;
                    try {
                        const data = await response.json();
                        if (data && typeof data.redirect === 'string' && data.redirect.length > 0) {
                            redirectUrl = data.redirect;
                        }
                    } catch (e) {
                        // Usar fallback
                    }
                    isLocking = true;
                    stopTickers();
                    safeStorageSet(STORAGE_LOCKED_KEY, Date.now());
                    window.location.replace(redirectUrl);
                    return;
                }

                if (response.status === 401 || response.status === 419) {
                    window.location.reload();
                    return;
                }

                if (fromUserButton) {
                    btnStay.disabled = false;
                    setStatusMessage('No se pudo validar la sesión. Intenta nuevamente.');
                    evaluateIdleState(Date.now());
                }
            })
            .catch(() => {
                if (fromUserButton) {
                    btnStay.disabled = false;
                    setStatusMessage('Error de conexión al renovar la sesión.');
                    evaluateIdleState(Date.now());
                }
            })
            .finally(() => {
                isKeepAliveInFlight = false;
            });
        }

        // 4. ACTIVIDAD FÍSICA REAL DEL USUARIO
        function handleUserActivity() {
            if (isLocking) {
                return;
            }

            const now = Date.now();

            // CRÍTICO: Evaluar primero antes de reiniciar, para impedir que un movimiento
            // tras regresar a una pestaña congelada reinicie una sesión ya vencida.
            if (now >= lastActivityAt + IDLE_TIMEOUT) {
                evaluateIdleState(now);
                return;
            }

            if (isWarningShown) {
                return;
            }

            lastActivityAt = now;
            hasUnsyncedActivity = true;

            if ((now - lastStorageWriteAt) >= STORAGE_WRITE_THROTTLE_MS) {
                lastStorageWriteAt = now;
                safeStorageSet(STORAGE_ACTIVITY_KEY, now);
            }

            if ((now - lastServerSyncAt) >= SYNC_THROTTLE_MS) {
                clearSyncDebounce();
                syncKeepAlive(false);
            } else {
                clearSyncDebounce();
                syncDebounceTimer = setTimeout(() => {
                    syncDebounceTimer = null;
                    if (!isLocking && !isWarningShown && hasUnsyncedActivity && Date.now() < lastActivityAt + IDLE_TIMEOUT) {
                        syncKeepAlive(false);
                    }
                }, SYNC_DEBOUNCE_MS);
            }
        }

        // Botón "Mantener Sesión Activa": valida obligatoriamente contra servidor
        btnStay.addEventListener('click', function() {
            const now = Date.now();
            if (isLocking || isKeepAliveInFlight) {
                return;
            }

            if (now >= lastActivityAt + IDLE_TIMEOUT + WARNING_DURATION) {
                lockSystem();
                return;
            }

            syncKeepAlive(true);
        });

        // Solo actividad física real reinicia el temporizador (NO visibilitychange ni focus)
        ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'wheel'].forEach((evt) => {
            document.addEventListener(evt, handleUserActivity, { passive: true });
        });

        // Al perder/recuperar foco o visibilidad, evaluar inmediatamente el tiempo real transcurrido
        document.addEventListener('visibilitychange', () => {
            evaluateIdleState(Date.now());
        });
        window.addEventListener('focus', () => {
            evaluateIdleState(Date.now());
        });
        window.addEventListener('pageshow', () => {
            evaluateIdleState(Date.now());
        });
        window.addEventListener('online', () => {
            if (isLocking) {
                executeLockRequest();
            } else {
                evaluateIdleState(Date.now());
            }
        });

        // Sincronización entre múltiples pestañas abiertas
        window.addEventListener('storage', (event) => {
            if (event.key === STORAGE_LOCKED_KEY && event.newValue) {
                const lockedAt = Number(event.newValue);
                if (Number.isFinite(lockedAt) && lockedAt >= pageBootAt && !isLocking) {
                    isLocking = true;
                    stopTickers();
                    window.location.replace(LOCK_SHOW_URL);
                }
                return;
            }

            if (event.key === STORAGE_ACTIVITY_KEY && event.newValue && !isLocking) {
                const remoteTs = Number(event.newValue);
                if (Number.isFinite(remoteTs) && remoteTs > lastActivityAt) {
                    lastActivityAt = remoteTs;
                    evaluateIdleState(Date.now());
                }
            }
        });

        window.addEventListener('beforeunload', stopTickers);

        // Inicialización: esta página cargó tras pasar CheckSessionLock en servidor
        safeStorageRemove(STORAGE_LOCKED_KEY);
        safeStorageSet(STORAGE_ACTIVITY_KEY, lastActivityAt);
        startTicker();
    })();
</script>
@endif
@endauth