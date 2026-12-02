@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <h1 class="text-xl font-medium leading-none text-mono">
                    Gobierno de Retención y Legal Hold
                </h1>
                <span class="text-sm text-secondary-foreground">
                    Plazos granulares de conservación, bloqueo legal ante investigaciones, vista previa de purga y bitácora de depuraciones
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button type="button" id="btn_refresh_preview" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-arrows-circle text-base"></i> Actualizar Vista Previa
                </button>
                <button type="button" id="btn_execute_prune" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-trash text-base"></i> Ejecutar Purga Ahora
                </button>
            </div>
        </div>
    </div>

    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            @if($previewError)
                <div class="kt-card border border-border bg-warning/10">
                    <div class="kt-card-content px-5 py-4 flex items-center gap-3 text-sm text-foreground">
                        <i class="ki-filled ki-information-2 text-lg text-warning"></i>
                        <span><strong>Aviso MongoDB:</strong> No se pudo calcular la vista previa en vivo ({{ $previewError }}).</span>
                    </div>
                </div>
            @endif

            {{-- Vista Previa de Purga (4 KPI Cards con padding amplio) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 lg:gap-7.5">
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Retención Global Base</span>
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-calendar-tick text-lg"></i>
                            </span>
                        </div>
                        <div class="text-2xl font-semibold text-mono">{{ $globalRetentionDays }} días</div>
                        <div class="text-xs text-secondary-foreground leading-relaxed">
                            Aplica a documentos sin <code>retencion_hasta</code>
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">MongoDB Elegibles</span>
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-info/10 text-info">
                                <i class="ki-filled ki-data text-lg"></i>
                            </span>
                        </div>
                        <div id="preview_mongo_eligible" class="text-2xl font-semibold text-mono">
                            {{ $preview ? number_format($preview['mongo_eligible']) : '—' }}
                        </div>
                        <div class="text-xs text-secondary-foreground leading-relaxed">
                            Documentos vencidos sin Legal Hold
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Protegidos Legal Hold</span>
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-warning/10 text-warning">
                                <i class="ki-filled ki-lock-2 text-lg"></i>
                            </span>
                        </div>
                        <div id="preview_legal_hold" class="text-2xl font-semibold text-warning">
                            {{ $preview ? number_format($preview['mongo_legal_hold_protected']) : '—' }}
                        </div>
                        <div class="text-xs text-secondary-foreground leading-relaxed">
                            Vencidos pero inmunes a depuración
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">SQL login_log Elegibles</span>
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-success/10 text-success">
                                <i class="ki-filled ki-security-user text-lg"></i>
                            </span>
                        </div>
                        <div id="preview_sql_eligible" class="text-2xl font-semibold text-mono">
                            {{ $preview ? number_format($preview['sql_login_logs_eligible']) : '—' }}
                        </div>
                        <div class="text-xs text-secondary-foreground leading-relaxed">
                            Anteriores a {{ $preview ? $preview['fallback_cutoff']->format('d/m/Y') : '—' }}
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bloqueo / Liberación Rápida de Legal Hold --}}
            <div class="kt-card">
                <div class="kt-card-header py-4" style="height: auto;">
                    <div class="flex items-center gap-2.5">
                        <i class="ki-filled ki-shield-tick text-lg text-primary"></i>
                        <h3 class="kt-card-title text-sm">Aplicar o Liberar Legal Hold sobre Evidencia</h3>
                    </div>
                </div>
                <div class="kt-card-content p-5 lg:p-7.5">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5 items-end">
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Tipo de Objetivo</label>
                            <select id="lh_target_type"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Seleccionar objetivo"
                                    data-kt-select-placeholder="Seleccionar objetivo"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="correlation_id">Hilo completo (Correlation ID)</option>
                                <option value="record_id">Registro individual (_id / UUID)</option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Identificador</label>
                            <input type="text" id="lh_target_value" class="kt-input w-full font-mono text-xs" placeholder="req-2026-... o ObjectId">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Motivo / Expediente</label>
                            <input type="text" id="lh_reason" class="kt-input w-full text-xs" placeholder="Ej. Investigación Legal #2026-11">
                        </div>
                        <div class="flex items-center gap-2.5">
                            <button type="button" data-lh-action="1" class="kt-btn kt-btn-primary kt-btn-sm flex-1 justify-center btn-lh-submit">
                                <i class="ki-filled ki-lock-2 text-sm"></i> Bloquear
                            </button>
                            <button type="button" data-lh-action="0" class="kt-btn kt-btn-outline kt-btn-sm flex-1 justify-center btn-lh-submit">
                                Liberar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Plazos por Política y Registros bajo Legal Hold --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
                <div class="kt-card">
                    <div class="kt-card-header py-4 flex-wrap gap-2" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-setting-2 text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Plazos de Conservación por Política</h3>
                        </div>
                        @can('audit.policies.manage')
                            <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-link text-xs">Administrar Políticas</a>
                        @endcan
                    </div>
                    <div class="kt-card-content p-0" data-adaptive-table="true">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table kt-table-border text-sm">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="principal" data-adaptive-title="Política">Política</th>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="subtitulo" data-adaptive-title="Alcance">Alcance</th>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="Retención">Retención</th>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="Legal Hold Default">Legal Hold Default</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($policiesWithRetention as $pol)
                                        <tr>
                                            <td class="px-5 py-3.5 font-medium text-mono">{{ $pol->name }}</td>
                                            <td class="px-5 py-3.5 text-secondary-foreground">{{ $pol->scope_type->label() }}</td>
                                            <td class="px-5 py-3.5 font-mono text-xs">
                                                {{ $pol->retention_days ? $pol->retention_days . ' días' : 'Global (' . $globalRetentionDays . 'd)' }}
                                            </td>
                                            <td class="px-5 py-3.5">
                                                @if($pol->legal_hold_default)
                                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning">Sí</span>
                                                @else
                                                    <span class="text-xs text-muted-foreground">No</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-5 py-6 text-center text-sm text-secondary-foreground">
                                                Sin políticas personalizadas configuradas.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-header py-4 flex-wrap gap-2" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-lock-2 text-base text-warning"></i>
                            <h3 class="kt-card-title text-sm">Registros Activos bajo Legal Hold (Top 50)</h3>
                        </div>
                    </div>
                    <div class="kt-card-content p-0" data-adaptive-table="true">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table kt-table-border text-sm">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="Fecha">Fecha</th>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="principal" data-adaptive-title="Permiso">Permiso</th>
                                        <th class="px-5 py-3.5 text-left" data-adaptive-mobile="subtitulo" data-adaptive-title="Usuario">Usuario</th>
                                        <th class="px-5 py-3.5 text-right" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($legalHoldRecords as $rec)
                                        <tr>
                                            <td class="px-5 py-3.5 text-xs">{{ $rec['created_at'] }}</td>
                                            <td class="px-5 py-3.5 font-mono text-xs">{{ $rec['permiso'] }}</td>
                                            <td class="px-5 py-3.5">{{ $rec['usuario'] }}</td>
                                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                                <a href="{{ route('admin.auditoria.show', $rec['id']) }}" class="kt-link text-xs me-3">Ver</a>
                                                <button type="button" class="text-xs text-warning hover:underline btn-release-hold" data-id="{{ $rec['id'] }}">Liberar</button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-5 py-6 text-center text-sm text-secondary-foreground">
                                                No existen registros bloqueados bajo Legal Hold.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bitácora de Depuraciones Ejecutadas --}}
            <div class="kt-card">
                <div class="kt-card-header py-4" style="height: auto;">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-time text-base text-primary"></i>
                        <h3 class="kt-card-title text-sm">Bitácora de Depuraciones Ejecutadas</h3>
                    </div>
                </div>
                <div class="kt-card-content p-0" data-adaptive-table="true">
                    <div class="kt-scrollable-x-auto">
                        <table class="kt-table kt-table-border text-sm">
                            <thead>
                                <tr>
                                    <th class="px-5 py-3.5 text-left" data-adaptive-mobile="principal" data-adaptive-title="Fecha Ejecución">Fecha Ejecución</th>
                                    <th class="px-5 py-3.5 text-left" data-adaptive-mobile="subtitulo" data-adaptive-title="Ejecutado por">Ejecutado por</th>
                                    <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="SQL Eliminados">SQL Eliminados</th>
                                    <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="MongoDB Eliminados">MongoDB Eliminados</th>
                                    <th class="px-5 py-3.5 text-left" data-adaptive-mobile="detalle" data-adaptive-title="Protegidos Legal Hold">Protegidos Legal Hold</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($purgeHistory as $h)
                                    <tr>
                                        <td class="px-5 py-3.5 text-xs">{{ $h['date'] }}</td>
                                        <td class="px-5 py-3.5 font-medium text-mono">{{ $h['actor'] }}</td>
                                        <td class="px-5 py-3.5 font-mono text-xs">{{ number_format($h['deleted_sql']) }}</td>
                                        <td class="px-5 py-3.5 font-mono text-xs">{{ number_format($h['deleted_mongo']) }}</td>
                                        <td class="px-5 py-3.5 font-mono text-xs text-warning">{{ number_format($h['protected']) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-5 py-6 text-center text-sm text-secondary-foreground">
                                            Aún no se han registrado ejecuciones de purga.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            async function sendLegalHold(targetType, targetValue, hold, reason) {
                const res = await fetch('{{ route('admin.auditoria.retencion.legal_hold') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        target_type: targetType,
                        target_value: targetValue,
                        legal_hold: hold,
                        reason: reason || null,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Error al actualizar Legal Hold.');
                }
                return data;
            }

            document.querySelectorAll('.btn-lh-submit').forEach((btn) => {
                btn.addEventListener('click', async function () {
                    const targetType = document.getElementById('lh_target_type').value;
                    const targetValue = document.getElementById('lh_target_value').value.trim();
                    const reason = document.getElementById('lh_reason').value.trim();
                    const hold = btn.dataset.lhAction === '1';

                    if (!targetValue) {
                        Swal.fire('Campo requerido', 'Indica el ID del registro o el Correlation ID.', 'warning');
                        return;
                    }

                    try {
                        const data = await sendLegalHold(targetType, targetValue, hold, reason);
                        Swal.fire('Legal Hold actualizado', `Documentos afectados: ${data.modified_count}`, 'success')
                            .then(() => window.location.reload());
                    } catch (err) {
                        Swal.fire('Error', err.message, 'error');
                    }
                });
            });

            document.querySelectorAll('.btn-release-hold').forEach((btn) => {
                btn.addEventListener('click', async function () {
                    const confirm = await Swal.fire({
                        title: '¿Liberar Legal Hold?',
                        text: 'El registro volverá a regirse por su fecha de retención.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, liberar',
                        cancelButtonText: 'Cancelar',
                    });
                    if (!confirm.isConfirmed) return;

                    try {
                        await sendLegalHold('record_id', btn.dataset.id, false, 'Liberado desde consola de retención');
                        window.location.reload();
                    } catch (err) {
                        Swal.fire('Error', err.message, 'error');
                    }
                });
            });

            document.getElementById('btn_refresh_preview')?.addEventListener('click', async function () {
                try {
                    const res = await fetch('{{ route('admin.auditoria.retencion.preview') }}', { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    if (!res.ok || !data.ok) throw new Error(data.message || 'Error');
                    document.getElementById('preview_mongo_eligible').textContent = data.preview.mongo_eligible;
                    document.getElementById('preview_legal_hold').textContent = data.preview.mongo_legal_hold_protected;
                    document.getElementById('preview_sql_eligible').textContent = data.preview.sql_login_logs_eligible;
                } catch (err) {
                    Swal.fire('Error', err.message, 'error');
                }
            });

            document.getElementById('btn_execute_prune')?.addEventListener('click', async function () {
                const confirm = await Swal.fire({
                    title: '¿Ejecutar depuración de bitácoras?',
                    text: 'Se eliminarán únicamente registros vencidos sin Legal Hold. Esta acción quedará auditada.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ejecutar purga',
                    cancelButtonText: 'Cancelar',
                });
                if (!confirm.isConfirmed) return;

                try {
                    const res = await fetch('{{ route('admin.auditoria.retencion.prune') }}', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok) throw new Error(data.message || 'Error al purgar');
                    const r = data.result;
                    Swal.fire(
                        'Purga completada',
                        `SQL eliminados: ${r.deleted_sql} | MongoDB eliminados: ${r.deleted_mongo} | Protegidos Legal Hold: ${r.mongo_legal_hold_protected}`,
                        'success'
                    ).then(() => window.location.reload());
                } catch (err) {
                    Swal.fire('Error', err.message, 'error');
                }
            });
        })();
    </script>
    @endpush
@endsection
