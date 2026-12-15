@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-mono">Bitácora de Firmas Electrónicas</h1>
            <p class="text-sm text-muted-foreground mt-1">
                Consulta las evidencias criptográficas emitidas y ejecuta verificación en vivo de integridad, vigencia y revocación.
            </p>
        </div>

        @can('firma_electronica.config.view')
            <a href="{{ route('admin.firma-electronica.config.index') }}" class="kt-btn kt-btn-outline">
                <i class="ki-filled ki-setting-2"></i> Configuración CA / TSA
            </a>
        @endcan
    </div>

    {{-- Filtros --}}
    <form method="GET" action="{{ route('admin.firma-electronica.registros.index') }}" class="kt-card p-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Contexto</label>
                <select name="contexto" class="kt-input w-full text-sm">
                    <option value="">Todos</option>
                    @foreach ($contextos as $ctx)
                        <option value="{{ $ctx }}" @selected($filtros['contexto'] === $ctx)>{{ $ctx }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">RFC</label>
                <input type="text" name="rfc" value="{{ $filtros['rfc'] }}" placeholder="Ej. XAXX010101000" class="kt-input w-full text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Serie Certificado</label>
                <input type="text" name="serie" value="{{ $filtros['serie'] }}" placeholder="Número de serie" class="kt-input w-full text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Revocación</label>
                <select name="estado_revocacion" class="kt-input w-full text-sm">
                    <option value="">Todos</option>
                    @foreach ($estadosRevocacion as $estado)
                        <option value="{{ $estado->value }}" @selected($filtros['estado_revocacion'] === $estado->value)>{{ $estado->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Desde</label>
                <input type="date" name="fecha_desde" value="{{ $filtros['fecha_desde'] }}" class="kt-input w-full text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Hasta</label>
                <input type="date" name="fecha_hasta" value="{{ $filtros['fecha_hasta'] }}" class="kt-input w-full text-sm">
            </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
            <a href="{{ route('admin.firma-electronica.registros.index') }}" class="kt-btn kt-btn-sm kt-btn-outline">Limpiar</a>
            <button type="submit" class="kt-btn kt-btn-sm kt-btn-primary">Filtrar</button>
        </div>
    </form>

    {{-- Resultado de verificación en vivo --}}
    <div id="verificacion-resultado" class="hidden rounded-lg border p-4 text-sm"></div>

    {{-- Tabla de registros --}}
    <div class="kt-card">
        <div class="kt-card-table kt-scrollable-x-auto">
            <table class="kt-table w-full text-sm">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Contexto</th>
                        <th>Firmante / RFC</th>
                        <th>Serie Certificado</th>
                        <th>Algoritmo / Modo</th>
                        <th>Revocación</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($registros as $registro)
                        <tr>
                            <td class="whitespace-nowrap text-xs">
                                <div>{{ $registro->firmado_en?->format('Y-m-d H:i:s') }}</div>
                                <code class="text-[11px] text-muted-foreground">{{ $registro->uuid }}</code>
                            </td>
                            <td>
                                <span class="kt-badge kt-badge-sm kt-badge-outline">{{ $registro->contexto }}</span>
                            </td>
                            <td>
                                <div class="font-medium">{{ $registro->certificado_sujeto_nombre ?: 'N/D' }}</div>
                                <div class="text-xs text-muted-foreground">{{ $registro->certificado_sujeto_rfc ?: 'Sin RFC' }}</div>
                            </td>
                            <td class="font-mono text-xs">{{ $registro->certificado_serie }}</td>
                            <td class="text-xs">
                                <div>{{ $registro->algoritmo }}</div>
                                <span class="text-muted-foreground">{{ $registro->modo_firma->value }}</span>
                            </td>
                            <td>
                                <span class="kt-badge kt-badge-sm {{ $registro->estado_revocacion->value === 'revocado' ? 'kt-badge-destructive' : 'kt-badge-success' }}">
                                    {{ $registro->estado_revocacion->label() }}
                                </span>
                            </td>
                            <td class="text-end">
                                <button
                                    type="button"
                                    data-verify-uuid="{{ $registro->uuid }}"
                                    data-verify-url="{{ route('admin.firma-electronica.registros.verify', ['uuid' => $registro->uuid]) }}"
                                    class="kt-btn kt-btn-xs kt-btn-outline"
                                >
                                    Verificar
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-8 text-muted-foreground">
                                No se encontraron registros de firma electrónica con los filtros aplicados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($registros->hasPages())
            <div class="p-4 border-t border-border">
                {{ $registros->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const box = document.getElementById('verificacion-resultado');

        document.querySelectorAll('[data-verify-url]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                try {
                    const res = await fetch(btn.dataset.verifyUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (box) {
                        box.className = 'rounded-lg border p-4 text-sm ' + (data.valida ? 'border-success/40 bg-success/10 text-success' : 'border-destructive/40 bg-destructive/10 text-destructive');
                        box.innerHTML =
                            '<strong>' + (data.valida ? 'Firma Válida' : 'Firma Inválida') + ':</strong> ' + (data.mensaje || '') +
                            (data.certificado_serie ? ' <span class="ms-2 font-mono text-xs">(Serie: ' + data.certificado_serie + ')</span>' : '');
                        box.classList.remove('hidden');
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        });
    })();
</script>
@endpush
