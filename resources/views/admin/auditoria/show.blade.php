@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <div class="flex items-center flex-wrap gap-2.5">
                    <h1 class="text-xl font-medium leading-none text-mono">
                        Inspector Forense de Evento
                    </h1>
                    @if($record['legal_hold'])
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning">
                            <i class="ki-filled ki-lock-2 text-xs me-1"></i> Legal Hold Activo
                        </span>
                    @endif
                </div>
                <span class="text-xs font-mono text-secondary-foreground break-all">
                    ID: {{ $record['id'] }}
                    @if($record['event_uuid']) · UUID: {{ $record['event_uuid'] }} @endif
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if($record['correlation_id'])
                    <a href="{{ route('admin.auditoria.bitacora', ['correlation_id' => $record['correlation_id']]) }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-route text-base"></i> Ver Hilo Completo
                    </a>
                @endif
                @can('audit.retention.manage')
                    <button type="button"
                            id="btn_toggle_legal_hold"
                            data-record-id="{{ $record['id'] }}"
                            data-current-hold="{{ $record['legal_hold'] ? '1' : '0' }}"
                            class="kt-btn {{ $record['legal_hold'] ? 'kt-btn-outline' : 'kt-btn-primary' }}">
                        <i class="ki-filled ki-lock-2 text-base"></i>
                        {{ $record['legal_hold'] ? 'Liberar Legal Hold' : 'Aplicar Legal Hold' }}
                    </button>
                @endcan
                <a href="{{ route('admin.auditoria.bitacora') }}" class="kt-btn kt-btn-secondary">
                    Volver a Bitácora
                </a>
            </div>
        </div>
    </div>

    <style>
        .audit-code-box {
            display: block;
            width: 100%;
            max-width: 100%;
            max-height: 24rem;
            padding: 1rem;
            margin: 0;
            border-radius: 0.5rem;
            border: 1px solid #dbdfe9;
            background-color: #f9fafb;
            color: #1e293b;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 12.5px;
            line-height: 1.55;
            overflow-y: auto;
            overflow-x: auto;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
            box-sizing: border-box;
        }
        .audit-code-box.code-nowrap {
            white-space: pre;
            overflow-wrap: normal;
            word-break: normal;
        }
    </style>

    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            {{-- Resumen Forense (Actor, Acción, Política e Integridad) --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
                <div class="kt-card" style="min-width: 0;">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-profile-circle text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Actor y Contexto</h3>
                        </div>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6 grid gap-3 text-sm">
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Usuario:</span><strong class="text-mono text-right">{{ $record['actor']['usuario_nombre'] }} @if($record['actor']['usuario_id']) (#{{ $record['actor']['usuario_id'] }}) @endif</strong></div>
                        @if($record['actor']['rol_activo'])
                            <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Rol Activo:</span><span class="text-right">{{ $record['actor']['rol_activo'] }}</span></div>
                        @endif
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">IP:</span><span class="font-mono text-xs">{{ $record['actor']['ip'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Canal:</span><span class="kt-badge kt-badge-sm kt-badge-outline font-mono">{{ $record['canal'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Fecha:</span><span>{{ $record['created_at'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Retención hasta:</span><span>{{ $record['retencion_hasta'] ?? 'Global por defecto' }}</span></div>
                        @if($record['correlation_id'])
                            <div class="flex justify-between items-center gap-4">
                                <span class="text-secondary-foreground shrink-0">Correlation ID:</span>
                                <code class="text-xs bg-primary/10 text-primary px-2 py-0.5 rounded break-all">{{ $record['correlation_id'] }}</code>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="kt-card" style="min-width: 0;">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-shield-tick text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Acción, Política e Integridad</h3>
                        </div>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6 grid gap-3 text-sm">
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Permiso / Evento:</span><code class="text-xs px-2 py-0.5 rounded bg-accent/50" style="border: 1px solid #dbdfe9;">{{ $record['accion']['permiso'] }}</code></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Módulo:</span><span>{{ $record['accion']['modulo'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Método / Status:</span><span class="font-mono text-xs">{{ $record['accion']['metodo'] }} · HTTP {{ $record['accion']['status'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground shrink-0">URL:</span><span class="font-mono text-xs break-all text-right">{{ $record['accion']['url'] }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-secondary-foreground">Modo de Captura:</span><span class="font-mono text-xs text-right">{{ $record['politica_aplicada']['modo_captura'] }} (fuente: {{ $record['politica_aplicada']['fuente'] }})</span></div>

                        <div class="pt-3" style="border-top: 1px solid #dbdfe9;">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-secondary-foreground">Firma Criptográfica:</span>
                                @if(! $record['integridad']['has_hmac'])
                                    <span class="kt-badge kt-badge-sm kt-badge-outline">Sin firma (Legado)</span>
                                @elseif($record['integridad']['valid'])
                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-success">
                                        <i class="ki-filled ki-verify text-xs me-1"></i> Válida ({{ $record['integridad']['algoritmo'] }})
                                    </span>
                                @else
                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-destructive">
                                        <i class="ki-filled ki-shield-cross text-xs me-1"></i> Alteración Detectada
                                    </span>
                                @endif
                            </div>
                            @if($record['integridad']['has_hmac'])
                                <div class="mt-2.5 text-[11px] font-mono text-secondary-foreground break-all space-y-1">
                                    <div><strong>hash:</strong> {{ $record['integridad']['hash'] }}</div>
                                    <div><strong>prev:</strong> {{ $record['integridad']['prev_hash'] }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Campos Redactados --}}
            @if(count($record['politica_aplicada']['campos_redactados']) > 0)
                <div class="kt-card">
                    <div class="kt-card-content px-5 py-4 flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-secondary-foreground uppercase">Campos redactados / excluidos:</span>
                        @foreach($record['politica_aplicada']['campos_redactados'] as $field)
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning font-mono">{{ $field }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Comparador Visual Antes vs. Después (3 Columnas) --}}
            <div class="kt-card">
                <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-arrows-loop text-base text-primary"></i>
                        <h3 class="kt-card-title text-sm">Comparador Visual Antes vs. Después (Diff)</h3>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-success">Inserción</span>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning">Modificación</span>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-destructive">Eliminación</span>
                    </div>
                </div>
                <div class="kt-card-content p-0">
                    @if(count($record['diff_rows']) > 0)
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table kt-table-border text-sm">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5 w-1/4">Campo</th>
                                        <th class="px-5 py-3.5 w-[37.5%]">Valor Anterior</th>
                                        <th class="px-5 py-3.5 w-[37.5%]">Valor Nuevo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($record['diff_rows'] as $row)
                                        @php
                                            $rowStyle = match ($row['tipo']) {
                                                'added' => 'background-color: rgba(23, 198, 83, 0.08);',
                                                'removed' => 'background-color: rgba(248, 40, 90, 0.08);',
                                                default => 'background-color: rgba(246, 192, 0, 0.09);',
                                            };
                                        @endphp
                                        <tr style="{{ $rowStyle }}">
                                            <td class="px-5 py-3.5 font-mono text-xs font-semibold text-mono">
                                                {{ $row['campo'] }}
                                                @if($row['redactado'])
                                                    <span class="ms-1 kt-badge kt-badge-xs kt-badge-outline">PII Redactado</span>
                                                @endif
                                            </td>
                                            <td class="px-5 py-3.5 font-mono text-xs text-secondary-foreground break-all">{{ $row['antes'] }}</td>
                                            <td class="px-5 py-3.5 font-mono text-xs text-mono font-medium break-all">{{ $row['despues'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="px-5 py-6 text-sm text-secondary-foreground">Este evento no contiene cambios diferenciales de entidad (Antes/Después).</p>
                    @endif
                </div>
            </div>

            {{-- Hilo de Trazabilidad Transversal (Correlation ID) --}}
            @if(count($record['related_events']) > 1)
                <div class="kt-card">
                    <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-route text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Hilo Completo de Trazabilidad ({{ count($record['related_events']) }} eventos)</h3>
                        </div>
                        <code class="text-xs text-primary">{{ $record['correlation_id'] }}</code>
                    </div>
                    <div class="kt-card-content p-0">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table kt-table-border text-xs">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5">Fecha</th>
                                        <th class="px-5 py-3.5">Canal</th>
                                        <th class="px-5 py-3.5">Permiso / Evento</th>
                                        <th class="px-5 py-3.5">Método</th>
                                        <th class="px-5 py-3.5">Status</th>
                                        <th class="px-5 py-3.5 text-right">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($record['related_events'] as $rel)
                                        <tr style="{{ $rel['is_current'] ? 'background-color: rgba(27, 132, 255, 0.08); font-weight: 600;' : '' }}">
                                            <td class="px-5 py-3">{{ $rel['date'] }}</td>
                                            <td class="px-5 py-3 font-mono">{{ $rel['canal'] }}</td>
                                            <td class="px-5 py-3 font-mono">{{ $rel['permiso'] }}</td>
                                            <td class="px-5 py-3 font-mono">{{ $rel['metodo'] }}</td>
                                            <td class="px-5 py-3">{{ $rel['status'] }}</td>
                                            <td class="px-5 py-3 text-right">
                                                @if($rel['is_current'])
                                                    <span class="text-primary">Actual</span>
                                                @else
                                                    <a href="{{ $rel['show_url'] }}" class="kt-link">Inspeccionar</a>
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

            {{-- Payload Sanitizado y Documento BSON Completo (con borde gris, ajuste de línea y scroll vertical/horizontal) --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
                <div class="kt-card" style="min-width: 0; overflow: hidden;">
                    <div class="kt-card-header flex-wrap gap-2 py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-code text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Payload Sanitizado</h3>
                        </div>
                        <button type="button" class="kt-btn kt-btn-xs kt-btn-outline btn-toggle-wrap" data-target="pre_payload_sanitizado">
                            Scroll horizontal
                        </button>
                    </div>
                    <div class="kt-card-content p-5" style="min-width: 0;">
                        <pre id="pre_payload_sanitizado" class="audit-code-box">{{ $record['payload_json'] }}</pre>
                    </div>
                </div>

                <div class="kt-card" style="min-width: 0; overflow: hidden;">
                    <div class="kt-card-header flex-wrap gap-2 py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-data text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Documento BSON Completo</h3>
                        </div>
                        <button type="button" class="kt-btn kt-btn-xs kt-btn-outline btn-toggle-wrap" data-target="pre_bson_completo">
                            Scroll horizontal
                        </button>
                    </div>
                    <div class="kt-card-content p-5" style="min-width: 0;">
                        <pre id="pre_bson_completo" class="audit-code-box">{{ $record['raw_bson_json'] }}</pre>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            // Alternar ajuste de línea vs scroll horizontal para legibilidad de JSON/BSON
            document.querySelectorAll('.btn-toggle-wrap').forEach((btn) => {
                btn.addEventListener('click', function () {
                    const pre = document.getElementById(btn.dataset.target);
                    if (!pre) return;
                    const nowNoWrap = pre.classList.toggle('code-nowrap');
                    btn.textContent = nowNoWrap ? 'Ajustar líneas' : 'Scroll horizontal';
                });
            });

            @can('audit.retention.manage')
            const btnHold = document.getElementById('btn_toggle_legal_hold');
            if (btnHold) {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                btnHold.addEventListener('click', async function () {
                    const currentlyHeld = btnHold.dataset.currentHold === '1';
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
                                target_value: btnHold.dataset.recordId,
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
            }
            @endcan
        })();
    </script>
    @endpush
@endsection
