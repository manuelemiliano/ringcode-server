@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed space-y-6">
    {{-- Encabezado --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-mono">Configuración de Firma Electrónica</h1>
            <p class="text-sm text-muted-foreground mt-1">
                Administra el motor criptográfico, Autoridad Certificadora (CA / OCSP / CRL), Sellado de Tiempo (TSA / NOM-151) y bóveda en MinIO.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('firma_electronica.registros.view')
                <a href="{{ route('admin.firma-electronica.registros.index') }}" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-document"></i> Bitácora de Firmas
                </a>
            @endcan
            @can('firma_electronica.config.test')
                <button type="button" data-test-service="all" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-pulse"></i> Probar todas las conexiones
                </button>
            @endcan
        </div>
    </div>

    {{-- Alertas de sesión --}}
    @if (session('success'))
        <div class="rounded-lg border border-success/40 bg-success/10 px-4 py-3 text-sm text-success">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Panel de resultados de diagnóstico AJAX --}}
    <div id="diagnostico-resultados" class="hidden kt-card p-5 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-mono">Resultado de Diagnóstico de Conectividad</h2>
            <button type="button" onclick="document.getElementById('diagnostico-resultados').classList.add('hidden')" class="kt-btn kt-btn-xs kt-btn-ghost">
                Cerrar
            </button>
        </div>
        <div id="diagnostico-lista" class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs"></div>
    </div>

    {{-- Formulario principal de configuración --}}
    <form action="{{ route('admin.firma-electronica.config.update') }}" method="POST" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- Sección 1: General y Motor --}}
        <div class="kt-card">
            <div class="kt-card-header flex items-center justify-between">
                <h2 class="kt-card-title">1. General y Motor Criptográfico</h2>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="firma_electronica_enabled" value="1" class="kt-switch kt-switch-sm" @checked($settings['enabled'])>
                    <span class="text-xs font-medium">Módulo Activo</span>
                </label>
            </div>
            <div class="kt-card-content p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Driver activo</label>
                    <select name="firma_electronica_driver" class="kt-input w-full">
                        @foreach ($availableDrivers as $key => $label)
                            <option value="{{ $key }}" @selected($settings['driver'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Algoritmo por defecto</label>
                    <select name="firma_electronica_default_algorithm" class="kt-input w-full">
                        @foreach ($algoritmos as $algo)
                            <option value="{{ $algo->value }}" @selected($settings['default_algorithm'] === $algo->value)>{{ $algo->value }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Días de alerta previa de vencimiento</label>
                    <input type="number" min="0" max="365" name="firma_electronica_certificado_alerta_vencimiento_dias" value="{{ $settings['certificado_alerta_vencimiento_dias'] }}" class="kt-input w-full">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-muted-foreground mb-2">Algoritmos permitidos</label>
                    <div class="flex flex-wrap gap-4">
                        @foreach ($algoritmos as $algo)
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input type="checkbox" name="firma_electronica_allowed_algorithms[]" value="{{ $algo->value }}" @checked(in_array($algo->value, $settings['allowed_algorithms'], true))>
                                <span>{{ $algo->value }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-medium text-muted-foreground">Modos de operación</label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_allow_server_side_mode" value="1" class="kt-switch kt-switch-sm" @checked($settings['allow_server_side_mode'])>
                        <span>Permitir firma en servidor (efímera)</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_allow_client_side_mode" value="1" class="kt-switch kt-switch-sm" @checked($settings['allow_client_side_mode'])>
                        <span>Permitir firma en cliente (WebCrypto)</span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Sección 2: CA y Revocación (OCSP / CRL) --}}
        <div class="kt-card">
            <div class="kt-card-header flex flex-wrap items-center justify-between gap-3">
                <h2 class="kt-card-title">2. Autoridad Certificadora (CA) y Revocación (OCSP / CRL)</h2>
                @can('firma_electronica.config.test')
                    <button type="button" data-test-service="ca_revocacion" class="kt-btn kt-btn-sm kt-btn-outline">
                        <i class="ki-filled ki-shield-search"></i> Probar conexión CA
                    </button>
                @endcan
            </div>
            <div class="kt-card-content p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div class="space-y-2.5">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_verify_ca_chain" value="1" class="kt-switch kt-switch-sm" @checked($settings['verify_ca_chain'])>
                        <span>Validar cadena de confianza CA</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_revocation_enabled" value="1" class="kt-switch kt-switch-sm" @checked($settings['revocation_enabled'])>
                        <span>Habilitar consulta OCSP / CRL</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_revocation_fail_open" value="1" class="kt-switch kt-switch-sm" @checked($settings['revocation_fail_open'])>
                        <span>Modo Fail-Open (si CA no responde)</span>
                    </label>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Verificador de revocación</label>
                    <select name="firma_electronica_revocation_driver" class="kt-input w-full">
                        <option value="http_ocsp_crl" @selected($settings['revocation_driver'] === 'http_ocsp_crl')>HTTP OCSP / CRL</option>
                        <option value="null" @selected($settings['revocation_driver'] === 'null')>Desactivado (Null)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Timeout / Caché revocación (seg)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" min="1" max="120" name="firma_electronica_revocation_timeout_seconds" value="{{ $settings['revocation_timeout_seconds'] }}" class="kt-input w-full" title="Timeout en segundos">
                        <input type="number" min="0" max="86400" name="firma_electronica_revocation_cache_ttl_seconds" value="{{ $settings['revocation_cache_ttl_seconds'] }}" class="kt-input w-full" title="TTL de caché en segundos">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Endpoint OCSP (URL)</label>
                    <input type="url" name="firma_electronica_ocsp_url" value="{{ $settings['ocsp_url'] }}" placeholder="https://ocsp.ca.gob.mx/..." class="kt-input w-full">
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Endpoint CRL (URL)</label>
                    <input type="url" name="firma_electronica_crl_url" value="{{ $settings['crl_url'] }}" placeholder="https://crl.ca.gob.mx/..." class="kt-input w-full">
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">
                        Token API CA (cifrado en BD)
                        @if ($caApiTokenSet)
                            <span class="kt-badge kt-badge-xs kt-badge-success ms-1">Configurado</span>
                        @endif
                    </label>
                    <input type="password" name="firma_electronica_ca_api_token" autocomplete="new-password" placeholder="{{ $caApiTokenSet ? '•••••••• (dejar vacío para conservar)' : 'Token opcional' }}" class="kt-input w-full">
                    @if ($caApiTokenSet)
                        <label class="inline-flex items-center gap-1.5 text-xs text-muted-foreground mt-1 cursor-pointer">
                            <input type="checkbox" name="clear_ca_api_token" value="1">
                            <span>Limpiar token guardado</span>
                        </label>
                    @endif
                </div>
            </div>
        </div>

        {{-- Sección 3: Sellado de Tiempo (TSA / NOM-151) --}}
        <div class="kt-card">
            <div class="kt-card-header flex flex-wrap items-center justify-between gap-3">
                <h2 class="kt-card-title">3. Sellado de Tiempo (TSA / PSC NOM-151)</h2>
                @can('firma_electronica.config.test')
                    <button type="button" data-test-service="tsa" class="kt-btn kt-btn-sm kt-btn-outline">
                        <i class="ki-filled ki-time"></i> Probar conexión TSA
                    </button>
                @endcan
            </div>
            <div class="kt-card-content p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div class="space-y-2.5">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_timestamp_enabled" value="1" class="kt-switch kt-switch-sm" @checked($settings['timestamp_enabled'])>
                        <span>Habilitar sellado de tiempo TSA</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_timestamp_required" value="1" class="kt-switch kt-switch-sm" @checked($settings['timestamp_required'])>
                        <span>Sellado de tiempo obligatorio</span>
                    </label>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Driver TSA</label>
                    <select name="firma_electronica_timestamp_driver" class="kt-input w-full">
                        <option value="rfc3161_http" @selected($settings['timestamp_driver'] === 'rfc3161_http')>RFC 3161 HTTP (NOM-151)</option>
                        <option value="null" @selected($settings['timestamp_driver'] === 'null')>Desactivado (Null)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Timeout TSA (segundos)</label>
                    <input type="number" min="1" max="120" name="firma_electronica_timestamp_timeout_seconds" value="{{ $settings['timestamp_timeout_seconds'] }}" class="kt-input w-full">
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Endpoint TSA (URL)</label>
                    <input type="url" name="firma_electronica_tsa_url" value="{{ $settings['tsa_url'] }}" placeholder="https://tsa.psc.mx/tsp" class="kt-input w-full">
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">Usuario TSA</label>
                    <input type="text" name="firma_electronica_tsa_username" value="{{ $settings['tsa_username'] }}" autocomplete="off" class="kt-input w-full">
                </div>

                <div>
                    <label class="block text-xs font-medium text-muted-foreground mb-1.5">
                        Contraseña TSA (cifrada en BD)
                        @if ($tsaPasswordSet)
                            <span class="kt-badge kt-badge-xs kt-badge-success ms-1">Configurada</span>
                        @endif
                    </label>
                    <input type="password" name="firma_electronica_tsa_password" autocomplete="new-password" placeholder="{{ $tsaPasswordSet ? '•••••••• (dejar vacío para conservar)' : 'Contraseña opcional' }}" class="kt-input w-full">
                    @if ($tsaPasswordSet)
                        <label class="inline-flex items-center gap-1.5 text-xs text-muted-foreground mt-1 cursor-pointer">
                            <input type="checkbox" name="clear_tsa_password" value="1">
                            <span>Limpiar contraseña guardada</span>
                        </label>
                    @endif
                </div>
            </div>
        </div>

        {{-- Sección 4: Políticas de Identidad y Almacenamiento MinIO --}}
        <div class="kt-card">
            <div class="kt-card-header flex flex-wrap items-center justify-between gap-3">
                <h2 class="kt-card-title">4. Políticas de Identidad y Almacenamiento (MinIO)</h2>
                @can('firma_electronica.config.test')
                    <button type="button" data-test-service="minio" class="kt-btn kt-btn-sm kt-btn-outline">
                        <i class="ki-filled ki-cloud-change"></i> Probar conexión MinIO
                    </button>
                @endcan
            </div>
            <div class="kt-card-content p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div class="space-y-2.5">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_require_rfc_match" value="1" class="kt-switch kt-switch-sm" @checked($settings['require_rfc_match'])>
                        <span>Exigir coincidencia de RFC del firmante</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_require_curp_match" value="1" class="kt-switch kt-switch-sm" @checked($settings['require_curp_match'])>
                        <span>Exigir coincidencia de CURP del firmante</span>
                    </label>
                </div>

                <div class="space-y-2.5">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_store_user_certificates" value="1" class="kt-switch kt-switch-sm" @checked($settings['store_user_certificates'])>
                        <span>Permitir bóveda de .cer por usuario en MinIO</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="firma_electronica_store_timestamp_tokens" value="1" class="kt-switch kt-switch-sm" @checked($settings['store_timestamp_tokens'])>
                        <span>Respaldar constancias .tst en MinIO</span>
                    </label>
                </div>

                <div class="rounded-lg border border-border bg-muted/30 p-3 text-xs space-y-1">
                    <div><strong>Disco configurado:</strong> <code>{{ $settings['storage_disk'] }}</code> (visibilidad privada)</div>
                    <div><strong>Directorio base:</strong> <code>{{ $settings['storage_base_dir'] }}</code></div>
                    <div><strong>Límites:</strong> .cer {{ $settings['max_cert_size_kb'] }} KB | Bundle CA {{ $settings['max_ca_bundle_size_kb'] }} KB</div>
                </div>
            </div>
        </div>

        @can('firma_electronica.config.edit')
            <div class="flex justify-end">
                <button type="submit" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-check"></i> Guardar Configuración
                </button>
            </div>
        @endcan
    </form>

    {{-- Tarjeta independiente para Gestión del Bundle CA en MinIO --}}
    <div class="kt-card">
        <div class="kt-card-header">
            <h2 class="kt-card-title">Bundle de Certificados Raíz / Intermedios CA (MinIO)</h2>
        </div>
        <div class="kt-card-content p-6 flex flex-wrap items-center justify-between gap-4">
            <div class="text-sm space-y-1">
                @if ($settings['ca_bundle_path'])
                    <div class="flex items-center gap-2">
                        <span class="kt-badge kt-badge-sm kt-badge-success">Bundle activo</span>
                        <code class="text-xs">{{ $settings['ca_bundle_path'] }}</code>
                    </div>
                @else
                    <span class="text-muted-foreground">No hay ningún bundle CA cargado en MinIO.</span>
                @endif
            </div>

            @can('firma_electronica.config.edit')
                <div class="flex flex-wrap items-center gap-3">
                    <form action="{{ route('admin.firma-electronica.config.ca-bundle.store') }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-2">
                        @csrf
                        <input type="file" name="ca_bundle" accept=".pem,.crt,.cer" class="kt-input text-xs" required>
                        <button type="submit" class="kt-btn kt-btn-sm kt-btn-primary">Subir Bundle PEM</button>
                    </form>

                    @if ($settings['ca_bundle_path'])
                        <form action="{{ route('admin.firma-electronica.config.ca-bundle.destroy') }}" method="POST" onsubmit="return confirm('¿Eliminar el bundle CA activo de MinIO?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kt-btn kt-btn-sm kt-btn-destructive">Eliminar</button>
                        </form>
                    @endif
                </div>
            @endcan
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const testUrl = @json(route('admin.firma-electronica.config.test'));
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const panel = document.getElementById('diagnostico-resultados');
        const lista = document.getElementById('diagnostico-lista');

        document.querySelectorAll('[data-test-service]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const servicio = btn.dataset.testService || 'all';
                btn.disabled = true;

                try {
                    const res = await fetch(testUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ servicio })
                    });
                    const data = await res.json();
                    if (panel && lista && data.resultados) {
                        lista.innerHTML = '';
                        Object.values(data.resultados).forEach((item) => {
                            const card = document.createElement('div');
                            card.className = 'rounded-lg border p-3 ' + (item.exitoso ? 'border-success/40 bg-success/10' : 'border-destructive/40 bg-destructive/10');
                            card.innerHTML =
                                '<div class="font-semibold flex items-center justify-between">' +
                                    '<span>' + item.servicio + '</span>' +
                                    '<span>' + (item.exitoso ? 'OK' : 'ERROR') + '</span>' +
                                '</div>' +
                                '<div class="mt-1 text-muted-foreground break-all">' + (item.endpoint || 'N/D') + '</div>' +
                                '<div class="mt-1">' + item.mensaje + (item.latencia_ms ? ' (' + item.latencia_ms + ' ms)' : '') + '</div>';
                            lista.appendChild(card);
                        });
                        panel.classList.remove('hidden');
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        });
    })();
</script>
@endpush
