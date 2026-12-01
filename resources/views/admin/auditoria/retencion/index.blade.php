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

            <div class="flex items-center gap-2.5">
                <button type="button" id="btn_refresh_preview" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-arrows-circle"></i> Actualizar Vista Previa
                </button>
                <button type="button" id="btn_execute_prune" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-trash"></i> Ejecutar Purga Ahora
                </button>
            </div>
        </div>
    </div>

    <div class="kt-container-fixed space-y-6">
        @if($previewError)
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <strong>Aviso MongoDB:</strong> No se pudo calcular la vista previa en vivo ({{ $previewError }}).
            </div>
        @endif

        {{-- Vista Previa de Purga --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="kt-card p-5">
                <div class="text-xs uppercase text-secondary-foreground">Retención Global Base</div>
                <div class="mt-2 text-2xl font-semibold text-mono">{{ $globalRetentionDays }} días</div>
                <div class="mt-1 text-xs text-secondary-foreground">Aplica a documentos sin <code>retencion_hasta</code></div>
            </div>
            <div class="kt-card p-5">
                <div class="text-xs uppercase text-secondary-foreground">MongoDB Elegibles para Purga</div>
                <div id="preview_mongo_eligible" class="mt-2 text-2xl font-semibold text-mono">{{ $preview ? number_format($preview['mongo_eligible']) : '—' }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">Documentos vencidos sin Legal Hold</div>
            </div>
            <div class="kt-card p-5">
                <div class="text-xs uppercase text-secondary-foreground">Protegidos por Legal Hold</div>
                <div id="preview_legal_hold" class="mt-2 text-2xl font-semibold text-amber-700">{{ $preview ? number_format($preview['mongo_legal_hold_protected']) : '—' }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">Vencidos pero inmunes a depuración</div>
            </div>
            <div class="kt-card p-5">
                <div class="text-xs uppercase text-secondary-foreground">SQL login_log Elegibles</div>
                <div id="preview_sql_eligible" class="mt-2 text-2xl font-semibold text-mono">{{ $preview ? number_format($preview['sql_login_logs_eligible']) : '—' }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">Anteriores a {{ $preview ? $preview['fallback_cutoff']->format('d/m/Y') : '—' }}</div>
            </div>
        </div>

        {{-- Bloqueo / Liberación Rápida de Legal Hold --}}
        <div class="kt-card p-6">
            <h3 class="font-semibold text-sm text-mono mb-4">Aplicar o Liberar Legal Hold sobre Evidencia</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <label class="text-xs font-medium block mb-1">Tipo de Objetivo</label>
                    <select id="lh_target_type" class="kt-select w-full">
                        <option value="correlation_id">Hilo completo (Correlation ID)</option>
                        <option value="record_id">Registro individual (_id / UUID)</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-medium block mb-1">Identificador</label>
                    <input type="text" id="lh_target_value" class="kt-input w-full font-mono text-xs" placeholder="req-2026-... o ObjectId">
                </div>
                <div>
                    <label class="text-xs font-medium block mb-1">Motivo / Expediente</label>
                    <input type="text" id="lh_reason" class="kt-input w-full text-xs" placeholder="Ej. Investigación Legal #2026-11">
                </div>
                <div class="flex gap-2">
                    <button type="button" data-lh-action="1" class="kt-btn kt-btn-primary kt-btn-sm flex-1 justify-center btn-lh-submit">
                        <i class="ki-filled ki-lock-2"></i> Bloquear
                    </button>
                    <button type="button" data-lh-action="0" class="kt-btn kt-btn-outline kt-btn-sm flex-1 justify-center btn-lh-submit">
                        Liberar
                    </button>
                </div>
            </div>
        </div>

        {{-- Plazos por Política y Registros bajo Legal Hold --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Plazos de Conservación por Política</h3>
                    @can('audit.policies.manage')
                        <a href="{{ route('admin.auditoria.politicas.index') }}" class="text-xs text-primary hover:underline">Administrar Políticas</a>
                    @endcan
                </div>
                <div class="kt-card-content p-0 overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-gray-50 uppercase text-gray-600 border-b border-border">
                            <tr>
                                <th class="p-3">Política</th>
                                <th class="p-3">Alcance</th>
                                <th class="p-3">Retención</th>
                                <th class="p-3">Legal Hold Default</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse($policiesWithRetention as $pol)
                                <tr>
                                    <td class="p-3 font-medium text-mono">{{ $pol->name }}</td>
                                    <td class="p-3">{{ $pol->scope_type->label() }}</td>
                                    <td class="p-3 font-mono">{{ $pol->retention_days ? $pol->retention_days . ' días' : 'Global (' . $globalRetentionDays . 'd)' }}</td>
                                    <td class="p-3">
                                        @if($pol->legal_hold_default)
                                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900">Sí</span>
                                        @else
                                            <span class="text-gray-400">No</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-4 text-center text-secondary-foreground">Sin políticas personalizadas configuradas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Registros Activos bajo Legal Hold (Top 50)</h3>
                </div>
                <div class="kt-card-content p-0 overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-gray-50 uppercase text-gray-600 border-b border-border">
                            <tr>
                                <th class="p-3">Fecha</th>
                                <th class="p-3">Permiso</th>
                                <th class="p-3">Usuario</th>
                                <th class="p-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse($legalHoldRecords as $rec)
                                <tr>
                                    <td class="p-3">{{ $rec['created_at'] }}</td>
                                    <td class="p-3 font-mono">{{ $rec['permiso'] }}</td>
                                    <td class="p-3">{{ $rec['usuario'] }}</td>
                                    <td class="p-3 text-right space-x-2">
                                        <a href="{{ route('admin.auditoria.show', $rec['id']) }}" class="text-primary hover:underline">Ver</a>
                                        <button type="button" class="text-amber-700 hover:underline btn-release-hold" data-id="{{ $rec['id'] }}">Liberar</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-4 text-center text-secondary-foreground">No existen registros bloqueados bajo Legal Hold.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Bitácora de Depuraciones Ejecutadas --}}
        <div class="kt-card">
            <div class="kt-card-header">
                <h3 class="kt-card-title text-sm">Bitácora de Depuraciones Ejecutadas</h3>
            </div>
            <div class="kt-card-content p-0 overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-gray-50 uppercase text-gray-600 border-b border-border">
                        <tr>
                            <th class="p-3">Fecha Ejecución</th>
                            <th class="p-3">Ejecutado por</th>
                            <th class="p-3">SQL Eliminados</th>
                            <th class="p-3">MongoDB Eliminados</th>
                            <th class="p-3">Protegidos Legal Hold</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse($purgeHistory as $h)
                            <tr>
                                <td class="p-3">{{ $h['date'] }}</td>
                                <td class="p-3 font-medium">{{ $h['actor'] }}</td>
                                <td class="p-3 font-mono">{{ number_format($h['deleted_sql']) }}</td>
                                <td class="p-3 font-mono">{{ number_format($h['deleted_mongo']) }}</td>
                                <td class="p-3 font-mono text-amber-700">{{ number_format($h['protected']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-center text-secondary-foreground">Aún no se han registrado ejecuciones de purga.</td></tr>
                        @endforelse
                    </tbody>
                </table>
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
