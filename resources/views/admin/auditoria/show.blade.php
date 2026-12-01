@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <div class="flex items-center gap-2.5">
                    <h1 class="text-xl font-medium leading-none text-mono">
                        Inspector Forense de Evento
                    </h1>
                    @if($record['legal_hold'])
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-900">
                            <i class="ki-filled ki-lock-2 me-1"></i> Legal Hold Activo
                        </span>
                    @endif
                </div>
                <span class="text-xs font-mono text-secondary-foreground">
                    ID: {{ $record['id'] }}
                    @if($record['event_uuid']) · UUID: {{ $record['event_uuid'] }} @endif
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if($record['correlation_id'])
                    <a href="{{ route('admin.auditoria.bitacora', ['correlation_id' => $record['correlation_id']]) }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-route"></i> Ver Hilo Completo
                    </a>
                @endif
                @can('audit.retention.manage')
                    <button type="button"
                            id="btn_toggle_legal_hold"
                            data-record-id="{{ $record['id'] }}"
                            data-current-hold="{{ $record['legal_hold'] ? '1' : '0' }}"
                            class="kt-btn {{ $record['legal_hold'] ? 'kt-btn-outline' : 'kt-btn-primary' }}">
                        <i class="ki-filled ki-lock-2"></i>
                        {{ $record['legal_hold'] ? 'Liberar Legal Hold' : 'Aplicar Legal Hold' }}
                    </button>
                @endcan
                <a href="{{ route('admin.auditoria.bitacora') }}" class="kt-btn kt-btn-secondary">
                    Volver a Bitácora
                </a>
            </div>
        </div>
    </div>

    <div class="kt-container-fixed space-y-6">
        {{-- Resumen Forense (Actor, Acción, Política e Integridad) --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="kt-card p-5 space-y-2 text-sm">
                <h3 class="text-xs font-semibold uppercase text-secondary-foreground mb-2">Actor y Contexto</h3>
                <div class="flex justify-between"><span class="text-secondary-foreground">Usuario:</span><strong class="text-mono">{{ $record['actor']['usuario_nombre'] }} @if($record['actor']['usuario_id']) (#{{ $record['actor']['usuario_id'] }}) @endif</strong></div>
                @if($record['actor']['rol_activo'])
                    <div class="flex justify-between"><span class="text-secondary-foreground">Rol Activo:</span><span>{{ $record['actor']['rol_activo'] }}</span></div>
                @endif
                <div class="flex justify-between"><span class="text-secondary-foreground">IP:</span><span class="font-mono text-xs">{{ $record['actor']['ip'] }}</span></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Canal:</span><span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100">{{ $record['canal'] }}</span></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Fecha:</span><span>{{ $record['created_at'] }}</span></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Retención hasta:</span><span>{{ $record['retencion_hasta'] ?? 'Global por defecto' }}</span></div>
                @if($record['correlation_id'])
                    <div class="flex justify-between items-center"><span class="text-secondary-foreground">Correlation ID:</span><code class="text-xs bg-blue-50 text-blue-700 px-2 py-0.5 rounded">{{ $record['correlation_id'] }}</code></div>
                @endif
            </div>

            <div class="kt-card p-5 space-y-2 text-sm">
                <h3 class="text-xs font-semibold uppercase text-secondary-foreground mb-2">Acción, Política e Integridad</h3>
                <div class="flex justify-between"><span class="text-secondary-foreground">Permiso / Evento:</span><code class="text-xs bg-gray-100 px-2 py-0.5 rounded">{{ $record['accion']['permiso'] }}</code></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Módulo:</span><span>{{ $record['accion']['modulo'] }}</span></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Método / Status:</span><span class="font-mono text-xs">{{ $record['accion']['metodo'] }} · HTTP {{ $record['accion']['status'] }}</span></div>
                <div class="flex justify-between gap-4"><span class="text-secondary-foreground shrink-0">URL:</span><span class="font-mono text-xs truncate" title="{{ $record['accion']['url'] }}">{{ $record['accion']['url'] }}</span></div>
                <div class="flex justify-between"><span class="text-secondary-foreground">Modo de Captura:</span><span class="font-mono text-xs">{{ $record['politica_aplicada']['modo_captura'] }} (fuente: {{ $record['politica_aplicada']['fuente'] }})</span></div>

                <div class="pt-2 border-t border-border">
                    <div class="flex items-center justify-between">
                        <span class="text-secondary-foreground">Firma Criptográfica:</span>
                        @if(! $record['integridad']['has_hmac'])
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-700">Sin firma (Legado)</span>
                        @elseif($record['integridad']['valid'])
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">
                                <i class="ki-filled ki-verify me-1"></i> Válida ({{ $record['integridad']['algoritmo'] }})
                            </span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">
                                <i class="ki-filled ki-shield-cross me-1"></i> Alteración Detectada
                            </span>
                        @endif
                    </div>
                    @if($record['integridad']['has_hmac'])
                        <div class="mt-2 text-[11px] font-mono text-secondary-foreground break-all">
                            <div><strong>hash:</strong> {{ $record['integridad']['hash'] }}</div>
                            <div><strong>prev:</strong> {{ $record['integridad']['prev_hash'] }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Campos Redactados --}}
        @if(count($record['politica_aplicada']['campos_redactados']) > 0)
            <div class="kt-card p-4">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-semibold text-secondary-foreground uppercase">Campos redactados / excluidos:</span>
                    @foreach($record['politica_aplicada']['campos_redactados'] as $field)
                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 font-mono">{{ $field }}</span>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Comparador Visual Antes vs. Después (3 Columnas) --}}
        <div class="kt-card">
            <div class="kt-card-header">
                <h3 class="kt-card-title text-sm">Comparador Visual Antes vs. Después (Diff)</h3>
                <div class="flex items-center gap-2 text-xs">
                    <span class="px-2 py-0.5 rounded bg-green-100 text-green-800">Inserción</span>
                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800">Modificación</span>
                    <span class="px-2 py-0.5 rounded bg-red-100 text-red-800">Eliminación</span>
                </div>
            </div>
            <div class="kt-card-content p-0">
                @if(count($record['diff_rows']) > 0)
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-600 border-b border-border">
                                <tr>
                                    <th class="p-3.5 w-1/4">Campo</th>
                                    <th class="p-3.5 w-[37.5%]">Valor Anterior</th>
                                    <th class="p-3.5 w-[37.5%]">Valor Nuevo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($record['diff_rows'] as $row)
                                    @php
                                        $rowBg = match ($row['tipo']) {
                                            'added' => 'bg-green-50/70',
                                            'removed' => 'bg-red-50/70',
                                            default => 'bg-amber-50/60',
                                        };
                                    @endphp
                                    <tr class="{{ $rowBg }}">
                                        <td class="p-3.5 font-mono text-xs font-semibold text-gray-800">
                                            {{ $row['campo'] }}
                                            @if($row['redactado'])
                                                <span class="ms-1 px-1.5 py-0.5 rounded text-[10px] bg-gray-200 text-gray-700">PII Redactado</span>
                                            @endif
                                        </td>
                                        <td class="p-3.5 font-mono text-xs text-gray-700 break-all">{{ $row['antes'] }}</td>
                                        <td class="p-3.5 font-mono text-xs text-gray-900 font-medium break-all">{{ $row['despues'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="p-5 text-sm text-secondary-foreground">Este evento no contiene cambios diferenciales de entidad (Antes/Después).</p>
                @endif
            </div>
        </div>

        {{-- Hilo de Trazabilidad Transversal (Correlation ID) --}}
        @if(count($record['related_events']) > 1)
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Hilo Completo de Trazabilidad ({{ count($record['related_events']) }} eventos)</h3>
                    <code class="text-xs text-blue-700">{{ $record['correlation_id'] }}</code>
                </div>
                <div class="kt-card-content p-0">
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-gray-50 uppercase text-gray-600 border-b border-border">
                                <tr>
                                    <th class="p-3">Fecha</th>
                                    <th class="p-3">Canal</th>
                                    <th class="p-3">Permiso / Evento</th>
                                    <th class="p-3">Método</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($record['related_events'] as $rel)
                                    <tr class="{{ $rel['is_current'] ? 'bg-blue-50/60 font-semibold' : '' }}">
                                        <td class="p-3">{{ $rel['date'] }}</td>
                                        <td class="p-3 font-mono">{{ $rel['canal'] }}</td>
                                        <td class="p-3 font-mono">{{ $rel['permiso'] }}</td>
                                        <td class="p-3 font-mono">{{ $rel['metodo'] }}</td>
                                        <td class="p-3">{{ $rel['status'] }}</td>
                                        <td class="p-3 text-right">
                                            @if($rel['is_current'])
                                                <span class="text-blue-700">Actual</span>
                                            @else
                                                <a href="{{ $rel['show_url'] }}" class="text-primary hover:underline">Inspeccionar</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        {{-- Payload Sanitizado y Documento BSON Completo --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Payload Sanitizado</h3>
                </div>
                <div class="kt-card-content p-4">
                    <pre class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs font-mono whitespace-pre-wrap break-all max-h-96 overflow-y-auto">{{ $record['payload_json'] }}</pre>
                </div>
            </div>

            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Documento BSON Completo</h3>
                </div>
                <div class="kt-card-content p-4">
                    <pre class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs font-mono whitespace-pre-wrap break-all max-h-96 overflow-y-auto">{{ $record['raw_bson_json'] }}</pre>
                </div>
            </div>
        </div>
    </div>

    @can('audit.retention.manage')
    @push('scripts')
    <script>
        (function () {
            const btn = document.getElementById('btn_toggle_legal_hold');
            if (!btn) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            btn.addEventListener('click', async function () {
                const currentlyHeld = btn.dataset.currentHold === '1';
                const nextHold = !currentlyHeld;

                const confirm = await Swal.fire({
                    title: nextHold ? '¿Aplicar Legal Hold?' : '¿Liberar Legal Hold?',
                    input: 'text',
                    inputLabel: 'Motivo / Referencia de investigación (opcional)',
                    inputPlaceholder: 'Ej. Caso Auditoría Interna #2026-04',
                    showCancelButton: true,
                    confirmButtonText: nextHold ? 'Bloquear registro' : 'Liberar bloqueo',
                    cancelButtonText: 'Cancelar',
                });

                if (!confirm.isConfirmed) return;

                try {
                    const res = await fetch('{{ route('admin.auditoria.retencion.legal_hold') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            target_type: 'record_id',
                            target_value: btn.dataset.recordId,
                            legal_hold: nextHold,
                            reason: confirm.value || null,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok) {
                        throw new Error(data.message || 'No se pudo actualizar Legal Hold.');
                    }
                    Swal.fire('Actualizado', 'El estado de Legal Hold se aplicó correctamente.', 'success')
                        .then(() => window.location.reload());
                } catch (err) {
                    Swal.fire('Error', err.message || 'Error al actualizar Legal Hold.', 'error');
                }
            });
        })();
    </script>
    @endpush
    @endcan
@endsection
