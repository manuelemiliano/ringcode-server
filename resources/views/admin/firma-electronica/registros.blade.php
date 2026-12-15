@extends('layouts.backend.base')

@push('custom_css')
    <style>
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
    $filtrosActivos = collect($filtros)->filter(fn ($v) => filled($v));
    $filtrosActivosCount = $filtrosActivos->count();

    $paginaItems = $registros->getCollection();
    $enPaginaCount = $paginaItems->count();
    $revocadosEnPagina = $paginaItems->filter(fn ($r) => $r->estado_revocacion->value === 'revocado')->count();
    $conTsaEnPagina = $paginaItems->filter(fn ($r) => $r->sello_tiempo_en !== null)->count();
@endphp

<div class="kt-container-fixed pb-12">
    {{-- Encabezado principal --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-b border-border mb-5 p-4">
        <div class="flex items-start gap-4">
            <div class="flex items-center justify-center size-12 rounded-xl bg-primary/10 text-primary shrink-0">
                <i class="ki-filled ki-document text-2xl"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight text-mono">Bitácora de Firmas Electrónicas</h1>
                    <span class="kt-badge kt-badge-sm kt-badge-outline font-mono">
                        {{ number_format($registros->total()) }} {{ $registros->total() === 1 ? 'registro' : 'registros' }}
                    </span>
                </div>
                <p class="text-sm text-secondary-foreground mt-1 max-w-2xl">
                    Consulta las evidencias criptográficas emitidas y ejecuta verificación en vivo de integridad, vigencia y revocación ante la CA.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @can('firma_electronica.config.view')
                <a href="{{ route('admin.firma-electronica.config.index') }}" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-setting-2"></i>
                    <span>Configuración CA / TSA</span>
                </a>
            @endcan
        </div>
    </div>

    {{-- Resumen KPI --}}
    <div id="resumen-kpi" class="grid grid-cols-1 lg:grid-cols-3 gap-3.5 sm:gap-5 items-stretch mb-5">
        <!-- KPI 1: Total de evidencias -->
        <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
            <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-primary/10 text-primary">
                    <i class="ki-filled ki-archive text-lg sm:text-xl"></i>
                </span>
                <span class="kt-badge kt-badge-xs kt-badge-outline shrink-0">
                    {{ $filtrosActivosCount > 0 ? $filtrosActivosCount . ' ' . ($filtrosActivosCount === 1 ? 'filtro' : 'filtros') : 'Bitácora' }}
                </span>
            </div>
            <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                <span class="text-2xl sm:text-3xl font-semibold text-mono truncate">
                    {{ number_format($registros->total()) }}
                </span>
                <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                    Total de evidencias
                    @if ($filtrosActivosCount > 0)
                        ({{ $filtrosActivosCount }} {{ $filtrosActivosCount === 1 ? 'filtro activo' : 'filtros activos' }})
                    @endif
                </span>
            </div>
        </div>

        <!-- KPI 2: Estado en esta página -->
        <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
            <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg {{ $revocadosEnPagina > 0 ? 'bg-destructive/10 text-destructive' : 'bg-green-50 dark:bg-green-950/30 text-green-600' }}">
                    <i class="ki-filled ki-shield-tick text-lg sm:text-xl"></i>
                </span>
                <span class="kt-badge kt-badge-xs shrink-0 {{ $revocadosEnPagina > 0 ? 'kt-badge-destructive' : 'kt-badge-success' }}">
                    {{ $revocadosEnPagina > 0 ? $revocadosEnPagina . ' rev.' : 'OK' }}
                </span>
            </div>
            <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                <span class="text-2xl sm:text-3xl font-semibold text-mono truncate">
                    {{ number_format($enPaginaCount - $revocadosEnPagina) }}
                </span>
                <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                    Estado en página (sin revocación{{ $revocadosEnPagina > 0 ? " · {$revocadosEnPagina} rev." : '' }})
                </span>
            </div>
        </div>

        <!-- KPI 3: Con sello de tiempo TSA -->
        <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
            <div class="flex items-center justify-between gap-2 mt-4 px-4 sm:px-5">
                <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-violet-50 dark:bg-violet-950/30 text-violet-600">
                    <i class="ki-filled ki-time text-lg sm:text-xl"></i>
                </span>
                <span class="kt-badge kt-badge-xs kt-badge-outline shrink-0">
                    {{ $enPaginaCount > 0 ? round(($conTsaEnPagina / $enPaginaCount) * 100) : 0 }}%
                </span>
            </div>
            <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5 min-w-0">
                <span class="text-2xl sm:text-3xl font-semibold text-mono truncate">
                    {{ number_format($conTsaEnPagina) }}
                </span>
                <span class="text-xs sm:text-sm font-normal text-secondary-foreground leading-snug">
                    Con sello de tiempo TSA (de {{ $enPaginaCount }} en página)
                </span>
            </div>
        </div>
    </div>

    {{-- Filtros de búsqueda --}}
    <section class="kt-card mb-5 p-4" aria-label="Filtros de bitácora">
        <div class="kt-card-header flex flex-wrap items-center justify-between gap-4">
            <div class="kt-card-heading">
                <h2 class="kt-card-title flex items-center gap-2">
                    <i class="ki-filled ki-filter text-primary text-lg"></i>
                    Filtros de búsqueda
                </h2>
                <span class="kt-card-description">
                    Acota las evidencias por contexto, RFC del firmante, número de serie, revocación o rango de fechas.
                </span>
            </div>
            @if ($filtrosActivosCount > 0)
                <span class="kt-badge kt-badge-sm kt-badge-primary kt-badge-outline">
                    {{ $filtrosActivosCount }} {{ $filtrosActivosCount === 1 ? 'filtro aplicado' : 'filtros aplicados' }}
                </span>
            @endif
        </div>

        <form method="GET" action="{{ route('admin.firma-electronica.registros.index') }}" class="kt-card-content p-6 space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-5">
                <div>
                    <label for="filtro-contexto" class="block text-xs font-semibold text-foreground mb-2">Contexto</label>
                    <select id="filtro-contexto" name="contexto" class="kt-select w-full text-sm">
                        <option value="">Todos</option>
                        @foreach ($contextos as $ctx)
                            <option value="{{ $ctx }}" @selected($filtros['contexto'] === $ctx)>{{ $ctx }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filtro-rfc" class="block text-xs font-semibold text-foreground mb-2">RFC</label>
                    <input
                        id="filtro-rfc"
                        type="text"
                        name="rfc"
                        value="{{ $filtros['rfc'] }}"
                        placeholder="Ej. XAXX010101000"
                        class="kt-input w-full text-sm font-mono uppercase"
                    >
                </div>

                <div>
                    <label for="filtro-serie" class="block text-xs font-semibold text-foreground mb-2">Serie Certificado</label>
                    <input
                        id="filtro-serie"
                        type="text"
                        name="serie"
                        value="{{ $filtros['serie'] }}"
                        placeholder="Número de serie"
                        class="kt-input w-full text-sm font-mono"
                    >
                </div>

                <div>
                    <label for="filtro-revocacion" class="block text-xs font-semibold text-foreground mb-2">Revocación</label>
                    <select id="filtro-revocacion" name="estado_revocacion" class="kt-select w-full text-sm">
                        <option value="">Todos</option>
                        @foreach ($estadosRevocacion as $estado)
                            <option value="{{ $estado->value }}" @selected($filtros['estado_revocacion'] === $estado->value)>{{ $estado->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filtro-fecha-desde" class="block text-xs font-semibold text-foreground mb-2">Desde</label>
                    <input
                        id="filtro-fecha-desde"
                        type="date"
                        name="fecha_desde"
                        value="{{ $filtros['fecha_desde'] }}"
                        class="kt-input w-full text-sm"
                    >
                </div>

                <div>
                    <label for="filtro-fecha-hasta" class="block text-xs font-semibold text-foreground mb-2">Hasta</label>
                    <input
                        id="filtro-fecha-hasta"
                        type="date"
                        name="fecha_hasta"
                        value="{{ $filtros['fecha_hasta'] }}"
                        class="kt-input w-full text-sm"
                    >
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 pt-4 border-t border-border">
                <div class="text-xs text-muted-foreground">
                    @if ($filtrosActivosCount > 0)
                        Mostrando resultados filtrados. Puedes restablecer la vista para consultar toda la bitácora.
                    @else
                        Sin filtros activos. Se muestran las firmas más recientes primero.
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.firma-electronica.registros.index') }}" class="kt-btn kt-btn-sm kt-btn-outline">
                        <i class="ki-filled ki-arrows-circle"></i>
                        <span>Limpiar</span>
                    </a>
                    <button type="submit" class="kt-btn kt-btn-sm kt-btn-primary">
                        <i class="ki-filled ki-magnifier"></i>
                        <span>Filtrar</span>
                    </button>
                </div>
            </div>
        </form>
    </section>

    {{-- Resultado de verificación en vivo --}}
    <div id="verificacion-resultado" class="hidden kt-card overflow-hidden mb-5 p-4" role="status" aria-live="polite">
        <div id="verificacion-header" class="kt-card-header flex items-center justify-between gap-4">
            <div class="flex items-center gap-2 min-w-0">
                <i id="verificacion-icono" class="ki-filled ki-shield-tick text-lg shrink-0"></i>
                <h2 id="verificacion-titulo" class="kt-card-title text-sm truncate">Resultado de verificación en vivo</h2>
                <span id="verificacion-badge" class="kt-badge kt-badge-xs"></span>
            </div>
            <button
                type="button"
                id="btn-cerrar-verificacion"
                class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost shrink-0"
                aria-label="Cerrar resultado de verificación"
            >
                <i class="ki-filled ki-cross text-xs"></i>
            </button>
        </div>
        <div class="kt-card-content p-6 space-y-4">
            <p id="verificacion-mensaje" class="text-sm text-foreground leading-relaxed"></p>
            <div id="verificacion-detalles" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs"></div>
        </div>
    </div>

    {{-- Tabla de registros --}}
    <section class="kt-card overflow-hidden mb-5 p-4" aria-label="Listado de registros de firma electrónica">
        <div class="kt-card-header flex flex-wrap items-center justify-between gap-4">
            <div class="kt-card-heading">
                <h2 class="kt-card-title flex items-center gap-2">
                    <i class="ki-filled ki-shield-search text-primary text-lg"></i>
                    Evidencias criptográficas registradas
                </h2>
                <span class="kt-card-description">
                    @if ($registros->total() > 0)
                        Mostrando {{ $registros->firstItem() }}–{{ $registros->lastItem() }} de {{ number_format($registros->total()) }} evidencias emitidas.
                    @else
                        Sin evidencias para los criterios actuales.
                    @endif
                </span>
            </div>
        </div>

        <div class="kt-card-table kt-scrollable-x-auto">
            <table class="kt-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="whitespace-nowrap">Fecha / UUID</th>
                        <th class="whitespace-nowrap">Contexto</th>
                        <th>Firmante / RFC</th>
                        <th class="whitespace-nowrap">Serie Certificado</th>
                        <th class="whitespace-nowrap">Algoritmo / Modo</th>
                        <th class="whitespace-nowrap">Revocación</th>
                        <th class="text-end whitespace-nowrap">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($registros as $registro)
                        @php
                            $badgeRevocacion = match ($registro->estado_revocacion->value) {
                                'revocado' => 'kt-badge-destructive',
                                'vigente' => 'kt-badge-success',
                                'desconocido' => 'kt-badge-warning',
                                default => 'kt-badge-outline',
                            };
                        @endphp
                        <tr data-row-uuid="{{ $registro->uuid }}" class="transition-colors">
                            <td class="whitespace-nowrap align-top">
                                <div class="text-xs font-medium text-mono">
                                    {{ $registro->firmado_en?->format('Y-m-d H:i:s') ?? 'N/D' }}
                                </div>
                                <div class="flex items-center gap-1 mt-1">
                                    <code class="text-[11px] font-mono text-muted-foreground" title="{{ $registro->uuid }}">
                                        {{ \Illuminate\Support\Str::limit($registro->uuid, 18, '…') }}
                                    </code>
                                    <button
                                        type="button"
                                        data-copy-text="{{ $registro->uuid }}"
                                        class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-muted-foreground hover:text-primary"
                                        title="Copiar UUID completo"
                                        aria-label="Copiar UUID completo"
                                    >
                                        <i class="ki-filled ki-copy text-xs"></i>
                                    </button>
                                </div>
                            </td>

                            <td class="align-top">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="kt-badge kt-badge-sm kt-badge-outline">{{ $registro->contexto }}</span>
                                    @if ($registro->sello_tiempo_en)
                                        <span
                                            class="kt-badge kt-badge-xs kt-badge-info kt-badge-outline"
                                            title="Sello de tiempo TSA: {{ $registro->sello_tiempo_en->format('Y-m-d H:i:s') }}"
                                        >
                                            <i class="ki-filled ki-time text-[10px]"></i> TSA
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <td class="align-top">
                                <div class="font-medium text-mono leading-snug">
                                    {{ $registro->certificado_sujeto_nombre ?: 'N/D' }}
                                </div>
                                <div class="text-xs font-mono text-muted-foreground mt-1">
                                    {{ $registro->certificado_sujeto_rfc ?: 'Sin RFC' }}
                                </div>
                            </td>

                            <td class="align-top whitespace-nowrap">
                                <div class="flex items-center gap-1">
                                    <code class="font-mono text-xs text-secondary-foreground bg-muted/50 px-2 py-1 rounded">
                                        {{ $registro->certificado_serie }}
                                    </code>
                                    <button
                                        type="button"
                                        data-copy-text="{{ $registro->certificado_serie }}"
                                        class="kt-btn kt-btn-xs kt-btn-icon kt-btn-ghost text-muted-foreground hover:text-primary"
                                        title="Copiar número de serie"
                                        aria-label="Copiar número de serie"
                                    >
                                        <i class="ki-filled ki-copy text-xs"></i>
                                    </button>
                                </div>
                            </td>

                            <td class="align-top whitespace-nowrap">
                                <div class="text-xs font-mono font-medium text-foreground">
                                    {{ $registro->algoritmo instanceof \BackedEnum ? $registro->algoritmo->value : $registro->algoritmo }}
                                </div>
                                <div class="text-[11px] text-muted-foreground mt-1" title="{{ $registro->modo_firma->label() }}">
                                    {{ $registro->modo_firma->value }}
                                </div>
                            </td>

                            <td class="align-top whitespace-nowrap">
                                <span class="kt-badge kt-badge-sm {{ $badgeRevocacion }}">
                                    <span class="kt-badge-dot"></span>
                                    {{ $registro->estado_revocacion->label() }}
                                </span>
                            </td>

                            <td class="text-end align-top whitespace-nowrap">
                                <button
                                    type="button"
                                    data-verify-uuid="{{ $registro->uuid }}"
                                    data-verify-url="{{ route('admin.firma-electronica.registros.verify', ['uuid' => $registro->uuid]) }}"
                                    class="kt-btn kt-btn-xs kt-btn-outline"
                                >
                                    <i class="ki-filled ki-shield-search"></i>
                                    <span>Verificar</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <div class="mx-auto flex items-center justify-center size-12 rounded-2xl bg-muted text-muted-foreground mb-4">
                                    <i class="ki-filled ki-document text-2xl"></i>
                                </div>
                                <div class="text-sm font-semibold text-mono">
                                    No se encontraron registros de firma electrónica
                                </div>
                                <p class="text-xs text-muted-foreground mt-1 max-w-md mx-auto">
                                    @if ($filtrosActivosCount > 0)
                                        Ninguna evidencia coincide con los filtros aplicados. Intenta ampliar el rango de fechas o limpiar la búsqueda.
                                    @else
                                        Aún no se han emitido evidencias de firma electrónica en el sistema.
                                    @endif
                                </p>
                                @if ($filtrosActivosCount > 0)
                                    <div class="mt-4">
                                        <a href="{{ route('admin.firma-electronica.registros.index') }}" class="kt-btn kt-btn-sm kt-btn-outline">
                                            <i class="ki-filled ki-arrows-circle"></i>
                                            <span>Limpiar filtros</span>
                                        </a>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($registros->hasPages())
            <div class="px-6 py-4 border-t border-border bg-muted/10">
                {{ $registros->links() }}
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const box = document.getElementById('verificacion-resultado');
        const headerEl = document.getElementById('verificacion-header');
        const iconEl = document.getElementById('verificacion-icono');
        const titleEl = document.getElementById('verificacion-titulo');
        const badgeEl = document.getElementById('verificacion-badge');
        const msgEl = document.getElementById('verificacion-mensaje');
        const detallesEl = document.getElementById('verificacion-detalles');
        const btnCerrar = document.getElementById('btn-cerrar-verificacion');

        let ultimaFilaActiva = null;

        if (btnCerrar && box) {
            btnCerrar.addEventListener('click', () => {
                box.classList.add('hidden');
                if (ultimaFilaActiva) {
                    ultimaFilaActiva.classList.remove('bg-primary/5');
                    ultimaFilaActiva = null;
                }
            });
        }

        function crearMetaCard(etiqueta, valor, esMono) {
            const card = document.createElement('div');
            card.className = 'rounded-lg border border-border bg-muted/25 p-4';

            const label = document.createElement('div');
            label.className = 'text-[11px] font-medium uppercase tracking-wider text-muted-foreground';
            label.textContent = etiqueta;

            const value = document.createElement('div');
            value.className = 'text-xs font-semibold text-mono mt-1 break-all' + (esMono ? ' font-mono' : '');
            value.textContent = valor || 'N/D';

            card.appendChild(label);
            card.appendChild(value);
            return card;
        }

        document.querySelectorAll('[data-verify-url]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const labelSpan = btn.querySelector('span');
                const originalText = labelSpan ? labelSpan.textContent : 'Verificar';
                btn.disabled = true;
                if (labelSpan) labelSpan.textContent = 'Verificando...';

                const row = btn.closest('tr');
                if (ultimaFilaActiva) {
                    ultimaFilaActiva.classList.remove('bg-primary/5');
                }
                if (row) {
                    row.classList.add('bg-primary/5');
                    ultimaFilaActiva = row;
                }

                try {
                    const res = await fetch(btn.dataset.verifyUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json'
                        }
                    });
                    const data = await res.json().catch(() => ({}));
                    const esValida = Boolean(data.valida);

                    if (box && headerEl && iconEl && titleEl && badgeEl && msgEl && detallesEl) {
                        box.className = 'kt-card overflow-hidden ' + (esValida ? 'border-success/40' : 'border-destructive/40');
                        headerEl.className = 'kt-card-header flex items-center justify-between gap-4 ' + (esValida ? 'bg-success/10' : 'bg-destructive/10');
                        iconEl.className = (esValida ? 'ki-filled ki-shield-tick text-success' : 'ki-filled ki-cross-circle text-destructive') + ' text-lg shrink-0';
                        titleEl.textContent = esValida ? 'Verificación criptográfica exitosa' : 'Verificación criptográfica fallida';
                        badgeEl.className = 'kt-badge kt-badge-xs ' + (esValida ? 'kt-badge-success' : 'kt-badge-destructive');
                        badgeEl.textContent = esValida ? 'Firma Válida' : 'Firma Inválida';
                        msgEl.textContent = data.mensaje || (esValida
                            ? 'La integridad del documento y el certificado fueron verificados correctamente.'
                            : 'No fue posible validar la firma electrónica.');

                        detallesEl.innerHTML = '';
                        if (data.titular || data.rfc) {
                            detallesEl.appendChild(crearMetaCard('Firmante', [data.titular, data.rfc].filter(Boolean).join(' · '), false));
                        }
                        if (data.certificado_serie) {
                            detallesEl.appendChild(crearMetaCard('Serie del Certificado', data.certificado_serie, true));
                        }
                        if (data.estado_vigencia_label) {
                            detallesEl.appendChild(crearMetaCard('Vigencia', data.estado_vigencia_label, false));
                        }
                        if (data.estado_revocacion_label) {
                            detallesEl.appendChild(crearMetaCard('Revocación CA', data.estado_revocacion_label, false));
                        }
                        if (data.cadena_ca_valida !== null && data.cadena_ca_valida !== undefined) {
                            detallesEl.appendChild(crearMetaCard('Cadena CA', data.cadena_ca_valida ? 'Válida' : 'No válida', false));
                        }
                        if (data.verificado_en) {
                            detallesEl.appendChild(crearMetaCard('Verificado en', data.verificado_en, true));
                        }

                        box.classList.remove('hidden');
                        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                } catch (_) {
                    if (box && headerEl && iconEl && titleEl && badgeEl && msgEl && detallesEl) {
                        box.className = 'kt-card overflow-hidden border-destructive/40';
                        headerEl.className = 'kt-card-header flex items-center justify-between gap-4 bg-destructive/10';
                        iconEl.className = 'ki-filled ki-cross-circle text-destructive text-lg shrink-0';
                        titleEl.textContent = 'Error de comunicación';
                        badgeEl.className = 'kt-badge kt-badge-xs kt-badge-destructive';
                        badgeEl.textContent = 'Error';
                        msgEl.textContent = 'No se pudo completar la solicitud de verificación en vivo. Intenta nuevamente.';
                        detallesEl.innerHTML = '';
                        box.classList.remove('hidden');
                        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                } finally {
                    btn.disabled = false;
                    if (labelSpan) labelSpan.textContent = originalText;
                }
            });
        });

        // Copiar UUID o número de serie al portapapeles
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
    })();
</script>
@endpush
