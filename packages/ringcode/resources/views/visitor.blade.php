<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>{{ $doorbell->name }} — RingCode</title>
    <style>
        :root {
            --bg: #0f172a;
            --card: #1e293b;
            --border: #334155;
            --text: #f8fafc;
            --muted: #94a3b8;
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --danger: #dc2626;
            --success: #16a34a;
            --warning: #d97706;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(circle at top, #1e293b, var(--bg));
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.4);
        }
        .badge {
            display: inline-block;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .06em;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.2);
            color: #93c5fd;
            margin-bottom: 10px;
        }
        h1 { font-size: 22px; font-weight: 700; margin-bottom: 6px; }
        .subtitle { color: var(--muted); font-size: 14px; margin-bottom: 18px; }
        .alert {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 14px;
            border: 1px solid transparent;
        }
        .alert-warning { background: rgba(217, 119, 6, 0.16); border-color: rgba(217, 119, 6, 0.4); color: #fcd34d; }
        .alert-danger { background: rgba(220, 38, 38, 0.16); border-color: rgba(220, 38, 38, 0.4); color: #fca5a5; }
        .alert-info { background: rgba(37, 99, 235, 0.16); border-color: rgba(37, 99, 235, 0.4); color: #bfdbfe; }
        .hidden { display: none !important; }
        label { display: block; font-size: 13px; font-weight: 600; color: #cbd5e1; margin-bottom: 6px; }
        select {
            width: 100%;
            padding: 12px;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: #0f172a;
            color: var(--text);
            font-size: 15px;
            margin-bottom: 14px;
        }
        .video-stage {
            position: relative;
            width: 100%;
            aspect-ratio: 3 / 4;
            background: #020617;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid var(--border);
            margin-bottom: 14px;
        }
        video#remoteVideo {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        video#localVideo {
            position: absolute;
            right: 12px;
            bottom: 12px;
            width: 104px;
            height: 140px;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid rgba(255, 255, 255, 0.65);
            background: #0f172a;
        }
        .video-stage.preview-only video#localVideo {
            position: static;
            width: 100%;
            height: 100%;
            border: none;
            border-radius: 0;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 14px 18px;
            border: none;
            border-radius: 14px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background .15s ease, opacity .15s ease;
        }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover:not(:disabled) { background: var(--primary-hover); }
        .btn-danger { background: var(--danger); color: #fff; }
        .btn-secondary { background: #334155; color: #f8fafc; }
        .controls { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 10px; }
        .status-text { text-align: center; font-size: 14px; color: #cbd5e1; margin-bottom: 12px; min-height: 20px; }
        .app-banner {
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
            text-align: center;
        }
        .app-banner p { font-size: 12px; color: var(--muted); margin-bottom: 8px; }
    </style>
</head>
<body>
    <main class="card" id="ringcodeApp">
        <span class="badge">{{ $doorbell->type === 'condominium' ? 'Condominio' : 'Timbre Digital' }}</span>
        <h1>{{ $doorbell->name }}</h1>
        <p class="subtitle">
            @if ($geofenceEnabled)
                Presencia verificada por GPS (radio {{ $radiusMeters }} m).
            @else
                Videollamada directa desde tu navegador.
            @endif
        </p>

        <div id="httpsWarning" class="alert alert-warning hidden">
            Se requiere conexión <strong>HTTPS</strong> para que Chrome permita acceso a cámara, micrófono y ubicación GPS.
        </div>

        <div id="errorBox" class="alert alert-danger hidden"></div>

        @if ($isPaused)
            <div class="alert alert-warning" id="pauseView">
                <strong>Timbre en pausa</strong><br>
                <span>{{ $pauseMessage }}</span>
                @if ($pausedUntil)
                    <br><small>Disponible nuevamente después de: {{ $pausedUntil }}</small>
                @endif
            </div>
        @else
            @if ($doorbell->type === 'condominium')
                <div id="unitSelectorWrap">
                    <label for="unitSelect">Selecciona el número interior</label>
                    <select id="unitSelect">
                        <option value="">-- Elegir unidad --</option>
                        @foreach ($units as $unit)
                            <option
                                value="{{ $unit['unit_uuid'] }}"
                                data-paused="{{ $unit['is_paused'] ? '1' : '0' }}"
                                data-pause-message="{{ $unit['pause_message'] ?? '' }}"
                            >
                                {{ $unit['unit_label'] }}@if ($unit['is_paused']) (En pausa)@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div id="unitPauseAlert" class="alert alert-warning hidden"></div>
            @endif

            <div class="video-stage preview-only" id="videoStage">
                <video id="remoteVideo" autoplay playsinline class="hidden"></video>
                <video id="localVideo" autoplay playsinline muted></video>
            </div>
            <canvas id="snapshotCanvas" class="hidden"></canvas>

            <p id="statusText" class="status-text">Presiona el botón para timbrar con video y audio.</p>

            <button id="btnRing" type="button" class="btn btn-primary">
                Timbrar en Chrome
            </button>

            <button id="btnCancel" type="button" class="btn btn-danger hidden">
                Cancelar / Colgar
            </button>

            <div id="inCallControls" class="controls hidden">
                <button id="btnToggleMic" type="button" class="btn btn-secondary">Silenciar Mic</button>
                <button id="btnToggleCam" type="button" class="btn btn-secondary">Apagar Cam</button>
            </div>
        @endif

        @if ($androidAppUrl !== '')
            <div class="app-banner">
                <p>¿Prefieres usar la aplicación móvil de RingCode?</p>
                <a href="{{ $androidAppUrl }}" class="btn btn-secondary" rel="noopener noreferrer">
                    Descargar / Abrir App
                </a>
            </div>
        @endif
    </main>

    @if (! $isPaused)
    <script>
        (() => {
            const CONFIG = {
                qrHash: @json($doorbell->qr_hash),
                type: @json($doorbell->type),
                geofenceEnabled: @json($geofenceEnabled),
                apiBase: @json(url('/api/v1/public')),
                broadcastAuthUrl: @json(url('/broadcasting/auth')),
                reverb: @json($reverbConfig),
                serverVisitorId: @json($visitorDeviceId),
                visitorCookieName: @json($visitorCookieName),
            };

            const els = {
                httpsWarning: document.getElementById('httpsWarning'),
                errorBox: document.getElementById('errorBox'),
                unitSelect: document.getElementById('unitSelect'),
                unitPauseAlert: document.getElementById('unitPauseAlert'),
                videoStage: document.getElementById('videoStage'),
                localVideo: document.getElementById('localVideo'),
                remoteVideo: document.getElementById('remoteVideo'),
                canvas: document.getElementById('snapshotCanvas'),
                statusText: document.getElementById('statusText'),
                btnRing: document.getElementById('btnRing'),
                btnCancel: document.getElementById('btnCancel'),
                inCallControls: document.getElementById('inCallControls'),
                btnToggleMic: document.getElementById('btnToggleMic'),
                btnToggleCam: document.getElementById('btnToggleCam'),
            };

            let localStream = null;
            let peerConnection = null;
            let ws = null;
            let callUuid = null;
            let visitorToken = null;
            let micEnabled = true;
            let camEnabled = true;
            let localOffer = null;
            let localIceCandidates = [];
            let pendingRemoteCandidates = [];
            let residentAnswered = false;
            let remoteAnswerApplied = false;
            let pingTimer = null;
            let offerSendTimer = null;
            let offerRetryTimer = null;
            let offerRetryCount = 0;

            // ── Identificación híbrida persistente (localStorage + Cookie + IndexedDB + Fingerprint) ──
            const VISITOR_STORAGE_KEY = 'ringcode_visitor_device_id';
            const VISITOR_IDB_NAME = 'ringcode_visitor_db';
            const VISITOR_IDB_STORE = 'identity';
            const VISITOR_IDB_KEY = 'visitor_device_id';

            const sanitizeVisitorId = (value) => {
                if (typeof value !== 'string') return null;
                const clean = value.trim();
                return /^[A-Za-z0-9._:-]{6,128}$/.test(clean) ? clean : null;
            };

            const readVisitorCookie = () => {
                try {
                    const nameEq = `${encodeURIComponent(CONFIG.visitorCookieName)}=`;
                    const parts = document.cookie ? document.cookie.split(';') : [];
                    for (const rawPart of parts) {
                        const part = rawPart.trim();
                        if (part.startsWith(nameEq)) {
                            return sanitizeVisitorId(decodeURIComponent(part.slice(nameEq.length)));
                        }
                    }
                } catch (_) {}
                return null;
            };

            const writeVisitorCookie = (id) => {
                try {
                    const secureAttr = window.location.protocol === 'https:' ? '; Secure' : '';
                    document.cookie = `${encodeURIComponent(CONFIG.visitorCookieName)}=${encodeURIComponent(id)}; max-age=31536000; path=/; SameSite=Lax${secureAttr}`;
                } catch (_) {}
            };

            const readLocalStorageId = () => {
                try {
                    return sanitizeVisitorId(window.localStorage.getItem(VISITOR_STORAGE_KEY));
                } catch (_) {
                    return null;
                }
            };

            const writeLocalStorageId = (id) => {
                try {
                    window.localStorage.setItem(VISITOR_STORAGE_KEY, id);
                } catch (_) {}
            };

            const openIdentityDb = () => new Promise((resolve) => {
                if (!window.indexedDB) {
                    resolve(null);
                    return;
                }
                try {
                    const req = window.indexedDB.open(VISITOR_IDB_NAME, 1);
                    req.onupgradeneeded = () => {
                        const db = req.result;
                        if (!db.objectStoreNames.contains(VISITOR_IDB_STORE)) {
                            db.createObjectStore(VISITOR_IDB_STORE);
                        }
                    };
                    req.onsuccess = () => resolve(req.result);
                    req.onerror = () => resolve(null);
                } catch (_) {
                    resolve(null);
                }
            });

            const readIndexedDbId = async () => {
                const db = await openIdentityDb();
                if (!db) return null;
                return new Promise((resolve) => {
                    try {
                        const tx = db.transaction(VISITOR_IDB_STORE, 'readonly');
                        const getReq = tx.objectStore(VISITOR_IDB_STORE).get(VISITOR_IDB_KEY);
                        getReq.onsuccess = () => {
                            db.close();
                            resolve(sanitizeVisitorId(typeof getReq.result === 'string' ? getReq.result : null));
                        };
                        getReq.onerror = () => {
                            db.close();
                            resolve(null);
                        };
                    } catch (_) {
                        db.close();
                        resolve(null);
                    }
                });
            };

            const writeIndexedDbId = async (id) => {
                const db = await openIdentityDb();
                if (!db) return;
                return new Promise((resolve) => {
                    try {
                        const tx = db.transaction(VISITOR_IDB_STORE, 'readwrite');
                        tx.objectStore(VISITOR_IDB_STORE).put(id, VISITOR_IDB_KEY);
                        tx.oncomplete = () => { db.close(); resolve(); };
                        tx.onerror = () => { db.close(); resolve(); };
                    } catch (_) {
                        db.close();
                        resolve();
                    }
                });
            };

            const persistVisitorId = async (id) => {
                const clean = sanitizeVisitorId(id);
                if (!clean) return;
                writeLocalStorageId(clean);
                writeVisitorCookie(clean);
                await writeIndexedDbId(clean);
            };

            const generateFallbackUuid = () => {
                if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                    return window.crypto.randomUUID();
                }
                return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                    const r = Math.floor(Math.random() * 16);
                    const v = c === 'x' ? r : ((r & 0x3) | 0x8);
                    return v.toString(16);
                });
            };

            const resolvePersistentVisitorId = async () => {
                const [idbId, lsId, cookieId] = await Promise.all([
                    readIndexedDbId(),
                    Promise.resolve(readLocalStorageId()),
                    Promise.resolve(readVisitorCookie()),
                ]);
                const chosen = idbId || lsId || cookieId || sanitizeVisitorId(CONFIG.serverVisitorId) || generateFallbackUuid();
                await persistVisitorId(chosen);
                return chosen;
            };

            const computeCanvasSignal = () => {
                try {
                    const c = document.createElement('canvas');
                    c.width = 240;
                    c.height = 60;
                    const ctx = c.getContext('2d');
                    if (!ctx) return 'no-canvas';
                    ctx.textBaseline = 'top';
                    ctx.font = '14px Arial, sans-serif';
                    ctx.fillStyle = '#1d4ed8';
                    ctx.fillRect(10, 8, 120, 24);
                    ctx.fillStyle = '#f8fafc';
                    ctx.fillText('RingCode-FP-2026!', 14, 14);
                    ctx.strokeStyle = '#16a34a';
                    ctx.beginPath();
                    ctx.arc(180, 30, 18, 0, Math.PI * 2);
                    ctx.stroke();
                    return c.toDataURL();
                } catch (_) {
                    return 'canvas-err';
                }
            };

            const computeWebGlSignal = () => {
                try {
                    const c = document.createElement('canvas');
                    const gl = c.getContext('webgl') || c.getContext('experimental-webgl');
                    if (!gl) return 'no-webgl';
                    const ext = gl.getExtension('WEBGL_debug_renderer_info');
                    if (!ext) return String(gl.getParameter(gl.VERSION) || 'webgl');
                    const vendor = gl.getParameter(ext.UNMASKED_VENDOR_WEBGL) || '';
                    const renderer = gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || '';
                    return `${vendor}|${renderer}`;
                } catch (_) {
                    return 'webgl-err';
                }
            };

            const sha256Hex = async (text) => {
                if (window.crypto && window.crypto.subtle && typeof window.TextEncoder !== 'undefined') {
                    try {
                        const bytes = new TextEncoder().encode(text);
                        const digest = await window.crypto.subtle.digest('SHA-256', bytes);
                        return Array.from(new Uint8Array(digest))
                            .map((b) => b.toString(16).padStart(2, '0'))
                            .join('');
                    } catch (_) {}
                }
                // Fallback determinista de 64 hex chars en contextos HTTP no seguros
                let h1 = 0xdeadbeef ^ text.length;
                let h2 = 0x41c6ce57 ^ text.length;
                for (let i = 0; i < text.length; i++) {
                    const ch = text.charCodeAt(i);
                    h1 = Math.imul(h1 ^ ch, 2654435761);
                    h2 = Math.imul(h2 ^ ch, 1597334677);
                }
                h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
                h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);
                const part = (n) => (n >>> 0).toString(16).padStart(8, '0');
                return `${part(h1)}${part(h2)}${part(h1 ^ h2)}${part(h1 + h2)}`;
            };

            const computeBrowserFingerprint = async () => {
                const tz = (() => {
                    try {
                        return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                    } catch (_) {
                        return '';
                    }
                })();
                const platform = (navigator.userAgentData && navigator.userAgentData.platform)
                    ? navigator.userAgentData.platform
                    : (navigator.platform || '');
                const signals = [
                    navigator.userAgent || '',
                    platform,
                    navigator.language || '',
                    Array.isArray(navigator.languages) ? navigator.languages.join(',') : '',
                    tz,
                    String(new Date().getTimezoneOffset()),
                    `${window.screen ? window.screen.width : 0}x${window.screen ? window.screen.height : 0}x${window.screen ? window.screen.colorDepth : 0}`,
                    String(window.devicePixelRatio || 1),
                    String(navigator.hardwareConcurrency || ''),
                    String(navigator.deviceMemory || ''),
                    String(navigator.maxTouchPoints || 0),
                    computeCanvasSignal(),
                    computeWebGlSignal(),
                ].join('||');

                return sha256Hex(signals);
            };

            const visitorIdentityPromise = (async () => {
                const [visitorDeviceId, visitorFingerprint] = await Promise.all([
                    resolvePersistentVisitorId(),
                    computeBrowserFingerprint(),
                ]);
                return { visitorDeviceId, visitorFingerprint };
            })();

            if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                els.httpsWarning.classList.remove('hidden');
            }

            const showError = (msg) => {
                els.errorBox.textContent = msg;
                els.errorBox.classList.remove('hidden');
            };
            const clearError = () => {
                els.errorBox.textContent = '';
                els.errorBox.classList.add('hidden');
            };
            const setStatus = (msg) => {
                els.statusText.textContent = msg;
            };

            if (els.unitSelect) {
                els.unitSelect.addEventListener('change', () => {
                    const opt = els.unitSelect.selectedOptions[0];
                    if (opt && opt.dataset.paused === '1') {
                        els.unitPauseAlert.textContent = opt.dataset.pauseMessage || 'Esta unidad está en pausa.';
                        els.unitPauseAlert.classList.remove('hidden');
                        els.btnRing.disabled = true;
                    } else {
                        els.unitPauseAlert.classList.add('hidden');
                        els.btnRing.disabled = false;
                    }
                });
            }

            const requestLocation = () => new Promise((resolve, reject) => {
                if (!CONFIG.geofenceEnabled) {
                    resolve(null);
                    return;
                }
                if (!navigator.geolocation) {
                    reject(new Error('Tu navegador no soporta geolocalización GPS.'));
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
                    () => reject(new Error('Debes autorizar la ubicación GPS para timbrar en este QR.')),
                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                );
            });

            const captureSnapshotBlob = () => new Promise((resolve) => {
                const video = els.localVideo;
                if (!video.videoWidth || !video.videoHeight) {
                    resolve(null);
                    return;
                }
                els.canvas.width = Math.min(640, video.videoWidth);
                els.canvas.height = Math.round((els.canvas.width / video.videoWidth) * video.videoHeight);
                const ctx = els.canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, els.canvas.width, els.canvas.height);
                els.canvas.toBlob((blob) => resolve(blob), 'image/jpeg', 0.82);
            });

            const sendSignal = async (type, payload) => {
                if (!callUuid || !visitorToken) return;
                await fetch(`${CONFIG.apiBase}/calls/${callUuid}/signal`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Visitor-Token': visitorToken,
                    },
                    body: JSON.stringify({ type, payload }),
                });
            };

            const clearSignalingTimers = () => {
                if (offerSendTimer) {
                    clearTimeout(offerSendTimer);
                    offerSendTimer = null;
                }
                if (offerRetryTimer) {
                    clearInterval(offerRetryTimer);
                    offerRetryTimer = null;
                }
            };

            const publishOfferAndCandidates = async (includeCandidates = true) => {
                if (!peerConnection || remoteAnswerApplied || !localOffer || !callUuid || !visitorToken) {
                    return;
                }
                try {
                    await sendSignal('offer', localOffer);
                    if (includeCandidates) {
                        for (const candidate of localIceCandidates) {
                            await sendSignal('ice-candidate', candidate);
                        }
                    }
                } catch (_) {}
            };

            const scheduleOfferDelivery = (delayMs = 450) => {
                residentAnswered = true;
                if (remoteAnswerApplied) return;
                setStatus('Residente contestó, conectando video...');

                if (offerSendTimer) {
                    clearTimeout(offerSendTimer);
                }
                offerSendTimer = setTimeout(async () => {
                    offerSendTimer = null;
                    await publishOfferAndCandidates(true);
                }, delayMs);

                if (!offerRetryTimer) {
                    offerRetryCount = 0;
                    offerRetryTimer = setInterval(async () => {
                        if (remoteAnswerApplied || !peerConnection || offerRetryCount >= 3) {
                            clearSignalingTimers();
                            return;
                        }
                        offerRetryCount += 1;
                        await publishOfferAndCandidates(false);
                    }, 3000);
                }
            };

            const connectReverbChannel = (uuid, token, onSubscribed) => {
                if (!CONFIG.reverb.key) return;
                const isHttpsPage = window.location.protocol === 'https:';
                const scheme = isHttpsPage ? 'https' : CONFIG.reverb.scheme;
                const port = isHttpsPage && Number(CONFIG.reverb.port) === 80 ? 443 : CONFIG.reverb.port;
                const proto = scheme === 'https' ? 'wss' : 'ws';
                const wsUrl = `${proto}://${CONFIG.reverb.host}:${port}/app/${CONFIG.reverb.key}?protocol=7&client=ringcode-web&version=1.0`;
                const channelName = `private-call.${uuid}`;

                ws = new WebSocket(wsUrl);
                ws.onclose = () => {
                    if (pingTimer) {
                        clearInterval(pingTimer);
                        pingTimer = null;
                    }
                };
                ws.onmessage = async (event) => {
                    const frame = JSON.parse(event.data);
                    if (frame.event === 'pusher:connection_established') {
                        if (pingTimer) clearInterval(pingTimer);
                        pingTimer = setInterval(() => {
                            if (ws && ws.readyState === WebSocket.OPEN) {
                                ws.send(JSON.stringify({ event: 'pusher:ping', data: {} }));
                            }
                        }, 25000);

                        const data = JSON.parse(frame.data);
                        const authRes = await fetch(CONFIG.broadcastAuthUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Visitor-Token': token,
                            },
                            body: JSON.stringify({
                                socket_id: data.socket_id,
                                channel_name: channelName,
                            }),
                        });
                        if (!authRes.ok) {
                            showError('No se pudo autenticar el canal en tiempo real.');
                            return;
                        }
                        const authData = await authRes.json();
                        ws.send(JSON.stringify({
                            event: 'pusher:subscribe',
                            data: { channel: channelName, auth: authData.auth },
                        }));
                    } else if (frame.event === 'pusher_internal:subscription_succeeded') {
                        onSubscribed();
                    } else if (frame.event === 'call.answered') {
                        const msg = frame.data ? JSON.parse(frame.data) : {};
                        scheduleOfferDelivery(msg.resident_channel_ready ? 400 : 750);
                    } else if (frame.event === 'webrtc.answer' && peerConnection) {
                        if (remoteAnswerApplied || peerConnection.signalingState !== 'have-local-offer') {
                            return;
                        }
                        try {
                            const msg = JSON.parse(frame.data);
                            const payload = msg.payload || {};
                            const rawSdp = String(payload.sdp || '')
                                .replace(/\r\n/g, '\n')
                                .replace(/\r/g, '\n')
                                .replace(/\n+$/, '');
                            const normalizedAnswer = {
                                type: String(payload.type || 'answer').toLowerCase(),
                                sdp: rawSdp ? rawSdp.replace(/\n/g, '\r\n') + '\r\n' : '',
                            };
                            await peerConnection.setRemoteDescription(new RTCSessionDescription(normalizedAnswer));
                            remoteAnswerApplied = true;
                            clearSignalingTimers();
                            for (const cand of pendingRemoteCandidates) {
                                try {
                                    await peerConnection.addIceCandidate(new RTCIceCandidate(cand));
                                } catch (_) {}
                            }
                            pendingRemoteCandidates = [];
                            setStatus('Negociando conexión de video...');
                            els.videoStage.classList.remove('preview-only');
                            els.remoteVideo.classList.remove('hidden');
                            els.remoteVideo.play().catch(() => {});
                        } catch (e) {
                            showError(`Error al aplicar respuesta WebRTC: ${e instanceof Error ? e.message : String(e)}`);
                        }
                    } else if (frame.event === 'webrtc.ice-candidate' && peerConnection) {
                        const msg = JSON.parse(frame.data);
                        if (msg.sender === 'resident' && msg.payload) {
                            const p = msg.payload;
                            const normalizedCand = {
                                candidate: String(p.candidate ?? p.sdp ?? ''),
                                sdpMid: p.sdpMid ?? p.sdp_mid ?? null,
                                sdpMLineIndex: p.sdpMLineIndex ?? p.sdp_mline_index ?? null,
                            };
                            if (!normalizedCand.candidate) {
                                return;
                            }
                            if (!remoteAnswerApplied) {
                                pendingRemoteCandidates.push(normalizedCand);
                            } else {
                                try {
                                    await peerConnection.addIceCandidate(new RTCIceCandidate(normalizedCand));
                                } catch (_) {}
                            }
                        }
                    } else if (frame.event === 'call.ended') {
                        cleanup('La llamada ha finalizado.');
                    }
                };
            };

            const cleanup = (message = 'Llamada finalizada.') => {
                clearSignalingTimers();
                if (pingTimer) {
                    clearInterval(pingTimer);
                    pingTimer = null;
                }
                if (peerConnection) {
                    peerConnection.close();
                    peerConnection = null;
                }
                if (ws) {
                    ws.close();
                    ws = null;
                }
                if (localStream) {
                    localStream.getTracks().forEach((t) => t.stop());
                    localStream = null;
                }
                callUuid = null;
                visitorToken = null;
                localOffer = null;
                localIceCandidates = [];
                pendingRemoteCandidates = [];
                residentAnswered = false;
                remoteAnswerApplied = false;
                offerRetryCount = 0;
                els.localVideo.srcObject = null;
                els.remoteVideo.srcObject = null;
                els.remoteVideo.classList.add('hidden');
                els.videoStage.classList.add('preview-only');
                els.btnRing.classList.remove('hidden');
                els.btnRing.disabled = false;
                els.btnCancel.classList.add('hidden');
                els.inCallControls.classList.add('hidden');
                setStatus(message);
            };

            els.btnRing.addEventListener('click', async () => {
                clearError();
                if (CONFIG.type === 'condominium' && (!els.unitSelect || !els.unitSelect.value)) {
                    showError('Selecciona primero el número interior.');
                    return;
                }

                els.btnRing.disabled = true;
                try {
                    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                        throw new Error('Chrome bloqueó cámara y micrófono porque la conexión no es segura (HTTPS). Abre este enlace usando https://.');
                    }

                    setStatus('Solicitando cámara, micrófono y ubicación...');
                    const [coords, stream] = await Promise.all([
                        requestLocation(),
                        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: true }),
                    ]);

                    localStream = stream;
                    els.localVideo.srcObject = stream;
                    await els.localVideo.play();

                    // Pequeña espera para capturar un fotograma limpio en canvas
                    await new Promise((r) => setTimeout(r, 250));
                    const snapshotBlob = await captureSnapshotBlob();

                    setStatus('Timbrando al residente...');
                    const visitorIdentity = await visitorIdentityPromise;
                    const formData = new FormData();
                    formData.append('qr_hash', CONFIG.qrHash);
                    if (visitorIdentity.visitorDeviceId) {
                        formData.append('visitor_device_id', visitorIdentity.visitorDeviceId);
                    }
                    if (visitorIdentity.visitorFingerprint) {
                        formData.append('visitor_fingerprint', visitorIdentity.visitorFingerprint);
                    }
                    if (els.unitSelect && els.unitSelect.value) {
                        formData.append('unit_uuid', els.unitSelect.value);
                    }
                    if (coords) {
                        formData.append('lat', String(coords.lat));
                        formData.append('lng', String(coords.lng));
                    }
                    if (snapshotBlob) {
                        formData.append('snapshot', snapshotBlob, 'visitor.jpg');
                    }

                    const reqHeaders = { 'Accept': 'application/json' };
                    if (visitorIdentity.visitorDeviceId) {
                        reqHeaders['X-Visitor-Device-Id'] = visitorIdentity.visitorDeviceId;
                    }
                    if (visitorIdentity.visitorFingerprint) {
                        reqHeaders['X-Visitor-Fingerprint'] = visitorIdentity.visitorFingerprint;
                    }

                    const res = await fetch(`${CONFIG.apiBase}/calls/initiate`, {
                        method: 'POST',
                        headers: reqHeaders,
                        body: formData,
                    });

                    const json = await res.json();
                    if (json && typeof json.visitor_device_id === 'string') {
                        persistVisitorId(json.visitor_device_id);
                    }
                    if (!res.ok) {
                        cleanup('No se pudo iniciar la llamada.');
                        showError(json.message || 'Error al iniciar la llamada.');
                        return;
                    }

                    callUuid = json.call_uuid;
                    visitorToken = json.visitor_token;
                    els.btnRing.classList.add('hidden');
                    els.btnCancel.classList.remove('hidden');
                    els.inCallControls.classList.remove('hidden');

                    peerConnection = new RTCPeerConnection({ iceServers: json.ice_servers || [] });
                    localStream.getTracks().forEach((track) => peerConnection.addTrack(track, localStream));

                    peerConnection.ontrack = (evt) => {
                        els.remoteVideo.srcObject = evt.streams[0];
                        els.remoteVideo.classList.remove('hidden');
                        els.videoStage.classList.remove('preview-only');
                        els.remoteVideo.play().catch(() => {});
                    };

                    peerConnection.oniceconnectionstatechange = () => {
                        if (!peerConnection) return;
                        if (peerConnection.iceConnectionState === 'connected' || peerConnection.iceConnectionState === 'completed') {
                            setStatus('Conectado con el residente.');
                        } else if (peerConnection.iceConnectionState === 'failed') {
                            showError('No se pudo establecer la conexión de video (ICE). Verifica que ambos dispositivos tengan conectividad.');
                        }
                    };

                    peerConnection.onicecandidate = (evt) => {
                        if (evt.candidate) {
                            const cand = evt.candidate.toJSON();
                            localIceCandidates.push(cand);
                            if (residentAnswered) {
                                sendSignal('ice-candidate', cand);
                            }
                        }
                    };

                    connectReverbChannel(callUuid, visitorToken, async () => {
                        const offer = await peerConnection.createOffer();
                        await peerConnection.setLocalDescription(offer);
                        localOffer = { type: offer.type, sdp: offer.sdp };
                        setStatus('Esperando que el residente conteste...');
                        if (residentAnswered) {
                            scheduleOfferDelivery(300);
                        }
                    });
                } catch (err) {
                    cleanup('No se pudo iniciar la llamada.');
                    showError(err instanceof Error ? err.message : 'Error inesperado.');
                }
            });

            els.btnCancel.addEventListener('click', async () => {
                if (callUuid && visitorToken) {
                    try {
                        await fetch(`${CONFIG.apiBase}/calls/${callUuid}/cancel`, {
                            method: 'POST',
                            headers: { 'X-Visitor-Token': visitorToken },
                        });
                    } catch (_) {}
                }
                cleanup('Llamada cancelada.');
            });

            els.btnToggleMic.addEventListener('click', () => {
                if (!localStream) return;
                micEnabled = !micEnabled;
                localStream.getAudioTracks().forEach((t) => { t.enabled = micEnabled; });
                els.btnToggleMic.textContent = micEnabled ? 'Silenciar Mic' : 'Activar Mic';
            });

            els.btnToggleCam.addEventListener('click', () => {
                if (!localStream) return;
                camEnabled = !camEnabled;
                localStream.getVideoTracks().forEach((t) => { t.enabled = camEnabled; });
                els.btnToggleCam.textContent = camEnabled ? 'Apagar Cam' : 'Activar Cam';
            });
        })();
    </script>
    @endif
</body>
</html>
