@php
    $tieneGuardados = $certificadosGuardados->isNotEmpty();
@endphp

<div
    id="{{ $modalId }}"
    data-firma-modal="true"
    data-endpoint="{{ $resolvedEndpoint }}"
    data-preview-endpoint="{{ $resolvedPreviewEndpoint }}"
    data-contexto="{{ $contexto }}"
    data-firmable-type="{{ $firmableType ?? '' }}"
    data-firmable-id="{{ $firmableId ?? '' }}"
    data-cadena-original="{{ $cadenaOriginal ?? '' }}"
    data-modo-inicial="{{ $resolvedModo }}"
    data-algoritmo="{{ $defaultAlgorithm }}"
    data-callback-evento="{{ $callbackEventoJs ?? '' }}"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $modalId }}-titulo"
>
    <div class="w-full max-w-2xl rounded-xl border border-border bg-background text-foreground shadow-2xl overflow-hidden">
        {{-- Header --}}
        <div class="flex items-center justify-between border-b border-border px-6 py-4 bg-muted/30">
            <div class="flex items-center gap-3">
                <span class="inline-flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <i class="ki-filled ki-shield-tick text-lg"></i>
                </span>
                <div>
                    <h3 id="{{ $modalId }}-titulo" class="text-base font-semibold text-mono">
                        {{ $titulo }}
                    </h3>
                    <p class="text-xs text-muted-foreground">
                        Contexto: <span class="font-medium text-foreground" data-firma-contexto-label>{{ $contexto }}</span>
                    </p>
                </div>
            </div>
            <button
                type="button"
                data-firma-close
                class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost"
                aria-label="Cerrar modal de firma"
            >
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>

        {{-- Body --}}
        <form data-firma-form class="p-6 space-y-5 max-h-[80vh] overflow-y-auto" novalidate>
            @csrf

            @if ($hashPreview)
                <div class="rounded-lg border border-border bg-muted/40 p-3 text-xs">
                    <span class="font-semibold text-muted-foreground block mb-1">Resumen / Hash del documento (SHA-256):</span>
                    <code class="break-all font-mono text-foreground" data-firma-hash-preview>{{ $hashPreview }}</code>
                </div>
            @else
                <div class="hidden rounded-lg border border-border bg-muted/40 p-3 text-xs" data-firma-hash-container>
                    <span class="font-semibold text-muted-foreground block mb-1">Resumen / Hash del documento:</span>
                    <code class="break-all font-mono text-foreground" data-firma-hash-preview></code>
                </div>
            @endif

            {{-- Selector de modo (servidor vs cliente zero-knowledge) --}}
            @if ($allowServerSide && $allowClientSide)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 bg-muted/20">
                    <span class="text-xs font-medium text-muted-foreground">Modo de operación criptográfica:</span>
                    <div class="flex items-center gap-4 text-xs">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="modo_firma_ui" value="servidor" @checked($resolvedModo === 'servidor') class="accent-primary">
                            <span>Firma en servidor (efímera)</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="modo_firma_ui" value="cliente" @checked($resolvedModo === 'cliente') class="accent-primary">
                            <span>Zero-Knowledge (WebCrypto en navegador)</span>
                        </label>
                    </div>
                </div>
            @endif

            {{-- Origen del certificado público (.cer) --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <label class="text-sm font-semibold text-mono">1. Certificado público (.cer)</label>
                    @if ($tieneGuardados)
                        <button type="button" data-firma-toggle-upload class="text-xs font-medium text-primary hover:underline">
                            Usar otro archivo .cer al vuelo
                        </button>
                    @endif
                </div>

                @if ($tieneGuardados)
                    <div data-firma-saved-section class="space-y-2">
                        <select name="certificado_usuario_uuid" class="kt-input w-full text-sm">
                            @foreach ($certificadosGuardados as $cert)
                                @php
                                    $vigencia = $cert->estadoVigencia($alertaDias);
                                @endphp
                                <option
                                    value="{{ $cert->uuid }}"
                                    @selected($certificadoPredeterminado?->id === $cert->id)
                                >
                                    {{ $cert->alias ?: $cert->certificado_sujeto_nombre ?: 'Certificado' }}
                                    — Serie: {{ $cert->certificado_serie }}
                                    @if ($cert->certificado_sujeto_rfc) ({{ $cert->certificado_sujeto_rfc }}) @endif
                                    [{{ $vigencia->label() }}]
                                </option>
                            @endforeach
                        </select>
                        <p class="text-xs text-muted-foreground">
                            Certificado recuperado de tu bóveda personal privada en MinIO.
                        </p>
                    </div>
                @endif

                <div data-firma-upload-section class="{{ $tieneGuardados ? 'hidden' : '' }} space-y-2">
                    <div class="flex items-center gap-2">
                        <input
                            type="file"
                            name="certificado"
                            accept=".cer,.pem,.crt"
                            class="kt-input w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-primary/10 file:px-3 file:py-1 file:text-xs file:font-medium file:text-primary"
                        >
                        <button type="button" data-firma-preview-btn class="kt-btn kt-btn-sm kt-btn-outline shrink-0">
                            Inspeccionar
                        </button>
                    </div>
                    <div data-firma-preview-box class="hidden rounded-lg border border-border bg-muted/30 p-3 text-xs space-y-1"></div>
                </div>
            </div>

            {{-- Credenciales privadas efímeras --}}
            <div class="space-y-3">
                <label class="text-sm font-semibold text-mono block">2. Llave privada (.key) y contraseña</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-muted-foreground mb-1">Archivo de llave privada (.key)</label>
                        <input
                            type="file"
                            name="llave_privada"
                            accept=".key,.pem"
                            class="kt-input w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-primary/10 file:px-3 file:py-1 file:text-xs file:font-medium file:text-primary"
                            required
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-muted-foreground mb-1">Contraseña de la llave privada</label>
                        <input
                            type="password"
                            name="contrasena_llave"
                            autocomplete="off"
                            placeholder="••••••••••••"
                            class="kt-input w-full text-sm"
                            required
                        >
                    </div>
                </div>
                <p class="text-xs text-muted-foreground flex items-center gap-1.5">
                    <i class="ki-filled ki-lock text-success"></i>
                    <span>Tu llave privada y contraseña se procesan únicamente de forma efímera y jamás se almacenan en el servidor.</span>
                </p>
            </div>

            {{-- Alertas --}}
            <div data-firma-error class="hidden rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-xs text-destructive"></div>
            <div data-firma-success class="hidden rounded-lg border border-success/40 bg-success/10 px-4 py-3 text-xs text-success"></div>

            {{-- Footer --}}
            <div class="flex items-center justify-end gap-2.5 border-t border-border pt-4">
                <button type="button" data-firma-close class="kt-btn kt-btn-outline">
                    Cancelar
                </button>
                <button type="submit" data-firma-submit class="kt-btn kt-btn-primary">
                    <span data-firma-submit-text>Firmar electrónicamente</span>
                </button>
            </div>
        </form>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                if (window.__firmaElectronicaModalInitialized) {
                    return;
                }
                window.__firmaElectronicaModalInitialized = true;

                function getCsrfToken(modal) {
                    const input = modal.querySelector('input[name="_token"]');
                    if (input && input.value) {
                        return input.value;
                    }
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    return meta ? meta.getAttribute('content') : '';
                }

                function clearSensitiveInputs(modal) {
                    const keyInput = modal.querySelector('input[name="llave_privada"]');
                    const passInput = modal.querySelector('input[name="contrasena_llave"]');
                    if (keyInput) keyInput.value = '';
                    if (passInput) passInput.value = '';
                }

                function showError(modal, message) {
                    const box = modal.querySelector('[data-firma-error]');
                    const ok = modal.querySelector('[data-firma-success]');
                    if (ok) ok.classList.add('hidden');
                    if (box) {
                        box.textContent = message;
                        box.classList.remove('hidden');
                    }
                }

                function clearMessages(modal) {
                    const box = modal.querySelector('[data-firma-error]');
                    const ok = modal.querySelector('[data-firma-success]');
                    if (box) {
                        box.textContent = '';
                        box.classList.add('hidden');
                    }
                    if (ok) {
                        ok.textContent = '';
                        ok.classList.add('hidden');
                    }
                }

                function arrayBufferToBase64(buffer) {
                    const bytes = new Uint8Array(buffer);
                    let binary = '';
                    for (let i = 0; i < bytes.byteLength; i++) {
                        binary += String.fromCharCode(bytes[i]);
                    }
                    return btoa(binary);
                }

                function pemToArrayBuffer(pemText) {
                    const base64 = pemText
                        .replace(/-----BEGIN [^-]+-----/g, '')
                        .replace(/-----END [^-]+-----/g, '')
                        .replace(/\s+/g, '');
                    const binary = atob(base64);
                    const bytes = new Uint8Array(binary.length);
                    for (let i = 0; i < binary.length; i++) {
                        bytes[i] = binary.charCodeAt(i);
                    }
                    return bytes.buffer;
                }

                async function signClientSideWebCrypto(cadenaOriginal, keyFile, algoritmo) {
                    if (!window.crypto || !window.crypto.subtle) {
                        throw new Error('Tu navegador no soporta WebCrypto API para firma en cliente.');
                    }
                    const keyText = await keyFile.text();
                    if (keyText.includes('ENCRYPTED PRIVATE KEY')) {
                        throw new Error('Para llaves PKCS#8 cifradas en modo WebCrypto, utiliza el modo servidor o proporciona una llave PKCS#8 sin cifrado local.');
                    }
                    const hashMap = { 'SHA-256': 'SHA-256', 'SHA-384': 'SHA-384', 'SHA-512': 'SHA-512' };
                    const hashName = hashMap[algoritmo] || 'SHA-256';
                    const keyBuffer = keyText.includes('BEGIN PRIVATE KEY') ? pemToArrayBuffer(keyText) : await keyFile.arrayBuffer();
                    const cryptoKey = await window.crypto.subtle.importKey(
                        'pkcs8',
                        keyBuffer,
                        { name: 'RSASSA-PKCS1-v1_5', hash: { name: hashName } },
                        false,
                        ['sign']
                    );
                    const encoded = new TextEncoder().encode(cadenaOriginal);
                    const signature = await window.crypto.subtle.sign('RSASSA-PKCS1-v1_5', cryptoKey, encoded);
                    return arrayBufferToBase64(signature);
                }

                window.abrirModalFirmaElectronica = function (modalId, overrides) {
                    const modal = document.getElementById(modalId || 'modal-firma-electronica');
                    if (!modal) return;

                    if (overrides && typeof overrides === 'object') {
                        if (overrides.contexto !== undefined) {
                            modal.dataset.contexto = overrides.contexto;
                            const lbl = modal.querySelector('[data-firma-contexto-label]');
                            if (lbl) lbl.textContent = overrides.contexto;
                        }
                        if (overrides.firmableType !== undefined) modal.dataset.firmableType = overrides.firmableType;
                        if (overrides.firmableId !== undefined) modal.dataset.firmableId = String(overrides.firmableId);
                        if (overrides.cadenaOriginal !== undefined) modal.dataset.cadenaOriginal = overrides.cadenaOriginal;
                        if (overrides.callbackEventoJs !== undefined) modal.dataset.callbackEvento = overrides.callbackEventoJs;
                        if (overrides.hashPreview !== undefined) {
                            const hashEl = modal.querySelector('[data-firma-hash-preview]');
                            const hashContainer = modal.querySelector('[data-firma-hash-container]');
                            if (hashEl) hashEl.textContent = overrides.hashPreview;
                            if (hashContainer) hashContainer.classList.remove('hidden');
                        }
                    }

                    clearMessages(modal);
                    clearSensitiveInputs(modal);
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                };

                document.addEventListener('click', function (event) {
                    const closeBtn = event.target.closest('[data-firma-close]');
                    if (closeBtn) {
                        const modal = closeBtn.closest('[data-firma-modal]');
                        if (modal) {
                            clearSensitiveInputs(modal);
                            modal.classList.add('hidden');
                            modal.classList.remove('flex');
                        }
                        return;
                    }

                    const toggleBtn = event.target.closest('[data-firma-toggle-upload]');
                    if (toggleBtn) {
                        const modal = toggleBtn.closest('[data-firma-modal]');
                        const saved = modal.querySelector('[data-firma-saved-section]');
                        const upload = modal.querySelector('[data-firma-upload-section]');
                        if (saved && upload) {
                            const usingUpload = !upload.classList.contains('hidden');
                            if (usingUpload) {
                                upload.classList.add('hidden');
                                saved.classList.remove('hidden');
                                toggleBtn.textContent = 'Usar otro archivo .cer al vuelo';
                            } else {
                                saved.classList.add('hidden');
                                upload.classList.remove('hidden');
                                toggleBtn.textContent = 'Usar certificado guardado en bóveda';
                            }
                        }
                        return;
                    }

                    const previewBtn = event.target.closest('[data-firma-preview-btn]');
                    if (previewBtn) {
                        const modal = previewBtn.closest('[data-firma-modal]');
                        const cerInput = modal.querySelector('input[name="certificado"]');
                        const previewBox = modal.querySelector('[data-firma-preview-box]');
                        if (!cerInput || !cerInput.files || !cerInput.files[0]) {
                            showError(modal, 'Selecciona primero un archivo .cer para inspeccionarlo.');
                            return;
                        }
                        clearMessages(modal);
                        const fd = new FormData();
                        fd.append('certificado', cerInput.files[0]);
                        fetch(modal.dataset.previewEndpoint, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': getCsrfToken(modal), 'Accept': 'application/json' },
                            body: fd
                        })
                            .then(async (res) => ({ ok: res.ok, data: await res.json() }))
                            .then(({ ok, data }) => {
                                if (!ok) {
                                    showError(modal, data.mensaje || 'No fue posible leer el certificado.');
                                    return;
                                }
                                if (previewBox) {
                                    previewBox.innerHTML =
                                        '<div><strong>Titular:</strong> ' + (data.nombre_comun || 'N/D') + '</div>' +
                                        '<div><strong>RFC:</strong> ' + (data.rfc || 'N/D') + ' | <strong>Serie:</strong> ' + (data.numero_serie || 'N/D') + '</div>' +
                                        '<div><strong>Vigencia:</strong> ' + (data.estado_vigencia_label || '') + ' (' + (data.dias_restantes ?? 0) + ' días)</div>';
                                    previewBox.classList.remove('hidden');
                                }
                            })
                            .catch(() => showError(modal, 'Error de red al previsualizar el certificado.'));
                    }
                });

                document.addEventListener('submit', async function (event) {
                    const form = event.target.closest('[data-firma-form]');
                    if (!form) return;
                    event.preventDefault();

                    const modal = form.closest('[data-firma-modal]');
                    const submitBtn = modal.querySelector('[data-firma-submit]');
                    const submitText = modal.querySelector('[data-firma-submit-text]');

                    clearMessages(modal);
                    if (submitBtn) submitBtn.disabled = true;
                    if (submitText) submitText.textContent = 'Procesando firma...';

                    try {
                        const modoRadio = modal.querySelector('input[name="modo_firma_ui"]:checked');
                        const modo = modoRadio ? modoRadio.value : (modal.dataset.modoInicial || 'servidor');
                        const algoritmo = modal.dataset.algoritmo || 'SHA-256';

                        const formData = new FormData();
                        formData.append('contexto', modal.dataset.contexto || 'framework.general');
                        if (modal.dataset.firmableType) formData.append('firmable_type', modal.dataset.firmableType);
                        if (modal.dataset.firmableId) formData.append('firmable_id', modal.dataset.firmableId);
                        if (modal.dataset.cadenaOriginal) formData.append('cadena_original', modal.dataset.cadenaOriginal);
                        formData.append('modo', modo);
                        formData.append('algoritmo', algoritmo);

                        const uploadSection = modal.querySelector('[data-firma-upload-section]');
                        const usingUpload = !uploadSection || !uploadSection.classList.contains('hidden');
                        const savedSelect = modal.querySelector('select[name="certificado_usuario_uuid"]');
                        const cerInput = modal.querySelector('input[name="certificado"]');

                        if (!usingUpload && savedSelect && savedSelect.value) {
                            formData.append('certificado_usuario_uuid', savedSelect.value);
                        } else if (cerInput && cerInput.files && cerInput.files[0]) {
                            formData.append('certificado', cerInput.files[0]);
                        }

                        const keyInput = modal.querySelector('input[name="llave_privada"]');
                        const passInput = modal.querySelector('input[name="contrasena_llave"]');

                        if (modo === 'cliente') {
                            if (!keyInput || !keyInput.files || !keyInput.files[0]) {
                                throw new Error('Selecciona tu archivo de llave privada (.key) para firmar en cliente.');
                            }
                            const cadena = modal.dataset.cadenaOriginal || '';
                            if (!cadena) {
                                throw new Error('El modo cliente requiere cadenaOriginal explícita en el componente.');
                            }
                            const firmaBase64 = await signClientSideWebCrypto(cadena, keyInput.files[0], algoritmo);
                            formData.append('firma_base64', firmaBase64);
                        } else {
                            if (keyInput && keyInput.files && keyInput.files[0]) {
                                formData.append('llave_privada', keyInput.files[0]);
                            }
                            if (passInput) {
                                formData.append('contrasena_llave', passInput.value || '');
                            }
                        }

                        const response = await fetch(modal.dataset.endpoint, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': getCsrfToken(modal),
                                'Accept': 'application/json'
                            },
                            body: formData
                        });

                        const data = await response.json();
                        clearSensitiveInputs(modal);

                        if (!response.ok) {
                            showError(modal, data.mensaje || 'No fue posible completar la firma electrónica.');
                            return;
                        }

                        const okBox = modal.querySelector('[data-firma-success]');
                        if (okBox) {
                            okBox.textContent = 'Documento firmado correctamente. Folio UUID: ' + data.uuid;
                            okBox.classList.remove('hidden');
                        }

                        window.dispatchEvent(new CustomEvent('firma-electronica:completada', { detail: data }));
                        if (modal.dataset.callbackEvento) {
                            window.dispatchEvent(new CustomEvent(modal.dataset.callbackEvento, { detail: data }));
                        }

                        setTimeout(() => {
                            modal.classList.add('hidden');
                            modal.classList.remove('flex');
                        }, 900);
                    } catch (err) {
                        clearSensitiveInputs(modal);
                        showError(modal, err instanceof Error ? err.message : 'Error inesperado al firmar.');
                    } finally {
                        if (submitBtn) submitBtn.disabled = false;
                        if (submitText) submitText.textContent = 'Firmar electrónicamente';
                    }
                });
            })();
        </script>
    @endpush
@endonce
