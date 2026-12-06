@extends('layouts.backend.base')

@section('content')
@php
    $activeBackups = count(array_filter($backups, static fn (array $backup): bool => in_array($backup['status'] ?? null, ['pending', 'running', 'restoring'], true)));
    $lastRestoredBackup = collect($backups)
        ->filter(static fn (array $backup): bool => ! empty($backup['restored_at']))
        ->sortByDesc('restored_at')
        ->first();
@endphp

@push('custom_css')
    <style>
        .database-backup-page {
            overflow-x: clip;
        }
        .database-backup-page .kt-card > .kt-card-header {
            height: auto !important;
            min-height: 3.75rem;
            padding-top: 0.875rem !important;
            padding-bottom: 0.875rem !important;
            row-gap: 0.625rem;
            column-gap: 0.75rem;
            flex-wrap: wrap;
        }
        .database-backup-page .kt-card-content {
            min-width: 0;
        }
        .database-backup-page .backup-table-wrap {
            overflow-x: auto;
        }
        .database-backup-page .backup-selection-box {
            max-height: 18rem;
            overflow-y: auto;
        }
        .database-backup-page .backup-break-word {
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        .backup-action-modal .kt-modal-content {
            width: 50vw !important;
            min-width: 600px;
            max-width: 50vw !important;
        }
        @media (max-width: 767.98px) {
            .backup-action-modal .kt-modal-content {
                width: calc(100vw - 2rem) !important;
                min-width: 0;
                max-width: calc(100vw - 2rem) !important;
            }
        }
    </style>
@endpush

<div class="database-backup-page">
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-end justify-between gap-4 pb-6 lg:pb-7.5">
            <div class="flex flex-col justify-center gap-2 min-w-0">
                <h1 class="text-xl font-medium leading-none text-mono">Database Backup</h1>
                <div class="flex items-center flex-wrap gap-2 text-xs sm:text-sm text-secondary-foreground">
                    <span>Respaldos distribuidos en MinIO</span>
                    <span class="text-muted-foreground">·</span>
                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">{{ $backupPrefix }}</span>
                </div>
            </div>
            <div class="flex items-center flex-wrap gap-2">
                <span class="kt-badge kt-badge-sm kt-badge-outline {{ $activeBackups > 0 ? 'kt-badge-warning' : 'kt-badge-success' }}">
                    <span class="kt-badge-dot"></span>
                    {{ $activeBackups }} tarea(s) activa(s)
                </span>
                <span class="kt-badge kt-badge-sm kt-badge-outline">Disco: {{ $backupDisk }}</span>
                @if ($lastRestoredBackup)
                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info" title="Última restauración registrada">
                        Última restauración: {{ $lastRestoredBackup['reference'] ?? 'DB-'.strtoupper(substr(str_replace('-', '', (string) ($lastRestoredBackup['id'] ?? '')), 0, 8)) }}
                        · {{ \Illuminate\Support\Carbon::parse($lastRestoredBackup['restored_at'])->format('d/m/Y H:i:s') }}
                    </span>
                @else
                    <span class="kt-badge kt-badge-sm kt-badge-outline">Sin restauraciones</span>
                @endif
            </div>
        </div>
    </div>

    <div class="kt-container-fixed pb-10">
        @if ($errors->any())
            <div class="kt-alert kt-alert-destructive mb-5" role="alert">
                <div class="kt-alert-title">No fue posible completar la operación</div>
                <ul class="list-disc ms-5 mt-1 text-sm">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (session('success'))
            <div class="kt-alert kt-alert-success mb-5" role="status">{{ session('success') }}</div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
            <div class="lg:col-span-2 min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header">
                        <div class="flex flex-col min-w-0">
                            <h2 class="kt-card-title">Nuevo respaldo</h2>
                            <span class="text-xs text-secondary-foreground">La tarea se encola y el worker genera los archivos en MinIO.</span>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">{{ count($sourceCatalog['sql_tables']) + count($sourceCatalog['mongo_collections']) }} fuentes disponibles</span>
                    </div>
                    <div class="kt-card-content p-5 lg:p-7.5">
                        @can('backup.create')
                            <form method="POST" action="{{ route('admin.backups.store') }}" id="backup-create-form" class="flex flex-col gap-5">
                                @csrf
                                <label class="flex items-start gap-3 rounded-lg bg-accent/50 p-4 border border-border cursor-pointer">
                                    <input type="checkbox" name="full" value="1" id="backup-full" class="kt-checkbox mt-1">
                                    <span class="flex flex-col gap-1">
                                        <span class="text-sm font-semibold text-foreground">Respaldo total de la base de datos</span>
                                        <span class="text-xs text-secondary-foreground">Incluye todas las tablas SQL y todas las colecciones MongoDB disponibles.</span>
                                    </span>
                                </label>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5" id="backup-selection">
                                    <div class="flex flex-col gap-2 min-w-0">
                                        <div class="flex items-center justify-between gap-2">
                                            <h3 class="text-sm font-semibold text-mono">Tablas SQL</h3>
                                            <button type="button" class="kt-link kt-link-underlined text-xs" data-select-all="sql">Seleccionar todas</button>
                                        </div>
                                        <div class="backup-selection-box rounded-lg bg-accent/30 border border-border p-3 flex flex-col gap-2">
                                            @forelse ($sourceCatalog['sql_tables'] as $table)
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" name="sql_tables[]" value="{{ $table }}" data-kind="sql" class="kt-checkbox">
                                                    <span class="truncate" title="{{ $table }}">{{ $table }}</span>
                                                </label>
                                            @empty
                                                <span class="text-xs text-secondary-foreground">No se encontraron tablas SQL.</span>
                                            @endforelse
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-2 min-w-0">
                                        <div class="flex items-center justify-between gap-2">
                                            <h3 class="text-sm font-semibold text-mono">Colecciones MongoDB</h3>
                                            <button type="button" class="kt-link kt-link-underlined text-xs" data-select-all="mongo">Seleccionar todas</button>
                                        </div>
                                        <div class="backup-selection-box rounded-lg bg-accent/30 border border-border p-3 flex flex-col gap-2">
                                            @forelse ($sourceCatalog['mongo_collections'] as $collection)
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" name="mongo_collections[]" value="{{ $collection }}" data-kind="mongo" class="kt-checkbox">
                                                    <span class="truncate" title="{{ $collection }}">{{ $collection }}</span>
                                                </label>
                                            @empty
                                                <span class="text-xs text-secondary-foreground">MongoDB no está disponible o no tiene colecciones visibles.</span>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>

                                <div class="flex justify-end">
                                    <button type="submit" class="kt-btn kt-btn-primary" id="backup-submit">
                                        <i class="ki-filled ki-cloud-add"></i>
                                        Encolar respaldo
                                    </button>
                                </div>
                            </form>
                        @else
                            <div class="flex flex-col items-center justify-center text-center py-5 gap-2 text-secondary-foreground">
                                <i class="ki-filled ki-lock text-3xl text-muted-foreground"></i>
                                <span class="text-sm font-medium text-foreground">No tienes permiso para crear respaldos</span>
                            </div>
                        @endcan
                    </div>
                </div>
            </div>

            <div class="min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header">
                        <h2 class="kt-card-title">Seguridad operativa</h2>
                    </div>
                    <div class="kt-card-content p-5 lg:p-7.5 flex flex-col gap-4 text-sm">
                        <div class="flex items-start gap-3">
                            <i class="ki-filled ki-lock text-primary text-xl shrink-0"></i>
                            <span>Los manifiestos y dumps no se guardan en MySQL ni MongoDB.</span>
                        </div>
                        <div class="flex items-start gap-3">
                            <i class="ki-filled ki-cloud text-primary text-xl shrink-0"></i>
                            <span>Al encolar se crea primero el <strong>manifest.json</strong>; los dumps aparecen en esa misma carpeta cuando el worker termina cada componente.</span>
                        </div>
                        <div class="flex items-start gap-3">
                            <i class="ki-filled ki-shield-tick text-primary text-xl shrink-0"></i>
                            <span>Restaurar y eliminar requieren permisos independientes y confirmación de contraseña.</span>
                        </div>
                        <div class="rounded-lg bg-warning-light text-warning p-3 text-xs">
                            Mientras exista una tarea <strong>Pendiente</strong>, <strong>Creando</strong> o <strong>Restaurando</strong>, debe estar activo un worker de colas.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="kt-card kt-card-grid mt-5 lg:mt-7.5 min-w-0">
            <div class="kt-card-header flex-wrap gap-2">
                <div class="flex flex-col min-w-0">
                    <h2 class="kt-card-title">Respaldos y tareas</h2>
                    <span class="text-xs text-secondary-foreground">{{ count($backups) }} encontrados · {{ $activeBackups }} tarea(s) activa(s)</span>
                </div>
                @if ($activeBackups > 0)
                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning">Actualizando automáticamente</span>
                @endif
            </div>
            <div class="kt-card-table">
                <div class="backup-table-wrap">
                    <table class="kt-table kt-table-border align-middle">
                        <thead>
                            <tr>
                                <th class="min-w-[120px]">Identificador</th>
                                <th class="min-w-[140px]">Estado</th>
                                <th class="min-w-[170px]">Fecha</th>
                                <th class="min-w-[170px]">Última restauración</th>
                                <th class="w-[110px] text-center">Registros</th>
                                <th class="w-[110px] text-center">Peso</th>
                                <th class="w-[110px] text-center">Componentes</th>
                                <th class="min-w-[190px] text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($backups as $backup)
                            @php
                                $status = (string) ($backup['status'] ?? 'unknown');
                                $statusClass = match ($status) {
                                    'succeeded', 'restored' => 'kt-badge-success',
                                    'failed' => 'kt-badge-destructive',
                                    'pending', 'running', 'restoring' => 'kt-badge-warning',
                                    default => 'kt-badge-secondary',
                                };
                                $label = match ($status) {
                                    'succeeded' => 'Completado', 'restored' => 'Restaurado', 'failed' => 'Fallido',
                                    'running' => 'Creando', 'restoring' => 'Restaurando', 'pending' => 'Pendiente / en cola', default => $status,
                                };
                                $reference = $backup['reference'] ?? 'DB-'.strtoupper(substr(str_replace('-', '', (string) ($backup['id'] ?? '')), 0, 8));
                                $date = $backup['created_at'] ?? null;
                                $updatedAt = $backup['updated_at'] ?? null;
                                $restoredAt = $backup['restored_at'] ?? null;
                            @endphp
                            <tr>
                                <td class="text-sm font-semibold text-mono" title="{{ $backup['id'] ?? '' }}">{{ $reference }}</td>
                                <td>
                                    <span class="kt-badge kt-badge-sm {{ $statusClass }} kt-badge-outline">
                                        <span class="kt-badge-dot"></span>{{ $label }}
                                    </span>
                                </td>
                                <td class="text-sm text-secondary-foreground">
                                    {{ $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y H:i:s') : '—' }}
                                    @if ($updatedAt && $updatedAt !== $date)
                                        <span class="block text-xs text-muted-foreground">Actualizado: {{ \Illuminate\Support\Carbon::parse($updatedAt)->format('H:i:s') }}</span>
                                    @endif
                                </td>
                                <td class="text-sm text-secondary-foreground">
                                    @if ($restoredAt)
                                        {{ \Illuminate\Support\Carbon::parse($restoredAt)->format('d/m/Y H:i:s') }}
                                    @else
                                        <span class="text-muted-foreground">Nunca</span>
                                    @endif
                                </td>
                                <td class="text-center text-sm">{{ number_format((int) ($backup['total_records'] ?? 0)) }}</td>
                                <td class="text-center text-sm">{{ number_format(((int) ($backup['total_bytes'] ?? 0)) / 1048576, 2) }} MB</td>
                                <td class="text-center text-sm">{{ count($backup['components'] ?? []) }}</td>
                                <td>
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        @can('backup.restore')
                                            @if (in_array($status, ['succeeded', 'restored'], true))
                                                <button type="button"
                                                        class="kt-btn kt-btn-sm kt-btn-danger kt-btn-outline backup-restore-trigger"
                                                        title="Restaurar respaldo"
                                                        data-restore-url="{{ route('admin.backups.restore', $backup['id']) }}"
                                                        data-preflight-url="{{ route('admin.backups.preflight', $backup['id']) }}"
                                                        data-backup-reference="{{ $reference }}"
                                                        data-backup-status="{{ $label }}"
                                                        data-backup-date="{{ $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y H:i:s') : '—' }}"
                                                        data-backup-records="{{ number_format((int) ($backup['total_records'] ?? 0)) }}"
                                                        data-backup-size="{{ number_format(((int) ($backup['total_bytes'] ?? 0)) / 1048576, 2) }} MB"
                                                        data-backup-components="{{ count($backup['components'] ?? []) }}">
                                                    <i class="ki-filled ki-arrows-circle"></i>Restaurar
                                                </button>
                                            @endif
                                        @endcan
                                        @can('backup.delete')
                                            <button type="button"
                                                    class="kt-btn kt-btn-sm kt-btn-destructive kt-btn-outline backup-delete-trigger"
                                                    title="Eliminar respaldo"
                                                    data-delete-url="{{ route('admin.backups.destroy', $backup['id']) }}"
                                                    data-backup-reference="{{ $reference }}"
                                                    data-backup-status="{{ $label }}"
                                                    data-backup-date="{{ $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y H:i:s') : '—' }}"
                                                    data-backup-records="{{ number_format((int) ($backup['total_records'] ?? 0)) }}"
                                                    data-backup-size="{{ number_format(((int) ($backup['total_bytes'] ?? 0)) / 1048576, 2) }} MB"
                                                    data-backup-components="{{ count($backup['components'] ?? []) }}">
                                                <i class="ki-filled ki-trash"></i>Eliminar
                                            </button>
                                        @endcan
                                        @cannot('backup.restore')
                                            @cannot('backup.delete')
                                                <span class="text-xs text-secondary-foreground">Sin permisos</span>
                                            @endcannot
                                        @endcannot
                                    </div>
                                </td>
                            </tr>
                            @if (!empty($backup['error']))
                                <tr>
                                    <td colspan="8" class="text-xs text-destructive backup-break-word">{{ $backup['error'] }}</td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-secondary-foreground py-10">
                                    <div class="flex flex-col items-center gap-2">
                                        <i class="ki-filled ki-cloud text-3xl text-muted-foreground"></i>
                                        <span>Aún no hay respaldos en el prefijo de MinIO.</span>
                                    </div>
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

@can('backup.delete')
    <form id="backup_delete_form" action="" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>

    <div class="kt-modal kt-modal-center backup-action-modal" data-kt-modal="true" id="modal_backup_delete_confirm">
        <div class="kt-modal-content max-w-[520px] w-full">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Confirmar eliminación del respaldo</h3>
                <button type="button" class="kt-modal-close" aria-label="Cerrar modal" data-kt-modal-dismiss="#modal_backup_delete_confirm">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body">
                <div class="kt-card p-5 lg:p-7">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-start gap-3">
                            <span class="inline-flex items-center justify-center size-10 rounded-full bg-destructive/10 text-destructive shrink-0">
                                <i class="ki-filled ki-trash text-xl"></i>
                            </span>
                            <div class="flex flex-col gap-1 min-w-0">
                                <span class="text-base font-semibold text-mono">¿Eliminar este respaldo?</span>
                                <span class="text-sm text-secondary-foreground leading-5">Esta acción eliminará el manifiesto y todos los archivos asociados desde MinIO. No se puede deshacer.</span>
                            </div>
                        </div>
                        <div class="rounded-lg bg-accent/50 border border-border p-4 grid grid-cols-2 gap-3 text-sm">
                            <div class="col-span-2 flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Identificador</span>
                                <strong id="backup-delete-reference" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Estado</span>
                                <strong id="backup-delete-status" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Fecha</span>
                                <strong id="backup-delete-date" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Registros</span>
                                <strong id="backup-delete-records" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Peso</span>
                                <strong id="backup-delete-size" class="text-foreground">—</strong>
                            </div>
                            <div class="col-span-2 flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Componentes</span>
                                <strong id="backup-delete-components" class="text-foreground">—</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2.5">
                <button type="button" class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_backup_delete_confirm">Cancelar</button>
                <button type="button" class="kt-btn kt-btn-destructive" id="backup-delete-submit">
                    <i class="ki-filled ki-trash"></i>Eliminar respaldo
                </button>
            </div>
        </div>
    </div>
@endcan

@can('backup.restore')
    <form id="backup_restore_form" action="" method="POST" class="hidden">
        @csrf
        <input type="hidden" name="confirmation" value="RESTORE">
        <input type="hidden" name="integrity_acknowledged" id="backup-restore-integrity-acknowledged" value="0">
    </form>

    <div class="kt-modal kt-modal-center backup-action-modal" data-kt-modal="true" id="modal_backup_restore_confirm">
        <div class="kt-modal-content max-w-[520px] w-full">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Confirmar restauración del respaldo</h3>
                <button type="button" class="kt-modal-close" aria-label="Cerrar modal" data-kt-modal-dismiss="#modal_backup_restore_confirm">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body">
                <div class="kt-card p-5 lg:p-7">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-start gap-3">
                            <span class="inline-flex items-center justify-center size-10 rounded-full bg-warning/10 text-warning shrink-0">
                                <i class="ki-filled ki-arrows-circle text-xl"></i>
                            </span>
                            <div class="flex flex-col gap-1 min-w-0">
                                <span class="text-base font-semibold text-mono">¿Restaurar este respaldo?</span>
                                <span class="text-sm text-secondary-foreground leading-5">Esta acción sobrescribirá los datos actuales de las fuentes seleccionadas. Verifica el respaldo antes de continuar.</span>
                            </div>
                        </div>
                        <div class="rounded-lg bg-accent/50 border border-border p-4 grid grid-cols-2 gap-3 text-sm">
                            <div class="col-span-2 flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Identificador</span>
                                <strong id="backup-restore-reference" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Estado</span>
                                <strong id="backup-restore-status" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Fecha</span>
                                <strong id="backup-restore-date" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Registros</span>
                                <strong id="backup-restore-records" class="text-foreground">—</strong>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Peso</span>
                                <strong id="backup-restore-size" class="text-foreground">—</strong>
                            </div>
                            <div class="col-span-2 flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Componentes</span>
                                <strong id="backup-restore-components" class="text-foreground">—</strong>
                            </div>
                        </div>
                        <div id="backup-restore-integrity-panel" class="rounded-lg bg-muted p-4 text-sm" aria-live="polite">
                            <div class="flex items-start gap-2">
                                <i class="ki-filled ki-shield-tick text-primary text-lg shrink-0"></i>
                                <div class="flex flex-col gap-1 min-w-0">
                                    <strong id="backup-restore-integrity-title" class="text-foreground">Validación pendiente</strong>
                                    <span id="backup-restore-integrity-message" class="text-secondary-foreground">Valida las dependencias antes de restaurar.</span>
                                </div>
                            </div>
                            <ul id="backup-restore-integrity-list" class="list-disc ms-6 mt-3 space-y-1 text-xs hidden"></ul>
                        </div>
                        <label id="backup-restore-warning-ack-wrapper" class="hidden items-start gap-2 rounded-lg bg-warning-light text-warning p-3 text-xs cursor-pointer">
                            <input type="checkbox" id="backup-restore-warning-ack" class="kt-checkbox mt-0.5">
                            <span>Entiendo las advertencias y autorizo continuar con esta restauración parcial.</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2.5">
                <button type="button" class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_backup_restore_confirm">Cancelar</button>
                <button type="button" class="kt-btn kt-btn-outline kt-btn-warning" id="backup-restore-preflight">
                    <i class="ki-filled ki-shield-tick"></i>Validar integridad
                </button>
                <button type="button" class="kt-btn kt-btn-warning" id="backup-restore-submit" disabled>
                    <i class="ki-filled ki-arrows-circle"></i>Restaurar respaldo
                </button>
            </div>
        </div>
    </div>
@endcan

@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-select-all]').forEach((button) => {
        button.addEventListener('click', () => {
            const kind = button.dataset.selectAll;
            document.querySelectorAll(`[data-kind="${kind}"]`).forEach((input) => input.checked = true);
        });
    });

    const full = document.getElementById('backup-full');
    const selection = document.getElementById('backup-selection');
    if (full && selection) {
        full.addEventListener('change', () => {
            selection.classList.toggle('opacity-50', full.checked);
            selection.querySelectorAll('input[type="checkbox"]').forEach((input) => input.disabled = full.checked);
        });
    }

    const backupDeleteForm = document.getElementById('backup_delete_form');
    const backupDeleteModalElement = document.getElementById('modal_backup_delete_confirm');
    const backupDeleteSubmit = document.getElementById('backup-delete-submit');
    const backupRestoreForm = document.getElementById('backup_restore_form');
    const backupRestoreModalElement = document.getElementById('modal_backup_restore_confirm');
    const backupRestorePreflight = document.getElementById('backup-restore-preflight');
    const backupRestoreSubmit = document.getElementById('backup-restore-submit');
    const backupRestoreAck = document.getElementById('backup-restore-warning-ack');
    const backupRestoreAckWrapper = document.getElementById('backup-restore-warning-ack-wrapper');
    const backupRestoreAckInput = document.getElementById('backup-restore-integrity-acknowledged');
    const backupRestoreIntegrityPanel = document.getElementById('backup-restore-integrity-panel');
    const backupRestoreIntegrityTitle = document.getElementById('backup-restore-integrity-title');
    const backupRestoreIntegrityMessage = document.getElementById('backup-restore-integrity-message');
    const backupRestoreIntegrityList = document.getElementById('backup-restore-integrity-list');

    window.openBackupDeleteModal = function (button) {
        if (!backupDeleteForm || !backupDeleteModalElement) return;

        backupDeleteForm.action = button.dataset.deleteUrl || '';
        document.getElementById('backup-delete-reference').textContent = button.dataset.backupReference || '—';
        document.getElementById('backup-delete-status').textContent = button.dataset.backupStatus || '—';
        document.getElementById('backup-delete-date').textContent = button.dataset.backupDate || '—';
        document.getElementById('backup-delete-records').textContent = button.dataset.backupRecords || '0';
        document.getElementById('backup-delete-size').textContent = button.dataset.backupSize || '0.00 MB';
        document.getElementById('backup-delete-components').textContent = `${button.dataset.backupComponents || '0'} archivo(s) en MinIO`;

        if (typeof KTModal !== 'undefined') {
            KTModal.getInstance(backupDeleteModalElement)?.show();
        }
    };

    document.querySelectorAll('.backup-delete-trigger').forEach((button) => {
        button.addEventListener('click', () => window.openBackupDeleteModal(button));
    });

    backupDeleteSubmit?.addEventListener('click', () => {
        if (backupDeleteForm?.action) backupDeleteForm.submit();
    });

    window.openBackupRestoreModal = function (button) {
        if (!backupRestoreForm || !backupRestoreModalElement) return;

        backupRestoreForm.action = button.dataset.restoreUrl || '';
        document.getElementById('backup-restore-reference').textContent = button.dataset.backupReference || '—';
        document.getElementById('backup-restore-status').textContent = button.dataset.backupStatus || '—';
        document.getElementById('backup-restore-date').textContent = button.dataset.backupDate || '—';
        document.getElementById('backup-restore-records').textContent = button.dataset.backupRecords || '0';
        document.getElementById('backup-restore-size').textContent = button.dataset.backupSize || '0.00 MB';
        document.getElementById('backup-restore-components').textContent = `${button.dataset.backupComponents || '0'} archivo(s) en MinIO`;
        backupRestoreForm.dataset.preflightUrl = button.dataset.preflightUrl || '';
        backupRestoreSubmit.disabled = true;
        backupRestorePreflight.disabled = false;
        backupRestorePreflight.innerHTML = '<i class="ki-filled ki-shield-tick"></i>Validar integridad';
        backupRestoreAck.checked = false;
        backupRestoreAckWrapper.classList.add('hidden');
        backupRestoreAckWrapper.classList.remove('flex');
        backupRestoreAckInput.value = '0';
        backupRestoreIntegrityPanel.className = 'rounded-lg bg-muted p-4 text-sm';
        backupRestoreIntegrityTitle.textContent = 'Validación pendiente';
        backupRestoreIntegrityMessage.textContent = 'Valida las dependencias antes de restaurar.';
        backupRestoreIntegrityList.replaceChildren();
        backupRestoreIntegrityList.classList.add('hidden');

        if (typeof KTModal !== 'undefined') {
            KTModal.getInstance(backupRestoreModalElement)?.show();
        }
    };

    document.querySelectorAll('.backup-restore-trigger').forEach((button) => {
        button.addEventListener('click', () => window.openBackupRestoreModal(button));
    });

    function updateRestoreSubmitState() {
        const hasWarning = backupRestoreAckWrapper && !backupRestoreAckWrapper.classList.contains('hidden');
        backupRestoreSubmit.disabled = hasWarning && !backupRestoreAck.checked;
        backupRestoreAckInput.value = backupRestoreAck.checked ? '1' : '0';
    }

    function renderIntegrityResult(result) {
        const status = result.status || 'failed';
        const labels = {
            passed: 'Validación aprobada',
            warning: 'Validación con advertencias',
            blocked: 'Restauración bloqueada',
            failed: 'No fue posible validar',
        };
        const messages = {
            passed: 'No se detectaron dependencias referenciales omitidas.',
            warning: 'Existen dependencias relacionadas que no forman parte del respaldo.',
            blocked: 'Faltan tablas relacionadas necesarias para una restauración segura.',
            failed: 'La validación no pudo completarse. No se debe restaurar todavía.',
        };
        const panelClasses = {
            passed: 'rounded-lg bg-success-light text-success p-4 text-sm',
            warning: 'rounded-lg bg-warning-light text-warning p-4 text-sm',
            blocked: 'rounded-lg bg-destructive/10 text-destructive p-4 text-sm',
            failed: 'rounded-lg bg-destructive/10 text-destructive p-4 text-sm',
        };

        backupRestoreIntegrityPanel.className = panelClasses[status] || panelClasses.failed;
        backupRestoreIntegrityTitle.textContent = labels[status] || labels.failed;
        backupRestoreIntegrityMessage.textContent = messages[status] || messages.failed;
        backupRestoreIntegrityList.replaceChildren();

        const findings = (result.dependencies || []).filter((item) => item.severity !== 'info');
        const recommendations = result.recommendations || [];
        const notes = result.notes || [];
        [...findings.map((item) => {
            if (item.message) return item.message;
            const prefix = item.severity === 'critical' ? 'Bloqueo' : 'Advertencia';
            return `${prefix}: ${item.child_table}.${item.child_column} depende de ${item.parent_table}.${item.parent_column}.`;
        }), ...recommendations, ...notes].forEach((text) => {
            const item = document.createElement('li');
            item.textContent = text;
            backupRestoreIntegrityList.appendChild(item);
        });
        backupRestoreIntegrityList.classList.toggle('hidden', backupRestoreIntegrityList.children.length === 0);

        backupRestoreAckWrapper.classList.toggle('hidden', status !== 'warning');
        backupRestoreAckWrapper.classList.toggle('flex', status === 'warning');
        backupRestoreAck.checked = false;
        backupRestoreAckInput.value = '0';
        backupRestoreSubmit.disabled = status === 'blocked' || status === 'failed' || (status === 'warning');
        if (status === 'passed') backupRestoreSubmit.disabled = false;
    }

    backupRestoreAck?.addEventListener('change', updateRestoreSubmitState);

    backupRestorePreflight?.addEventListener('click', async () => {
        const url = backupRestoreForm?.dataset.preflightUrl;
        if (!url) return;

        backupRestorePreflight.disabled = true;
        backupRestoreSubmit.disabled = true;
        backupRestorePreflight.innerHTML = '<i class="ki-filled ki-loading"></i>Validando...';

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || backupRestoreForm.querySelector('input[name="_token"]')?.value
                || '';
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'La validación falló.');
            renderIntegrityResult(result);
        } catch (error) {
            renderIntegrityResult({status: 'failed'});
            backupRestoreIntegrityMessage.textContent = error.message || 'La validación falló.';
        } finally {
            backupRestorePreflight.disabled = false;
            backupRestorePreflight.innerHTML = '<i class="ki-filled ki-shield-tick"></i>Volver a validar';
        }
    });

    backupRestoreSubmit?.addEventListener('click', () => {
        if (backupRestoreForm?.action) backupRestoreForm.submit();
    });
</script>
@if ($activeBackups > 0)
    <script>
        window.setTimeout(() => window.location.reload(), 5000);
    </script>
@endif
@endpush
