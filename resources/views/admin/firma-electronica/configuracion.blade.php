@extends('layouts.backend.base')

@push('custom_css')
    <style>
        .channel-stats-bg {
            background-image: url('{{ asset('assets/media/images/2600x1600/bg-3.png') }}');
        }
        .dark .channel-stats-bg {
            background-image: url('{{ asset('assets/media/images/2600x1600/bg-3-dark.png') }}');
        }
        #diagnostico-lista {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
        }
        @media (min-width: 768px) {
            #diagnostico-lista {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
    </style>
@endpush

@section('content')
<div class="kt-container-fixed pb-12">
    {{-- Encabezado principal --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-b border-border mb-5 p-4">
        <div class="flex items-start gap-4">
            <div class="flex items-center justify-center size-12 rounded-xl bg-primary/10 text-primary shrink-0">
                <i class="ki-filled ki-setting-2 text-2xl"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight text-mono">Configuración de Firma Electrónica</h1>
                    <span
                        id="badge-modulo-estado"
                        class="kt-badge kt-badge-sm {{ $settings['enabled'] ? 'kt-badge-success' : 'kt-badge-outline' }}"
                    >
                        <span class="kt-badge-dot"></span>
                        <span id="badge-modulo-texto">{{ $settings['enabled'] ? 'Módulo activo' : 'Módulo inactivo' }}</span>
                    </span>
                </div>
                <p class="text-sm text-secondary-foreground mt-1 max-w-2xl">
                    Administra el motor criptográfico, la Autoridad Certificadora (CA / OCSP / CRL), el Sellado de Tiempo (TSA / NOM-151) y las políticas de bóveda en MinIO.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @can('firma_electronica.registros.view')
                <a href="{{ route('admin.firma-electronica.registros.index') }}" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-document"></i>
                    <span>Bitácora de Firmas</span>
                </a>
            @endcan
            @can('firma_electronica.config.test')
                <button type="button" data-test-service="all" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-pulse"></i>
                    <span>Probar conexiones</span>
                </button>
            @endcan
            @can('firma_electronica.config.edit')
                <button type="submit" form="form-firma-config" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-check"></i>
                    <span>Guardar Configuración</span>
                </button>
            @endcan
        </div>
    </div>

    {{-- Alertas de sesión y validación --}}
    @if (session('success') || session('error') || $errors->any())
        <div class="space-y-4 mb-5 p-4">
            @if (session('success'))
                <div class="rounded-xl border border-success/40 bg-success/10 p-4 text-sm text-success flex items-center justify-between gap-4" role="alert">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-check-circle text-lg shrink-0"></i>
                        <span>{{ session('success') }}</span>
                    </div>
                    <button type="button" onclick="this.closest('[role=alert]').remove()" class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-success" aria-label="Cerrar aviso">
                        <i class="ki-filled ki-cross text-xs"></i>
                    </button>
                </div>
            @endif

            @if (session('error'))
                <div class="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive flex items-center justify-between gap-4" role="alert">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-cross-circle text-lg shrink-0"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                    <button type="button" onclick="this.closest('[role=alert]').remove()" class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-destructive" aria-label="Cerrar aviso">
                        <i class="ki-filled ki-cross text-xs"></i>
                    </button>
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive" role="alert">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex items-start gap-2">
                            <i class="ki-filled ki-information-4 text-lg shrink-0 mt-0.5"></i>
                            <div>
                                <p class="font-semibold mb-2">Revisa los siguientes errores de validación:</p>
                                <ul class="list-disc list-inside space-y-1 text-xs sm:text-sm">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        <button type="button" onclick="this.closest('[role=alert]').remove()" class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-destructive" aria-label="Cerrar aviso">
                            <i class="ki-filled ki-cross text-xs"></i>
                        </button>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Panel de resultados de diagnóstico AJAX --}}
    <div id="diagnostico-resultados" class="hidden kt-card border-primary/30 overflow-hidden mb-5 p-4">
        <div class="kt-card-header bg-muted/20 flex items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <i class="ki-filled ki-pulse text-primary text-base"></i>
                <h2 class="kt-card-title text-sm">Resultado de Diagnóstico de Conectividad</h2>
                <span id="diagnostico-resumen-badge" class="kt-badge kt-badge-xs kt-badge-outline"></span>
            </div>
            <button
                type="button"
                onclick="document.getElementById('diagnostico-resultados').classList.add('hidden')"
                class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost"
                aria-label="Cerrar resultados de diagnóstico"
            >
                <i class="ki-filled ki-cross text-xs"></i>
            </button>
        </div>
        <div class="kt-card-content p-6">
            <div id="diagnostico-lista" class="grid grid-cols-1 lg:grid-cols-3 gap-3.5 sm:gap-5 items-stretch"></div>
        </div>
    </div>

    {{-- Layout con navegación lateral sticky + contenido principal --}}
    <div class="flex flex-col lg:flex-row items-start gap-8">
        {{-- Navegación lateral (Desktop) --}}
        <aside class="hidden lg:block w-[240px] shrink-0 sticky top-[calc(var(--header-height,70px)+1.5rem)]">
            <nav class="kt-card mb-5 p-4 space-y-1" aria-label="Secciones de configuración">
                <div class="px-2 py-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                    Secciones
                </div>
                <a href="#sec-motor" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm text-foreground hover:bg-muted/60 hover:text-primary transition-colors">
                    <i class="ki-filled ki-technology-4 text-base text-muted-foreground"></i>
                    <span>1. General y Motor</span>
                </a>
                <a href="#sec-ca" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm text-foreground hover:bg-muted/60 hover:text-primary transition-colors">
                    <i class="ki-filled ki-shield-search text-base text-muted-foreground"></i>
                    <span>2. Autoridad CA</span>
                </a>
                <a href="#sec-tsa" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm text-foreground hover:bg-muted/60 hover:text-primary transition-colors">
                    <i class="ki-filled ki-time text-base text-muted-foreground"></i>
                    <span>3. Sellado TSA</span>
                </a>
                <a href="#sec-identidad" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm text-foreground hover:bg-muted/60 hover:text-primary transition-colors">
                    <i class="ki-filled ki-cloud-change text-base text-muted-foreground"></i>
                    <span>4. Identidad y MinIO</span>
                </a>
                <div class="my-2 border-t border-border"></div>
                <a href="#sec-ca-bundle" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm text-foreground hover:bg-muted/60 hover:text-primary transition-colors">
                    <i class="ki-filled ki-folder-up text-base text-muted-foreground"></i>
                    <span>Bundle CA (MinIO)</span>
                </a>
            </nav>

            {{-- Resumen rápido de estado --}}
            <div class="kt-card mb-5 p-4 space-y-4 text-xs">
                <div class="font-semibold text-mono text-[11px] uppercase tracking-wider">Estado actual</div>
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-muted-foreground">OCSP / CRL</span>
                        <span class="kt-badge kt-badge-xs {{ $settings['revocation_enabled'] ? 'kt-badge-success' : 'kt-badge-outline' }}">
                            {{ $settings['revocation_enabled'] ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-muted-foreground">Sellado TSA</span>
                        <span class="kt-badge kt-badge-xs {{ $settings['timestamp_enabled'] ? 'kt-badge-success' : 'kt-badge-outline' }}">
                            {{ $settings['timestamp_enabled'] ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-muted-foreground">Bundle CA</span>
                        <span class="kt-badge kt-badge-xs {{ $settings['ca_bundle_path'] ? 'kt-badge-success' : 'kt-badge-warning' }}">
                            {{ $settings['ca_bundle_path'] ? 'Cargado' : 'Sin cargar' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-muted-foreground">Bóveda .cer</span>
                        <span class="kt-badge kt-badge-xs {{ $settings['store_user_certificates'] ? 'kt-badge-primary' : 'kt-badge-outline' }}">
                            {{ $settings['store_user_certificates'] ? 'Habilitada' : 'Desactivada' }}
                        </span>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Columna principal --}}
        <div class="flex-1 min-w-0 w-full">
            {{-- Formulario principal de configuración --}}
            <form id="form-firma-config" action="{{ route('admin.firma-electronica.config.update') }}" method="POST">
                @csrf
                @method('PUT')

                {{-- Sección 1: General y Motor Criptográfico --}}
                <section id="sec-motor" class="kt-card scroll-mt-24 mb-5 p-4">
                    <div class="kt-card-header flex flex-wrap items-center justify-between gap-4 p-5">
                        <div class="kt-card-heading">
                            <h2 class="kt-card-title flex items-center gap-2">
                                <span class="flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary text-xs font-bold">1</span>
                                General y Motor Criptográfico
                            </h2>
                            <span class="kt-card-description">
                                Define el driver de firmado, algoritmos hash permitidos y modos de ejecución.
                            </span>
                        </div>
                        <label class="inline-flex items-center gap-2 rounded-lg border border-border bg-muted/30 px-4 py-2 cursor-pointer select-none">
                            <input
                                id="switch-modulo-activo"
                                type="checkbox"
                                name="firma_electronica_enabled"
                                value="1"
                                class="kt-switch kt-switch-sm"
                                @checked($settings['enabled'])
                            >
                            <span class="text-xs font-semibold text-mono">Módulo Activo</span>
                        </label>
                    </div>

                    <div class="kt-card-content p-6 space-y-6">
                        <div class="grid grid-cols-3 md:grid-cols-3 lg:grid-cols-3 sm:grid-cols-1 gap-4 mb-5">
                            <div>
                                <label for="firma_electronica_driver" class="block text-xs font-semibold text-foreground mb-2">
                                    Driver activo
                                </label>
                                <select id="firma_electronica_driver" name="firma_electronica_driver" class="kt-select w-full">
                                    @foreach ($availableDrivers as $key => $label)
                                        <option value="{{ $key }}" @selected($settings['driver'] === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[11px] text-muted-foreground mt-1">Motor responsable de generar y verificar firmas.</p>
                            </div>

                            <div>
                                <label for="firma_electronica_default_algorithm" class="block text-xs font-semibold text-foreground mb-2">
                                    Algoritmo por defecto
                                </label>
                                <select id="firma_electronica_default_algorithm" name="firma_electronica_default_algorithm" class="kt-select w-full">
                                    @foreach ($algoritmos as $algo)
                                        <option value="{{ $algo->value }}" @selected($settings['default_algorithm'] === $algo->value)>{{ $algo->value }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[11px] text-muted-foreground mt-1">Se incluirá automáticamente entre los permitidos.</p>
                            </div>

                            <div>
                                <label for="firma_electronica_certificado_alerta_vencimiento_dias" class="block text-xs font-semibold text-foreground mb-2">
                                    Alerta previa de vencimiento (días)
                                </label>
                                <div class="relative mb-10">
                                    <input
                                        id="firma_electronica_certificado_alerta_vencimiento_dias"
                                        type="number"
                                        min="0"
                                        max="365"
                                        name="firma_electronica_certificado_alerta_vencimiento_dias"
                                        value="{{ $settings['certificado_alerta_vencimiento_dias'] }}"
                                        class="kt-input w-full pr-14"
                                    >
                                    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-muted-foreground">Anticipación para avisar certificados próximos a vencer.</span>
                                </div>
                                
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-6 border-t border-border">
                            {{-- Algoritmos permitidos como chips seleccionables --}}
                            <div>
                                <span class="block text-xs font-semibold text-foreground mb-2">Algoritmos permitidos</span>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($algoritmos as $algo)
                                        @php $algoChecked = in_array($algo->value, $settings['allowed_algorithms'], true); @endphp
                                        <label class="inline-flex items-center gap-2 rounded-lg border border-border bg-muted/20 hover:border-primary/50 px-4 py-2 text-xs font-mono font-medium cursor-pointer transition-colors has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:checked]:text-primary">
                                            <input
                                                type="checkbox"
                                                name="firma_electronica_allowed_algorithms[]"
                                                value="{{ $algo->value }}"
                                                class="kt-checkbox kt-checkbox-sm"
                                                @checked($algoChecked)
                                            >
                                            <span>{{ $algo->value }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Modos de operación --}}
                            <div class="space-y-4">
                                <span class="block text-xs font-semibold text-foreground">Modos de operación</span>
                                <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                    <input
                                        type="checkbox"
                                        name="firma_electronica_allow_server_side_mode"
                                        value="1"
                                        class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                        @checked($settings['allow_server_side_mode'])
                                    >
                                    <div>
                                        <span class="block text-xs font-semibold text-mono">Permitir firma en servidor (efímera)</span>
                                        <span class="block text-[11px] text-muted-foreground mt-1">Procesa la llave privada en memoria del servidor y la limpia al instante.</span>
                                    </div>
                                </label>

                                <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                    <input
                                        type="checkbox"
                                        name="firma_electronica_allow_client_side_mode"
                                        value="1"
                                        class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                        @checked($settings['allow_client_side_mode'])
                                    >
                                    <div>
                                        <span class="block text-xs font-semibold text-mono">Permitir firma en cliente (WebCrypto)</span>
                                        <span class="block text-[11px] text-muted-foreground mt-1">El navegador firma localmente sin enviar la llave privada por la red.</span>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Sección 2: CA y Revocación (OCSP / CRL) --}}
                <section id="sec-ca" class="kt-card scroll-mt-24 mb-5 p-4">
                    <div class="kt-card-header flex flex-wrap items-center justify-between gap-4 p-5">
                        <div class="kt-card-heading">
                            <h2 class="kt-card-title flex items-center gap-2">
                                <span class="flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary text-xs font-bold">2</span>
                                Autoridad Certificadora (CA) y Revocación (OCSP / CRL)
                            </h2>
                            <span class="kt-card-description">
                                Validación de cadena de confianza y verificación de certificados revocados en tiempo real.
                            </span>
                        </div>
                        @can('firma_electronica.config.test')
                            <button type="button" data-test-service="ca_revocacion" class="kt-btn kt-btn-sm kt-btn-outline">
                                <i class="ki-filled ki-shield-search"></i>
                                <span>Probar conexión CA</span>
                            </button>
                        @endcan
                    </div>

                    <div class="kt-card-content p-6 space-y-6">
                        {{-- Switches de políticas CA --}}
                        <div class="grid grid-cols-3 md:grid-cols-3 lg:grid-cols-3 sm:grid-cols-1 gap-4 mb-5">
                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_verify_ca_chain"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['verify_ca_chain'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Validar cadena CA</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Verifica contra el bundle raíz/intermedio cargado.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    id="switch-revocation-enabled"
                                    type="checkbox"
                                    name="firma_electronica_revocation_enabled"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['revocation_enabled'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Consulta OCSP / CRL</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Comprueba si el certificado fue revocado por la CA.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_revocation_fail_open"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['revocation_fail_open'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Modo Fail-Open</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Permite continuar si la CA no responde temporalmente.</span>
                                </div>
                            </label>
                        </div>

                        {{-- Parámetros técnicos OCSP/CRL --}}
                        <div id="grupo-revocacion" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 transition-opacity {{ $settings['revocation_enabled'] ? '' : 'opacity-60' }}">
                            <div>
                                <label for="firma_electronica_revocation_driver" class="block text-xs font-semibold text-foreground mb-2">
                                    Verificador de revocación
                                </label>
                                <select id="firma_electronica_revocation_driver" name="firma_electronica_revocation_driver" class="kt-select w-full">
                                    <option value="http_ocsp_crl" @selected($settings['revocation_driver'] === 'http_ocsp_crl')>HTTP OCSP / CRL</option>
                                    <option value="null" @selected($settings['revocation_driver'] === 'null')>Desactivado (Null)</option>
                                </select>
                            </div>

                            <div>
                                <label for="firma_electronica_revocation_timeout_seconds" class="block text-xs font-semibold text-foreground mb-2">
                                    Timeout de consulta (seg)
                                </label>
                                <div class="relative">
                                    <input
                                        id="firma_electronica_revocation_timeout_seconds"
                                        type="number"
                                        min="1"
                                        max="120"
                                        name="firma_electronica_revocation_timeout_seconds"
                                        value="{{ $settings['revocation_timeout_seconds'] }}"
                                        class="kt-input w-full pr-12"
                                    >
                                </div>
                            </div>

                            <div>
                                <label for="firma_electronica_revocation_cache_ttl_seconds" class="block text-xs font-semibold text-foreground mb-2">
                                    TTL de caché revocación (seg)
                                </label>
                                <div class="relative">
                                    <input
                                        id="firma_electronica_revocation_cache_ttl_seconds"
                                        type="number"
                                        min="0"
                                        max="86400"
                                        name="firma_electronica_revocation_cache_ttl_seconds"
                                        value="{{ $settings['revocation_cache_ttl_seconds'] }}"
                                        class="kt-input w-full pr-12"
                                    >
                                </div>
                            </div>

                            <div>
                                <label for="firma_electronica_ocsp_url" class="block text-xs font-semibold text-foreground mb-2">
                                    Endpoint OCSP (URL)
                                </label>
                                <input
                                    id="firma_electronica_ocsp_url"
                                    type="url"
                                    name="firma_electronica_ocsp_url"
                                    value="{{ $settings['ocsp_url'] }}"
                                    placeholder="https://ocsp.ca.gob.mx/..."
                                    class="kt-input w-full font-mono text-xs"
                                >
                            </div>

                            <div>
                                <label for="firma_electronica_crl_url" class="block text-xs font-semibold text-foreground mb-2">
                                    Endpoint CRL (URL)
                                </label>
                                <input
                                    id="firma_electronica_crl_url"
                                    type="url"
                                    name="firma_electronica_crl_url"
                                    value="{{ $settings['crl_url'] }}"
                                    placeholder="https://crl.ca.gob.mx/..."
                                    class="kt-input w-full font-mono text-xs"
                                >
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <label for="firma_electronica_ca_api_token" class="text-xs font-semibold text-foreground">
                                        Token API CA <span class="text-muted-foreground font-normal">(cifrado)</span>
                                    </label>
                                    @if ($caApiTokenSet)
                                        <span class="kt-badge kt-badge-xs kt-badge-success">Configurado</span>
                                    @endif
                                </div>
                                <label class="kt-input w-full">
                                    <input
                                        id="firma_electronica_ca_api_token"
                                        type="password"
                                        name="firma_electronica_ca_api_token"
                                        autocomplete="new-password"
                                        placeholder="{{ $caApiTokenSet ? '•••••••• (vacío para conservar)' : 'Token opcional' }}"
                                    >
                                    <button
                                        type="button"
                                        data-toggle-secret="firma_electronica_ca_api_token"
                                        class="kt-btn kt-btn-icon kt-btn-dim -me-2"
                                        aria-label="Mostrar u ocultar token API CA"
                                    >
                                        <i class="ki-filled ki-eye"></i>
                                    </button>
                                </label>
                                @if ($caApiTokenSet)
                                    <label class="inline-flex items-center gap-2 text-xs text-muted-foreground hover:text-destructive mt-2 cursor-pointer">
                                        <input type="checkbox" name="clear_ca_api_token" value="1" class="kt-checkbox kt-checkbox-sm" data-clear-target="firma_electronica_ca_api_token">
                                        <span>Limpiar token guardado</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Sección 3: Sellado de Tiempo (TSA / NOM-151) --}}
                <section id="sec-tsa" class="kt-card scroll-mt-24 mb-5 p-4">
                    <div class="kt-card-header flex flex-wrap items-center justify-between gap-4 p-5">
                        <div class="kt-card-heading">
                            <h2 class="kt-card-title flex items-center gap-2">
                                <span class="flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary text-xs font-bold">3</span>
                                Sellado de Tiempo (TSA / PSC NOM-151)
                            </h2>
                            <span class="kt-card-description">
                                Emisión de constancias de fecha cierta RFC 3161 ante un Prestador de Servicios de Certificación.
                            </span>
                        </div>
                        @can('firma_electronica.config.test')
                            <button type="button" data-test-service="tsa" class="kt-btn kt-btn-sm kt-btn-outline">
                                <i class="ki-filled ki-time"></i>
                                <span>Probar conexión TSA</span>
                            </button>
                        @endcan
                    </div>

                    <div class="kt-card-content p-6 space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    id="switch-timestamp-enabled"
                                    type="checkbox"
                                    name="firma_electronica_timestamp_enabled"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['timestamp_enabled'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Habilitar sellado de tiempo TSA</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Solicita sello criptográfico de tiempo al momento de firmar.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_timestamp_required"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['timestamp_required'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Sellado de tiempo obligatorio</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Rechaza la firma si no se obtiene constancia TSA válida.</span>
                                </div>
                            </label>
                        </div>

                        <div id="grupo-tsa" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 transition-opacity {{ $settings['timestamp_enabled'] ? '' : 'opacity-60' }}">
                            <div>
                                <label for="firma_electronica_timestamp_driver" class="block text-xs font-semibold text-foreground mb-2">
                                    Driver TSA
                                </label>
                                <select id="firma_electronica_timestamp_driver" name="firma_electronica_timestamp_driver" class="kt-select w-full">
                                    <option value="rfc3161_http" @selected($settings['timestamp_driver'] === 'rfc3161_http')>RFC 3161 HTTP (NOM-151)</option>
                                    <option value="null" @selected($settings['timestamp_driver'] === 'null')>Desactivado (Null)</option>
                                </select>
                            </div>

                            <div>
                                <label for="firma_electronica_timestamp_timeout_seconds" class="block text-xs font-semibold text-foreground mb-2">
                                    Timeout TSA (seg)
                                </label>
                                <div class="relative">
                                    <input
                                        id="firma_electronica_timestamp_timeout_seconds"
                                        type="number"
                                        min="1"
                                        max="120"
                                        name="firma_electronica_timestamp_timeout_seconds"
                                        value="{{ $settings['timestamp_timeout_seconds'] }}"
                                        class="kt-input w-full pr-12"
                                    >
                                </div>
                            </div>

                            <div>
                                <label for="firma_electronica_tsa_url" class="block text-xs font-semibold text-foreground mb-2">
                                    Endpoint TSA (URL)
                                </label>
                                <input
                                    id="firma_electronica_tsa_url"
                                    type="url"
                                    name="firma_electronica_tsa_url"
                                    value="{{ $settings['tsa_url'] }}"
                                    placeholder="https://tsa.psc.mx/tsp"
                                    class="kt-input w-full font-mono text-xs"
                                >
                            </div>

                            <div>
                                <label for="firma_electronica_tsa_username" class="block text-xs font-semibold text-foreground mb-2">
                                    Usuario TSA
                                </label>
                                <input
                                    id="firma_electronica_tsa_username"
                                    type="text"
                                    name="firma_electronica_tsa_username"
                                    value="{{ $settings['tsa_username'] }}"
                                    autocomplete="off"
                                    placeholder="Usuario opcional"
                                    class="kt-input w-full"
                                >
                            </div>

                            <div class="md:col-span-2">
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <label for="firma_electronica_tsa_password" class="text-xs font-semibold text-foreground">
                                        Contraseña TSA <span class="text-muted-foreground font-normal">(cifrada en BD)</span>
                                    </label>
                                    @if ($tsaPasswordSet)
                                        <span class="kt-badge kt-badge-xs kt-badge-success">Configurada</span>
                                    @endif
                                </div>
                                <label class="kt-input w-full">
                                    <input
                                        id="firma_electronica_tsa_password"
                                        type="password"
                                        name="firma_electronica_tsa_password"
                                        autocomplete="new-password"
                                        placeholder="{{ $tsaPasswordSet ? '•••••••• (dejar vacío para conservar)' : 'Contraseña opcional' }}"
                                    >
                                    <button
                                        type="button"
                                        data-toggle-secret="firma_electronica_tsa_password"
                                        class="kt-btn kt-btn-icon kt-btn-dim -me-2"
                                        aria-label="Mostrar u ocultar contraseña TSA"
                                    >
                                        <i class="ki-filled ki-eye"></i>
                                    </button>
                                </label>
                                @if ($tsaPasswordSet)
                                    <label class="inline-flex items-center gap-2 text-xs text-muted-foreground hover:text-destructive mt-2 cursor-pointer">
                                        <input type="checkbox" name="clear_tsa_password" value="1" class="kt-checkbox kt-checkbox-sm" data-clear-target="firma_electronica_tsa_password">
                                        <span>Limpiar contraseña guardada</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Sección 4: Políticas de Identidad y Almacenamiento MinIO --}}
                <section id="sec-identidad" class="kt-card scroll-mt-24 mb-5 p-4">
                    <div class="kt-card-header flex flex-wrap items-center justify-between gap-4 p-5">
                        <div class="kt-card-heading">
                            <h2 class="kt-card-title flex items-center gap-2">
                                <span class="flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary text-xs font-bold">4</span>
                                Políticas de Identidad y Almacenamiento (MinIO)
                            </h2>
                            <span class="kt-card-description">
                                Control de correspondencia entre el usuario autenticado y el certificado, más respaldo en bóveda privada.
                            </span>
                        </div>
                        @can('firma_electronica.config.test')
                            <button type="button" data-test-service="minio" class="kt-btn kt-btn-sm kt-btn-outline">
                                <i class="ki-filled ki-cloud-change"></i>
                                <span>Probar conexión MinIO</span>
                            </button>
                        @endcan
                    </div>

                    <div class="kt-card-content p-6 grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="space-y-4">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Validación de identidad</div>
                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_require_rfc_match"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['require_rfc_match'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Exigir coincidencia de RFC</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">El RFC del .cer debe coincidir con el perfil del firmante.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_require_curp_match"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['require_curp_match'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Exigir coincidencia de CURP</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">El CURP del .cer debe coincidir con el perfil del firmante.</span>
                                </div>
                            </label>
                        </div>

                        <div class="space-y-4">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Respaldo en bóveda</div>
                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_store_user_certificates"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['store_user_certificates'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Bóveda de .cer por usuario</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Permite a cada usuario guardar sus certificados públicos en MinIO.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-4 rounded-lg border border-border bg-muted/20 p-4 cursor-pointer hover:bg-muted/35 transition-colors">
                                <input
                                    type="checkbox"
                                    name="firma_electronica_store_timestamp_tokens"
                                    value="1"
                                    class="kt-switch kt-switch-sm mt-0.5 shrink-0"
                                    @checked($settings['store_timestamp_tokens'])
                                >
                                <div>
                                    <span class="block text-xs font-semibold text-mono">Respaldar constancias .tst</span>
                                    <span class="block text-[11px] text-muted-foreground mt-1">Archiva los tokens RFC 3161 emitidos en MinIO.</span>
                                </div>
                            </label>
                        </div>

                        <div class="space-y-4">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Parámetros del entorno</div>
                            <div class="rounded-xl border border-border bg-muted/30 p-4 text-xs space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-muted-foreground">Disco configurado</span>
                                    <span class="inline-flex items-center gap-2">
                                        <code class="font-mono font-semibold text-mono bg-background px-2 py-0.5 rounded border border-border">{{ $settings['storage_disk'] }}</code>
                                        <span class="kt-badge kt-badge-xs kt-badge-outline">privado</span>
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-muted-foreground">Directorio base</span>
                                    <code class="font-mono text-mono bg-background px-2 py-0.5 rounded border border-border">{{ $settings['storage_base_dir'] }}</code>
                                </div>
                                <div class="pt-2 border-t border-border/70 flex items-center justify-between gap-2">
                                    <span class="text-muted-foreground">Límite .cer</span>
                                    <span class="font-mono font-medium text-foreground">{{ $settings['max_cert_size_kb'] }} KB</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-muted-foreground">Límite Bundle CA</span>
                                    <span class="font-mono font-medium text-foreground">{{ $settings['max_ca_bundle_size_kb'] }} KB</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Barra de guardado del formulario principal --}}
                @can('firma_electronica.config.edit')
                    <div class="kt-card mb-5 p-4 flex flex-wrap items-center justify-between gap-4 bg-muted/20">
                        <div class="flex items-center gap-2 text-xs text-muted-foreground">
                            <span id="unsaved-dot" class="hidden size-2 rounded-full bg-warning animate-pulse"></span>
                            <span id="unsaved-label">Los cambios en las secciones 1 a 4 se aplican al pulsar Guardar Configuración.</span>
                        </div>
                        <button type="submit" class="kt-btn kt-btn-primary">
                            <i class="ki-filled ki-check"></i>
                            <span>Guardar Configuración</span>
                        </button>
                    </div>
                @endcan
            </form>

            {{-- Tarjeta independiente: Gestión del Bundle CA en MinIO --}}
            <section id="sec-ca-bundle" class="kt-card scroll-mt-24 mb-5 p-4">
                <div class="kt-card-header flex flex-wrap items-center justify-between gap-4 p-5">
                    <div class="kt-card-heading">
                        <h2 class="kt-card-title flex items-center gap-2">
                            <i class="ki-filled ki-folder-up text-primary text-lg"></i>
                            Bundle de Certificados Raíz / Intermedios CA (MinIO)
                        </h2>
                        <span class="kt-card-description">
                            Archivo PEM/CRT con los certificados de confianza de la Autoridad Certificadora. Esta acción se aplica de inmediato en MinIO.
                        </span>
                    </div>
                    @if ($settings['ca_bundle_path'])
                        <span class="kt-badge kt-badge-sm kt-badge-success">
                            <span class="kt-badge-dot"></span> Bundle activo
                        </span>
                    @else
                        <span class="kt-badge kt-badge-sm kt-badge-warning mb-5">
                            <span class="kt-badge-dot"></span> Sin bundle cargado
                        </span>
                    @endif
                </div>

                <div class="kt-card-content p-6 space-y-6">
                    {{-- Estado actual del bundle --}}
                    <div class="rounded-xl border border-border bg-muted/25 p-4 flex flex-wrap items-center justify-between gap-4 mb-5">
                        @if ($settings['ca_bundle_path'])
                            <div class="flex items-center gap-4 min-w-0">
                                <div class="flex items-center justify-center size-10 rounded-lg bg-success/10 text-success shrink-0">
                                    <i class="ki-filled ki-shield-tick text-lg"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-mono">Ruta almacenada en MinIO</div>
                                    <code class="block text-xs font-mono text-secondary-foreground break-all mt-1">{{ $settings['ca_bundle_path'] }}</code>
                                </div>
                            </div>

                            @can('firma_electronica.config.edit')
                                <form
                                    action="{{ route('admin.firma-electronica.config.ca-bundle.destroy') }}"
                                    method="POST"
                                    data-confirm-delete="¿Eliminar el bundle CA activo de MinIO? Las validaciones de cadena CA fallarán hasta que cargues uno nuevo."
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kt-btn kt-btn-sm kt-btn-destructive kt-btn-outline">
                                        <i class="ki-filled ki-trash"></i>
                                        <span>Eliminar bundle</span>
                                    </button>
                                </form>
                            @endcan
                        @else
                            <div class="flex items-center gap-4 text-sm text-muted-foreground">
                                <div class="flex items-center justify-center size-10 rounded-lg bg-warning/10 text-warning shrink-0">
                                    <i class="ki-filled ki-information-2 text-lg"></i>
                                </div>
                                <div>
                                    <div class="text-xs font-semibold text-mono">No hay ningún bundle CA cargado en MinIO</div>
                                    <div class="text-xs text-muted-foreground mt-1">
                                        Sube un archivo <code class="font-mono">.pem</code>, <code class="font-mono">.crt</code> o <code class="font-mono">.cer</code> (máx. {{ $settings['max_ca_bundle_size_kb'] }} KB) para habilitar la validación de cadena CA.
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Formulario de carga de nuevo bundle --}}
                    @can('firma_electronica.config.edit')
                        <form
                            action="{{ route('admin.firma-electronica.config.ca-bundle.store') }}"
                            method="POST"
                            enctype="multipart/form-data"
                            class="flex flex-col sm:flex-row sm:items-end gap-4"
                        >
                            @csrf
                            <div class="flex-1">
                                <label for="input-ca-bundle" class="block text-xs font-semibold text-foreground mb-2">
                                    {{ $settings['ca_bundle_path'] ? 'Reemplazar bundle CA existente' : 'Cargar nuevo bundle CA' }}
                                    <span class="text-muted-foreground font-normal">(.pem, .crt, .cer — máx. {{ $settings['max_ca_bundle_size_kb'] }} KB)</span>
                                </label>
                                <input
                                    id="input-ca-bundle"
                                    type="file"
                                    name="ca_bundle"
                                    accept=".pem,.crt,.cer"
                                    class="kt-input w-full text-xs mb-5"
                                    required
                                >

                                <div class="flex justify-end">
                                    <button type="submit" class="kt-btn kt-btn-primary shrink-0 ml-auto">
                                        <i class="ki-filled ki-cloud-add"></i>
                                        <span>Subir Bundle PEM</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    @endcan
                </div>
            </section>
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
        const resumenBadge = document.getElementById('diagnostico-resumen-badge');

        // 1. Diagnóstico AJAX de conectividad (construcción segura con nodos DOM)
        document.querySelectorAll('[data-test-service]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const servicio = btn.dataset.testService || 'all';
                const labelSpan = btn.querySelector('span');
                const originalText = labelSpan ? labelSpan.textContent : '';
                btn.disabled = true;
                if (labelSpan) labelSpan.textContent = 'Probando...';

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
                        const items = Object.values(data.resultados);
                        const todosOk = items.length > 0 && items.every((i) => i.exitoso);

                        if (resumenBadge) {
                            resumenBadge.textContent = todosOk ? 'Todo operativo' : 'Requiere atención';
                            resumenBadge.className = 'kt-badge kt-badge-xs ' + (todosOk ? 'kt-badge-success' : 'kt-badge-destructive');
                        }

                        const serviceIcons = {
                            minio: 'ki-data',
                            ca_revocacion: 'ki-shield-tick',
                            tsa: 'ki-time'
                        };

                        items.forEach((item) => {
                            const card = document.createElement('div');
                            card.className = 'kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg';

                            const topRow = document.createElement('div');
                            topRow.className = 'flex items-center justify-between gap-2 mt-4 px-4 sm:px-5';

                            const iconWrap = document.createElement('span');
                            iconWrap.className = 'inline-flex items-center justify-center size-9 sm:size-10 rounded-lg ' + (item.exitoso
                                ? 'bg-green-50 dark:bg-green-950/30 text-green-600'
                                : 'bg-destructive/10 text-destructive');

                            const icon = document.createElement('i');
                            const iconName = serviceIcons[item.servicio] || 'ki-pulse';
                            icon.className = 'ki-filled ' + iconName + ' text-lg sm:text-xl';
                            iconWrap.appendChild(icon);

                            const statusBadge = document.createElement('span');
                            statusBadge.className = 'kt-badge kt-badge-xs shrink-0 ' + (item.exitoso ? 'kt-badge-success' : 'kt-badge-destructive');
                            statusBadge.textContent = item.exitoso ? 'OK' : 'ERROR';

                            topRow.appendChild(iconWrap);
                            topRow.appendChild(statusBadge);

                            const body = document.createElement('div');
                            body.className = 'flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0';

                            const title = document.createElement('span');
                            title.className = 'text-xl sm:text-2xl font-semibold text-mono truncate';
                            title.textContent = item.servicio || 'Servicio';

                            const msgRow = document.createElement('span');
                            msgRow.className = 'text-xs sm:text-sm font-normal text-secondary-foreground leading-snug';
                            msgRow.textContent = item.mensaje || '';

                            const metaParts = [];
                            if (item.endpoint) metaParts.push(item.endpoint);
                            if (item.latencia_ms !== null && item.latencia_ms !== undefined) metaParts.push(item.latencia_ms + ' ms');
                            if (item.http_status) metaParts.push('HTTP ' + item.http_status);

                            body.appendChild(title);
                            body.appendChild(msgRow);

                            if (metaParts.length > 0) {
                                const metaRow = document.createElement('span');
                                metaRow.className = 'text-[11px] font-mono text-muted-foreground break-all mt-0.5';
                                metaRow.textContent = metaParts.join(' · ');
                                body.appendChild(metaRow);
                            }

                            card.appendChild(topRow);
                            card.appendChild(body);

                            lista.appendChild(card);
                        });

                        panel.classList.remove('hidden');
                        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                } catch (_) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error de conexión',
                            text: 'No se pudo ejecutar el diagnóstico de conectividad.'
                        });
                    }
                } finally {
                    btn.disabled = false;
                    if (labelSpan) labelSpan.textContent = originalText;
                }
            });
        });

        // 2. Sincronizar badge de módulo activo en tiempo real
        const switchModulo = document.getElementById('switch-modulo-activo');
        const badgeModulo = document.getElementById('badge-modulo-estado');
        const textoModulo = document.getElementById('badge-modulo-texto');
        if (switchModulo && badgeModulo && textoModulo) {
            switchModulo.addEventListener('change', () => {
                const activo = switchModulo.checked;
                badgeModulo.className = 'kt-badge kt-badge-sm ' + (activo ? 'kt-badge-success' : 'kt-badge-outline');
                textoModulo.textContent = activo ? 'Módulo activo' : 'Módulo inactivo';
            });
        }

        // 3. Atenuar visualmente grupos dependientes sin deshabilitar inputs
        function vincularGrupoVisual(switchId, groupId) {
            const sw = document.getElementById(switchId);
            const grp = document.getElementById(groupId);
            if (!sw || !grp) return;
            sw.addEventListener('change', () => {
                grp.classList.toggle('opacity-60', !sw.checked);
            });
        }
        vincularGrupoVisual('switch-revocation-enabled', 'grupo-revocacion');
        vincularGrupoVisual('switch-timestamp-enabled', 'grupo-tsa');

        // 4. Mostrar/ocultar secretos (Token CA / Contraseña TSA)
        document.querySelectorAll('[data-toggle-secret]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.toggleSecret);
                if (!input) return;
                const isPass = input.type === 'password';
                input.type = isPass ? 'text' : 'password';
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.className = isPass ? 'ki-filled ki-eye-slash text-sm' : 'ki-filled ki-eye text-sm';
                }
            });
        });

        // 5. Al marcar "Limpiar secreto", vaciar y atenuar el input correspondiente
        document.querySelectorAll('[data-clear-target]').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                const target = document.getElementById(checkbox.dataset.clearTarget);
                if (!target) return;
                if (checkbox.checked) {
                    target.value = '';
                    target.classList.add('opacity-50');
                } else {
                    target.classList.remove('opacity-50');
                }
            });
        });

        // 6. Indicador visual de cambios sin guardar en el formulario principal
        const formConfig = document.getElementById('form-firma-config');
        const unsavedDot = document.getElementById('unsaved-dot');
        const unsavedLabel = document.getElementById('unsaved-label');
        if (formConfig && unsavedDot && unsavedLabel) {
            const marcarModificado = () => {
                unsavedDot.classList.remove('hidden');
                unsavedLabel.textContent = 'Tienes cambios sin guardar en la configuración.';
                unsavedLabel.classList.add('text-warning', 'font-medium');
            };
            formConfig.addEventListener('change', marcarModificado);
            formConfig.addEventListener('input', marcarModificado);
        }

        // 7. Confirmación con SweetAlert2 al eliminar el bundle CA
        document.querySelectorAll('form[data-confirm-delete]').forEach((form) => {
            form.addEventListener('submit', (e) => {
                if (form.dataset.confirmed === 'true') return;
                e.preventDefault();
                const mensaje = form.dataset.confirmDelete || '¿Deseas eliminar este recurso?';

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: '¿Eliminar bundle CA?',
                        text: mensaje,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, eliminar',
                        cancelButtonText: 'Cancelar',
                        confirmButtonColor: '#ef4444'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                } else if (window.confirm(mensaje)) {
                    form.dataset.confirmed = 'true';
                    form.submit();
                }
            });
        });
    })();
</script>
@endpush
