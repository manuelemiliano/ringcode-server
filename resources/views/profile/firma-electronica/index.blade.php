@extends('layouts.backend.base')

@push('styles')
<style>
    .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .channel-stats-bg {
        background-image: url('{{ asset('assets/media/images/2600x1600/bg-3.png') }}');
    }
    .dark .channel-stats-bg {
        background-image: url('{{ asset('assets/media/images/2600x1600/bg-3-dark.png') }}');
    }
    #resumen-kpi {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
    }
    @media (min-width: 768px) {
        #resumen-kpi {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
</style>
@endpush

@section('content')
@php
    $totalCertificados = $certificados->count();
    $certificadosVigentes = 0;
    $certificadosAlerta = 0;
    $certificadoPredeterminado = $certificados->firstWhere('es_predeterminado', true);

    foreach ($certificados as $c) {
        $estadoVal = $c->estadoVigencia($alertaDias)->value;
        if ($estadoVal === 'vigente' && $c->estado_revocacion->value !== 'revocado') {
            $certificadosVigentes++;
        } else {
            $certificadosAlerta++;
        }
    }
@endphp

<div class="kt-container-fixed pb-12">
    {{-- Encabezado principal e identidad fiscal --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-b border-border mb-5 p-4">
        <div class="flex items-start gap-4">
            <div class="flex items-center justify-center size-12 rounded-xl bg-primary/10 text-primary shrink-0">
                <i class="ki-filled ki-security-user text-2xl"></i>
            </div>
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-mono">Mi Firma Electrónica</h1>
                <p class="text-sm text-secondary-foreground mt-1 max-w-2xl">
                    Administra tus certificados públicos (<code class="text-xs font-mono px-1 py-0.5 rounded bg-muted">.cer</code>) en tu bóveda privada en MinIO, consulta su vigencia ante la CA y verifica tu llave privada sin almacenarla.
                </p>
            </div>
        </div>

        {{-- Tarjeta de identidad vinculada (RFC / CURP) --}}
        <div class="flex flex-wrap sm:flex-nowrap items-stretch gap-4 shrink-0">
            <div class="flex items-center gap-4 rounded-xl border border-border bg-card p-4 min-w-[176px]">
                <div class="flex items-center justify-center size-8 rounded-lg {{ $usuarioRfc ? 'bg-success/10 text-success' : 'bg-warning/10 text-warning' }} shrink-0">
                    <i class="ki-filled ki-badge text-base"></i>
                </div>
                <div class="min-w-0">
                    <div class="text-[11px] font-medium uppercase tracking-wider text-muted-foreground">RFC vinculado</div>
                    <div class="text-xs font-semibold font-mono text-mono truncate mt-1">
                        {{ $usuarioRfc ?? 'No configurado' }}
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-4 rounded-xl border border-border bg-card p-4 min-w-[196px]">
                <div class="flex items-center justify-center size-8 rounded-lg {{ $usuarioCurp ? 'bg-success/10 text-success' : 'bg-warning/10 text-warning' }} shrink-0">
                    <i class="ki-filled ki-fingerprint-scanning text-base"></i>
                </div>
                <div class="min-w-0">
                    <div class="text-[11px] font-medium uppercase tracking-wider text-muted-foreground">CURP vinculada</div>
                    <div class="text-xs font-semibold font-mono text-mono truncate mt-1">
                        {{ $usuarioCurp ?? 'No configurada' }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Avisos y mensajes de sesión --}}
    <div class="space-y-4 mb-5 p-4">
        {{-- Aviso de privacidad criptográfica --}}
        <div class="rounded-xl border border-primary/25 bg-primary/5 p-4 flex items-start sm:items-center gap-4">
            <div class="flex items-center justify-center size-8 rounded-lg bg-primary/15 text-primary shrink-0">
                <i class="ki-filled ki-shield-tick text-lg"></i>
            </div>
            <div class="text-xs sm:text-sm text-foreground leading-relaxed">
                <strong class="font-semibold text-mono">Privacidad criptográfica garantizada:</strong>
                Solo tu certificado público (<code class="font-mono text-xs px-1 py-0.5 rounded bg-background/80 border border-border">.cer</code>) se resguarda en tu bóveda privada.
                Tu llave privada (<code class="font-mono text-xs px-1 py-0.5 rounded bg-background/80 border border-border">.key</code>) y tu contraseña <strong>jamás</strong> se almacenan en el servidor; cualquier prueba se procesa de forma efímera en memoria.
            </div>
        </div>

        {{-- Mensajes de sesión y validación --}}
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

        @if (session('warning'))
            <div class="rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm text-warning flex items-center justify-between gap-4" role="alert">
                <div class="flex items-center gap-2">
                    <i class="ki-filled ki-information-2 text-lg shrink-0"></i>
                    <span>{{ session('warning') }}</span>
                </div>
                <button type="button" onclick="this.closest('[role=alert]').remove()" class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-warning" aria-label="Cerrar aviso">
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
                            <p class="font-semibold mb-2">Revisa los siguientes campos:</p>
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

    {{-- Resumen KPI --}}
    @if ($totalCertificados > 0)
        @php
            $predeterminadoNombre = $certificadoPredeterminado
                ? ($certificadoPredeterminado->alias ?: ($certificadoPredeterminado->certificado_sujeto_nombre ?: 'Certificado X.509'))
                : 'Sin definir';
        @endphp
        <div id="resumen-kpi" class="grid grid-cols-1 lg:grid-cols-3 gap-3.5 sm:gap-5 items-stretch mb-5">
            <!-- KPI 1: Certificados en bóveda -->
            <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                    <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-primary/10 text-primary">
                        <i class="ki-filled ki-folder text-lg sm:text-xl"></i>
                    </span>
                    <span class="kt-badge kt-badge-xs kt-badge-outline shrink-0">
                        Bóveda
                    </span>
                </div>
                <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                    <span class="text-2xl sm:text-3xl font-semibold text-mono truncate">
                        {{ number_format($totalCertificados) }}
                    </span>
                    <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                        Certificados en bóveda
                    </span>
                </div>
            </div>

            <!-- KPI 2: Vigentes y activos -->
            <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                    <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg {{ $certificadosAlerta > 0 ? 'bg-warning/10 text-warning' : 'bg-green-50 dark:bg-green-950/30 text-green-600' }}">
                        <i class="ki-filled ki-verify text-lg sm:text-xl"></i>
                    </span>
                    <span class="kt-badge kt-badge-xs shrink-0 {{ $certificadosAlerta > 0 ? 'kt-badge-warning' : 'kt-badge-success' }}">
                        {{ $certificadosAlerta > 0 ? $certificadosAlerta . ($certificadosAlerta === 1 ? ' alerta' : ' alertas') : 'OK' }}
                    </span>
                </div>
                <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                    <span class="text-2xl sm:text-3xl font-semibold text-mono truncate">
                        {{ number_format($certificadosVigentes) }}
                    </span>
                    <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                        Vigentes y activos{{ $certificadosAlerta > 0 ? " ({$certificadosAlerta} con alerta)" : '' }}
                    </span>
                </div>
            </div>

            <!-- KPI 3: Predeterminado para firmar -->
            <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                    <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-violet-50 dark:bg-violet-950/30 text-violet-600">
                        <i class="ki-filled ki-star text-lg sm:text-xl"></i>
                    </span>
                    <span class="kt-badge kt-badge-xs shrink-0 {{ $certificadoPredeterminado ? 'kt-badge-success' : 'kt-badge-outline' }}">
                        {{ $certificadoPredeterminado ? 'Activo' : 'Sin definir' }}
                    </span>
                </div>
                <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                    <span class="text-xl sm:text-2xl font-semibold text-mono truncate" title="{{ $predeterminadoNombre }}">
                        {{ $predeterminadoNombre }}
                    </span>
                    <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                        Predeterminado para firmar
                    </span>
                </div>
            </div>
        </div>
    @endif

    {{-- Formulario: Cargar nuevo certificado .cer --}}
    @can('firma_electronica.certificados.manage')
        @if ($storeUserCertificatesEnabled)
            <div class="kt-card mb-5 p-4">
                <div class="kt-card-header">
                    <div class="kt-card-heading">
                        <h2 class="kt-card-title flex items-center gap-2">
                            <i class="ki-filled ki-cloud-add text-primary text-lg"></i>
                            Registrar nuevo certificado público (.cer)
                        </h2>
                        <span class="kt-card-description">
                            Formatos aceptados: .cer, .pem o .crt (máximo {{ $maxCertSizeKb }} KB).
                        </span>
                    </div>
                </div>

                <form
                    id="form-subir-certificado"
                    action="{{ route('firma-electronica.mis-certificados.store') }}"
                    method="POST"
                    enctype="multipart/form-data"
                    class="kt-card-content p-6 space-y-6"
                >
                    @csrf

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        {{-- Dropzone interactivo para archivo .cer --}}
                        <div class="lg:col-span-5">
                            <label for="input-certificado-cer" class="block text-xs font-semibold text-foreground mb-2">
                                Archivo de certificado <span class="text-destructive">*</span>
                            </label>
                            <label
                                id="dropzone-cer"
                                for="input-certificado-cer"
                                class="relative p-5 group flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-border hover:border-primary/60 bg-muted/20 hover:bg-primary/5 p-6 text-center cursor-pointer transition-colors"
                            >
                                <div class="flex items-center justify-center size-10 rounded-lg bg-background border border-border text-primary group-hover:scale-105 transition-transform">
                                    <i class="ki-filled ki-file-up text-lg"></i>
                                </div>
                                <div id="dropzone-cer-label" class="text-xs font-medium text-mono">
                                    Haz clic o arrastra tu archivo <span class="text-primary">.cer</span> aquí
                                </div>
                                <div id="dropzone-cer-meta" class="text-[11px] text-muted-foreground">
                                    Certificado público X.509 — máx. {{ $maxCertSizeKb }} KB
                                </div>
                                <input
                                    id="input-certificado-cer"
                                    type="file"
                                    name="certificado"
                                    accept=".cer,.pem,.crt"
                                    class="sr-only"
                                    required
                                >
                            </label>
                        </div>

                        {{-- RFC, alias y predeterminado --}}
                        <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                            <div class="sm:col-span-2">
                                <label for="input-rfc-usuario" class="block text-xs font-semibold text-foreground mb-2">
                                    RFC del titular
                                    @if ($usuarioRfc)
                                        <span class="text-success font-normal">(vinculado)</span>
                                    @elseif ($requireRfcMatch)
                                        <span class="text-destructive">*</span>
                                    @else
                                        <span class="text-muted-foreground font-normal">(opcional)</span>
                                    @endif
                                </label>
                                @if ($usuarioRfc)
                                    <input
                                        id="input-rfc-usuario"
                                        type="text"
                                        value="{{ $usuarioRfc }}"
                                        readonly
                                        class="kt-input w-full text-sm font-mono uppercase bg-muted/40 text-muted-foreground cursor-not-allowed"
                                    >
                                    <p class="text-[11px] text-muted-foreground mt-1">
                                        RFC actualmente vinculado a tu cuenta. El certificado debe pertenecer a este RFC.
                                    </p>
                                @else
                                    <input
                                        id="input-rfc-usuario"
                                        type="text"
                                        name="rfc"
                                        minlength="12"
                                        maxlength="13"
                                        value="{{ old('rfc') }}"
                                        placeholder="Ej. VECJ880326XXX"
                                        oninput="this.value = this.value.toUpperCase().replace(/[^A-ZÑ&0-9]/g, '')"
                                        class="kt-input w-full text-sm font-mono uppercase"
                                        @if ($requireRfcMatch) required @endif
                                    >
                                    @error('rfc')
                                        <p class="text-[11px] text-destructive mt-1">{{ $message }}</p>
                                    @enderror
                                    <p class="text-[11px] text-muted-foreground mt-1">
                                        Se registrará en tu perfil para validar que coincida con el RFC de tus certificados.
                                    </p>
                                @endif
                            </div>

                            <div class="sm:col-span-2">
                                <label for="input-alias-cer" class="block text-xs font-semibold text-foreground mb-2">
                                    Alias descriptivo <span class="text-muted-foreground font-normal">(opcional)</span>
                                </label>
                                <input
                                    id="input-alias-cer"
                                    type="text"
                                    name="alias"
                                    maxlength="120"
                                    value="{{ old('alias') }}"
                                    placeholder="Ej. e.firma Personal 2026"
                                    class="kt-input w-full text-sm"
                                >
                                <p class="text-[11px] text-muted-foreground mt-1">
                                    Te ayuda a identificar rápidamente este certificado cuando tengas más de uno registrado.
                                </p>
                            </div>

                            <div class="flex items-center justify-between sm:justify-start gap-4 rounded-lg border border-border bg-muted/20 p-4">
                                <label for="input-predeterminado" class="flex items-center gap-2 text-sm text-foreground cursor-pointer select-none">
                                    <input
                                        id="input-predeterminado"
                                        type="checkbox"
                                        name="es_predeterminado"
                                        value="1"
                                        class="kt-switch kt-switch-sm"
                                        checked
                                    >
                                    <div>
                                        <span class="block text-xs font-semibold text-mono">Marcar como predeterminado</span>
                                        <span class="block text-[11px] text-muted-foreground">Se preseleccionará al firmar</span>
                                    </div>
                                </label>
                            </div>

                            <div class="flex sm:justify-end">
                                <button id="btn-submit-cer" type="submit" class="kt-btn kt-btn-primary w-full sm:w-auto">
                                    <i class="ki-filled ki-cloud-add"></i>
                                    <span>Guardar en Bóveda</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @else
            <div class="rounded-xl border border-border bg-muted/30 mb-5 p-4 text-sm text-muted-foreground flex items-center gap-4">
                <i class="ki-filled ki-lock text-base shrink-0"></i>
                <span>El almacenamiento de certificados personales en bóveda está deshabilitado por el administrador del sistema.</span>
            </div>
        @endif
    @endcan

    {{-- Sección de listado de certificados --}}
    <div class="space-y-4 mb-5 p-4">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-base font-semibold text-mono flex items-center gap-2">
                <i class="ki-filled ki-award text-primary text-lg"></i>
                Mis Certificados Registrados
                <span class="kt-badge kt-badge-xs kt-badge-outline">{{ $totalCertificados }}</span>
            </h2>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            @forelse ($certificados as $cert)
                @php
                    $vigencia = $cert->estadoVigencia($alertaDias);
                    $dias = $cert->diasRestantesVigencia();
                    $esRevocado = $cert->estado_revocacion->value === 'revocado';

                    $accentBorder = match (true) {
                        $esRevocado || !in_array($vigencia->value, ['vigente', 'proximo_a_vencer'], true) => 'border-t-destructive',
                        $vigencia->value === 'proximo_a_vencer' => 'border-t-warning',
                        default => 'border-t-success',
                    };

                    $badgeVigencia = match ($vigencia->value) {
                        'vigente' => 'kt-badge-success',
                        'proximo_a_vencer' => 'kt-badge-warning',
                        default => 'kt-badge-destructive',
                    };

                    $badgeRevocacion = match ($cert->estado_revocacion->value) {
                        'revocado' => 'kt-badge-destructive',
                        'valido', 'vigente', 'no_revocado' => 'kt-badge-success kt-badge-outline',
                        default => 'kt-badge-outline',
                    };

                    // Porcentaje visual de vigencia transcurrida
                    $porcentajeVigencia = null;
                    if ($cert->vigente_desde && $cert->vigente_hasta) {
                        $totalSegundos = max(1, $cert->vigente_hasta->timestamp - $cert->vigente_desde->timestamp);
                        $transcurrido = now()->timestamp - $cert->vigente_desde->timestamp;
                        $porcentajeVigencia = (int) max(0, min(100, round(($transcurrido / $totalSegundos) * 100)));
                    }

                    $barraColor = match (true) {
                        $esRevocado || !in_array($vigencia->value, ['vigente', 'proximo_a_vencer'], true) => 'bg-destructive',
                        $vigencia->value === 'proximo_a_vencer' => 'bg-warning',
                        default => 'bg-success',
                    };
                @endphp

                <div class="p-5 kt-card border-t-[3px] {{ $accentBorder }} flex flex-col justify-between overflow-hidden hover:shadow-md transition-shadow">
                    <div class="kt-card-content p-6 space-y-4">
                        {{-- Cabecera de la credencial --}}
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-base font-semibold text-mono truncate">
                                        {{ $cert->alias ?: ($cert->certificado_sujeto_nombre ?: 'Certificado X.509') }}
                                    </h3>
                                    @if ($cert->es_predeterminado)
                                        <span class="kt-badge kt-badge-xs kt-badge-primary">
                                            <i class="ki-filled ki-star text-[10px]"></i> Predeterminado
                                        </span>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2 mt-2">
                                    <span class="text-[11px] text-muted-foreground">Serie:</span>
                                    <code class="text-xs font-mono text-secondary-foreground bg-muted/50 px-2 py-0.5 rounded break-all">
                                        {{ $cert->certificado_serie }}
                                    </code>
                                    <button
                                        type="button"
                                        data-copy-text="{{ $cert->certificado_serie }}"
                                        class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-muted-foreground hover:text-primary"
                                        title="Copiar número de serie"
                                        aria-label="Copiar número de serie"
                                    >
                                        <i class="ki-filled ki-copy text-xs"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-col items-end gap-2 shrink-0">
                                <span class="kt-badge kt-badge-sm {{ $badgeVigencia }}">
                                    <span class="kt-badge-dot"></span>
                                    {{ $vigencia->label() }}@if($vigencia->value === 'proximo_a_vencer') ({{ $dias }} d)@endif
                                </span>
                                <span class="kt-badge kt-badge-xs {{ $badgeRevocacion }}">
                                    CA: {{ $cert->estado_revocacion->label() }}
                                </span>
                            </div>
                        </div>

                        {{-- Metadatos del titular --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl bg-muted/25 border border-border/70 p-4 text-xs">
                            <div class="sm:col-span-2">
                                <span class="block text-[11px] uppercase tracking-wider text-muted-foreground">Titular</span>
                                <span class="font-medium text-mono break-words">{{ $cert->certificado_sujeto_nombre ?: 'N/D' }}</span>
                            </div>
                            <div>
                                <span class="block text-[11px] uppercase tracking-wider text-muted-foreground">RFC</span>
                                <span class="font-mono font-medium text-foreground">{{ $cert->certificado_sujeto_rfc ?: 'N/D' }}</span>
                            </div>
                            <div>
                                <span class="block text-[11px] uppercase tracking-wider text-muted-foreground">CURP</span>
                                <span class="font-mono font-medium text-foreground">{{ $cert->certificado_sujeto_curp ?: 'N/D' }}</span>
                            </div>
                            <div class="sm:col-span-2 flex items-center justify-between pt-2 border-t border-border/60">
                                <span class="text-muted-foreground">Algoritmo de llave pública</span>
                                <span class="kt-badge kt-badge-xs kt-badge-outline font-mono">{{ $cert->algoritmo_llave_publica ?: 'RSA' }}</span>
                            </div>
                        </div>

                        {{-- Línea de tiempo de vigencia --}}
                        <div class="space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-muted-foreground">
                                    Vigente desde: <strong class="text-foreground font-mono">{{ $cert->vigente_desde?->format('Y-m-d') ?? 'N/D' }}</strong>
                                </span>
                                <span class="text-muted-foreground">
                                    Hasta: <strong class="text-foreground font-mono">{{ $cert->vigente_hasta?->format('Y-m-d') ?? 'N/D' }}</strong>
                                </span>
                            </div>
                            @if ($porcentajeVigencia !== null)
                                <div class="w-full h-1.5 rounded-full bg-muted overflow-hidden" title="{{ $porcentajeVigencia }}% del periodo de vigencia transcurrido">
                                    <div class="h-full rounded-full {{ $barraColor }} transition-all" style="width: {{ $porcentajeVigencia }}%"></div>
                                </div>
                            @endif
                            @if ($dias !== null)
                                <div class="text-[11px] text-muted-foreground text-right">
                                    @if ($dias > 0)
                                        Restan <strong class="text-foreground">{{ $dias }} días</strong> de vigencia
                                    @elseif ($dias === 0)
                                        <strong class="text-warning">Vence hoy</strong>
                                    @else
                                        <strong class="text-destructive">Vencido hace {{ abs($dias) }} días</strong>
                                    @endif
                                </div>
                            @endif
                        </div>

                        {{-- Última verificación CA --}}
                        @if ($cert->ultima_verificacion_en)
                            <div class="flex items-start gap-2 rounded-lg bg-muted/30 px-4 py-2 text-[11px] text-muted-foreground">
                                <i class="ki-filled ki-time text-xs mt-0.5 shrink-0"></i>
                                <span>
                                    <strong class="text-foreground">Última verificación CA:</strong>
                                    {{ $cert->ultima_verificacion_en->format('Y-m-d H:i') }}
                                    @if ($cert->detalle_ultima_verificacion)
                                        — {{ $cert->detalle_ultima_verificacion }}
                                    @endif
                                </span>
                            </div>
                        @endif
                    </div>

                    {{-- Footer de acciones --}}
                    <div class="border-t border-border px-6 py-4 bg-muted/20 flex flex-wrap items-center justify-between gap-4">
                        <div class="flex flex-wrap items-center gap-2">
                            @can('firma_electronica.certificados.verify')
                                <form action="{{ route('firma-electronica.mis-certificados.verify', $cert) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="kt-btn kt-btn-xs kt-btn-outline">
                                        <i class="ki-filled ki-shield-search"></i>
                                        Verificar ante CA
                                    </button>
                                </form>

                                <button
                                    type="button"
                                    data-open-test-key
                                    data-action="{{ route('firma-electronica.mis-certificados.test-key', $cert) }}"
                                    data-serie="{{ $cert->certificado_serie }}"
                                    data-alias="{{ $cert->alias ?: ($cert->certificado_sujeto_nombre ?: 'Certificado X.509') }}"
                                    class="kt-btn kt-btn-xs kt-btn-outline"
                                >
                                    <i class="ki-filled ki-key"></i>
                                    Probar llave (.key)
                                </button>
                            @endcan
                        </div>

                        <div class="flex items-center gap-2">
                            @can('firma_electronica.certificados.manage')
                                @if (! $cert->es_predeterminado)
                                    <form action="{{ route('firma-electronica.mis-certificados.default', $cert) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="kt-btn kt-btn-xs kt-btn-ghost text-primary" title="Establecer como certificado predeterminado">
                                            <i class="ki-filled ki-star"></i>
                                            Predeterminado
                                        </button>
                                    </form>
                                @endif

                                <form
                                    action="{{ route('firma-electronica.mis-certificados.destroy', $cert) }}"
                                    method="POST"
                                    class="inline"
                                    data-confirm-delete="¿Eliminar este certificado de tu bóveda personal y de MinIO?"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive kt-btn-outline" title="Eliminar certificado">
                                        <i class="ki-filled ki-trash"></i>
                                        Eliminar
                                    </button>
                                </form>
                            @endcan
                        </div>
                    </div>
                </div>
            @empty
                <div class="xl:col-span-2 kt-card p-12 text-center p-5">
                    <div class="mx-auto flex items-center justify-center size-12 rounded-2xl bg-primary/10 text-primary mb-4">
                        <i class="ki-filled ki-security-user text-2xl"></i>
                    </div>
                    <h3 class="text-base font-semibold text-mono">Tu bóveda de certificados está vacía</h3>
                    <p class="text-sm text-muted-foreground mt-2 max-w-md mx-auto">
                        Aún no tienes certificados registrados en tu bóveda personal. Sube tu archivo <code class="font-mono text-xs">.cer</code> en el formulario superior para agilizar tus firmas electrónicas.
                    </p>
                </div>
            @endforelse
        </div>
    </div>
</div>

{{-- Modal efímero para probar correspondencia .key --}}
<div
    id="modal-probar-llave"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="modal-probar-llave-title"
>
    <div class="w-full max-w-md rounded-2xl border border-border bg-background text-foreground shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between border-b border-border px-6 py-4 bg-muted/20">
            <div class="flex items-center gap-4">
                <div class="flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary">
                    <i class="ki-filled ki-key text-base"></i>
                </div>
                <div>
                    <h3 id="modal-probar-llave-title" class="text-sm font-semibold text-mono">Probar llave privada (.key)</h3>
                    <p id="test-key-alias" class="text-[11px] text-muted-foreground truncate max-w-[260px]"></p>
                </div>
            </div>
            <button type="button" onclick="cerrarModalProbarLlave()" class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost" aria-label="Cerrar modal">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>

        <form id="form-probar-llave" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf

            <div class="rounded-lg border border-border bg-muted/30 p-4 text-xs text-muted-foreground space-y-2">
                <div>Certificado serie: <code id="test-key-serie" class="font-mono text-mono font-semibold break-all"></code></div>
                <div class="flex items-center gap-2 text-[11px]">
                    <i class="ki-filled ki-shield-tick text-primary"></i>
                    <span>Validación efímera en memoria; tu llave jamás se guarda.</span>
                </div>
            </div>

            {{-- Resultado inline AJAX --}}
            <div id="test-key-feedback" class="hidden rounded-lg border p-4 text-xs flex items-start gap-2"></div>

            <div>
                <label for="input-llave-privada" class="block text-xs font-semibold text-foreground mb-2">
                    Archivo de llave privada (.key) <span class="text-destructive">*</span>
                </label>
                <div class="relative flex items-center gap-3 rounded-lg border border-border bg-muted/20 p-2">
                    <label
                        for="input-llave-privada"
                        class="kt-btn kt-btn-xs kt-btn-outline shrink-0 cursor-pointer"
                    >
                        <i class="ki-filled ki-file-up"></i>
                        <span>Seleccionar archivo</span>
                    </label>
                    <span id="llave-privada-filename" class="text-xs text-muted-foreground truncate">
                        Ningún archivo seleccionado
                    </span>
                    <input
                        id="input-llave-privada"
                        type="file"
                        name="llave_privada"
                        accept=".key,.pem"
                        class="sr-only"
                        required
                    >
                </div>
            </div>

            <div>
                <label for="input-contrasena-llave" class="block text-xs font-semibold text-foreground mb-2">
                    Contraseña de la llave privada <span class="text-destructive">*</span>
                </label>
                <div class="relative">
                    <input
                        id="input-contrasena-llave"
                        type="password"
                        name="contrasena_llave"
                        autocomplete="off"
                        placeholder="Ingresa la contraseña de tu e.firma"
                        class="kt-input w-full text-sm pr-10"
                        required
                    >
                    <button
                        type="button"
                        data-toggle-password="input-contrasena-llave"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground hover:text-foreground"
                        aria-label="Mostrar u ocultar contraseña"
                    >
                        <i class="ki-filled ki-eye text-sm"></i>
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-4 border-t border-border">
                <button type="button" onclick="cerrarModalProbarLlave()" class="kt-btn kt-btn-sm kt-btn-outline">
                    Cancelar
                </button>
                <button id="btn-submit-test-key" type="submit" class="kt-btn kt-btn-sm kt-btn-primary">
                    <i class="ki-filled ki-check-circle"></i>
                    <span>Validar correspondencia</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const modal = document.getElementById('modal-probar-llave');
        const formTestKey = document.getElementById('form-probar-llave');
        const serieEl = document.getElementById('test-key-serie');
        const aliasEl = document.getElementById('test-key-alias');
        const feedbackEl = document.getElementById('test-key-feedback');
        const btnSubmitTestKey = document.getElementById('btn-submit-test-key');
        const inputLlavePrivada = document.getElementById('input-llave-privada');
        const labelLlavePrivada = document.getElementById('llave-privada-filename');

        function resetLabelLlavePrivada() {
            if (!labelLlavePrivada) return;
            labelLlavePrivada.textContent = 'Ningún archivo seleccionado';
            labelLlavePrivada.className = 'text-xs text-muted-foreground truncate';
        }

        if (inputLlavePrivada && labelLlavePrivada) {
            inputLlavePrivada.addEventListener('change', () => {
                const file = inputLlavePrivada.files && inputLlavePrivada.files[0];
                if (file) {
                    labelLlavePrivada.textContent = file.name;
                    labelLlavePrivada.className = 'text-xs text-mono font-medium truncate';
                } else {
                    resetLabelLlavePrivada();
                }
            });
        }

        window.cerrarModalProbarLlave = function () {
            if (formTestKey) formTestKey.reset();
            resetLabelLlavePrivada();
            if (feedbackEl) {
                feedbackEl.classList.add('hidden');
                feedbackEl.innerHTML = '';
            }
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        };

        // Abrir modal de prueba de llave privada
        document.querySelectorAll('[data-open-test-key]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (formTestKey) {
                    formTestKey.reset();
                    formTestKey.action = btn.dataset.action || '';
                }
                resetLabelLlavePrivada();
                if (serieEl) serieEl.textContent = btn.dataset.serie || '';
                if (aliasEl) aliasEl.textContent = btn.dataset.alias || '';
                if (feedbackEl) {
                    feedbackEl.classList.add('hidden');
                    feedbackEl.innerHTML = '';
                }
                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }
            });
        });

        // Cerrar modal con ESC o clic en el backdrop
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                window.cerrarModalProbarLlave();
            }
        });

        if (modal) {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    window.cerrarModalProbarLlave();
                }
            });
        }

        // Validación AJAX en el modal para respuesta inmediata sin perder contexto
        if (formTestKey) {
            formTestKey.addEventListener('submit', async (e) => {
                if (!window.fetch || !formTestKey.action) return;
                e.preventDefault();

                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const formData = new FormData(formTestKey);

                if (btnSubmitTestKey) {
                    btnSubmitTestKey.disabled = true;
                    btnSubmitTestKey.querySelector('span').textContent = 'Validando...';
                }

                try {
                    const response = await fetch(formTestKey.action, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json'
                        },
                        body: formData
                    });

                    const data = await response.json().catch(() => ({}));
                    const esValida = response.ok && data.valida === true;
                    const mensaje = data.mensaje || (esValida
                        ? 'La llave privada y la contraseña corresponden exactamente a este certificado.'
                        : 'No fue posible validar la llave privada. Verifica el archivo y la contraseña.');

                    if (feedbackEl) {
                        feedbackEl.className = 'rounded-lg border p-4 text-xs flex items-start gap-2 ' + (esValida
                            ? 'border-success/40 bg-success/10 text-success'
                            : 'border-destructive/40 bg-destructive/10 text-destructive');
                        feedbackEl.innerHTML = '';
                        const icon = document.createElement('i');
                        icon.className = (esValida ? 'ki-filled ki-check-circle' : 'ki-filled ki-cross-circle') + ' text-sm shrink-0 mt-0.5';
                        const text = document.createElement('span');
                        text.textContent = mensaje;
                        feedbackEl.appendChild(icon);
                        feedbackEl.appendChild(text);
                    }

                    if (esValida) {
                        const passInput = document.getElementById('input-contrasena-llave');
                        if (passInput) passInput.value = '';
                    }
                } catch (_) {
                    formTestKey.submit();
                } finally {
                    if (btnSubmitTestKey) {
                        btnSubmitTestKey.disabled = false;
                        btnSubmitTestKey.querySelector('span').textContent = 'Validar correspondencia';
                    }
                }
            });
        }

        // Toggle mostrar/ocultar contraseña
        document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.togglePassword);
                if (!input) return;
                const isPass = input.type === 'password';
                input.type = isPass ? 'text' : 'password';
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.className = isPass ? 'ki-filled ki-eye-slash text-sm' : 'ki-filled ki-eye text-sm';
                }
            });
        });

        // Dropzone interactivo para certificado .cer
        const inputCer = document.getElementById('input-certificado-cer');
        const dropzoneCer = document.getElementById('dropzone-cer');
        const labelCer = document.getElementById('dropzone-cer-label');
        const metaCer = document.getElementById('dropzone-cer-meta');
        const maxKb = @json($maxCertSizeKb);

        function actualizarDropzoneCer(file) {
            if (!file || !labelCer || !metaCer) return;
            const sizeKb = Math.max(1, Math.round(file.size / 1024));
            labelCer.textContent = file.name;
            if (sizeKb > maxKb) {
                metaCer.textContent = sizeKb + ' KB — excede el límite permitido de ' + maxKb + ' KB';
                metaCer.className = 'text-[11px] font-medium text-destructive';
            } else {
                metaCer.textContent = sizeKb + ' KB — listo para guardar en bóveda';
                metaCer.className = 'text-[11px] font-medium text-success';
            }
        }

        if (inputCer && dropzoneCer) {
            inputCer.addEventListener('change', () => {
                if (inputCer.files && inputCer.files[0]) {
                    actualizarDropzoneCer(inputCer.files[0]);
                }
            });

            ['dragenter', 'dragover'].forEach((evt) => {
                dropzoneCer.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzoneCer.classList.add('border-primary', 'bg-primary/5');
                });
            });

            ['dragleave', 'drop'].forEach((evt) => {
                dropzoneCer.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzoneCer.classList.remove('border-primary', 'bg-primary/5');
                });
            });

            dropzoneCer.addEventListener('drop', (e) => {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    inputCer.files = e.dataTransfer.files;
                    actualizarDropzoneCer(e.dataTransfer.files[0]);
                }
            });
        }

        // Copiar número de serie al portapapeles
        document.querySelectorAll('[data-copy-text]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const text = btn.dataset.copyText || '';
                if (!text || !navigator.clipboard) return;
                try {
                    await navigator.clipboard.writeText(text);
                    const icon = btn.querySelector('i');
                    if (icon) {
                        const prev = icon.className;
                        icon.className = 'ki-filled ki-check text-xs text-success';
                        setTimeout(() => { icon.className = prev; }, 1600);
                    }
                } catch (_) {}
            });
        });

        // Confirmación amigable con SweetAlert2 al eliminar (fallback a confirm nativo)
        document.querySelectorAll('form[data-confirm-delete]').forEach((form) => {
            form.addEventListener('submit', (e) => {
                if (form.dataset.confirmed === 'true') return;
                e.preventDefault();
                const mensaje = form.dataset.confirmDelete || '¿Deseas eliminar este registro?';

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: '¿Eliminar certificado?',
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
