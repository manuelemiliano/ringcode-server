@extends('layouts.backend.base')

@section('content')
    @php
        $activeBackups = count(array_filter($backups, static fn (array $backup): bool => in_array($backup['status'] ?? null, ['pending', 'running', 'restoring'], true)));
    @endphp
    <div class="container-fixed">
        <div class="flex flex-wrap items-center justify-between gap-5 pb-7.5">
            <div>
                <h1 class="text-xl font-semibold text-foreground">Database Backup</h1>
                <p class="text-sm text-muted-foreground mt-1">Respaldo y restauración controlados desde MinIO, sin guardar el catálogo en las bases respaldadas.</p>
            </div>
            <div class="flex items-center gap-2 text-xs text-muted-foreground">
                <span class="kt-badge kt-badge-outline">Disco: {{ $backupDisk }}</span>
                <span class="kt-badge kt-badge-outline">Path: {{ $backupPrefix }}</span>
            </div>
        </div>

        @if ($errors->any())
            <div class="kt-alert kt-alert-danger mb-5" role="alert">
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

        <div class="grid lg:grid-cols-3 gap-5 lg:gap-7.5">
            <div class="lg:col-span-2">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Nuevo respaldo</h2>
                        <span class="text-xs text-muted-foreground">La tarea se encola y el worker genera los archivos en MinIO</span>
                    </div>
                    <div class="card-body">
                        @if (auth()->user()->can('backup.create'))
                            <form method="POST" action="{{ route('admin.backups.store') }}" id="backup-create-form">
                                @csrf
                                <label class="flex items-start gap-3 p-4 rounded-lg bg-accent/40 mb-5 cursor-pointer">
                                    <input type="checkbox" name="full" value="1" id="backup-full" class="kt-checkbox mt-1">
                                    <span>
                                        <span class="block font-semibold text-sm">Respaldo total de la base de datos</span>
                                        <span class="block text-xs text-muted-foreground mt-1">Incluye todas las tablas SQL y todas las colecciones MongoDB disponibles.</span>
                                    </span>
                                </label>

                                <div class="grid md:grid-cols-2 gap-5" id="backup-selection">
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <h3 class="font-semibold text-sm">Tablas SQL</h3>
                                            <button type="button" class="text-xs text-primary" data-select-all="sql">Seleccionar todas</button>
                                        </div>
                                        <div class="border border-border rounded-lg max-h-72 overflow-auto p-3 space-y-2">
                                            @forelse ($sourceCatalog['sql_tables'] as $table)
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" name="sql_tables[]" value="{{ $table }}" data-kind="sql" class="kt-checkbox">
                                                    <span>{{ $table }}</span>
                                                </label>
                                            @empty
                                                <p class="text-xs text-muted-foreground">No se encontraron tablas SQL.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <h3 class="font-semibold text-sm">Colecciones MongoDB</h3>
                                            <button type="button" class="text-xs text-primary" data-select-all="mongo">Seleccionar todas</button>
                                        </div>
                                        <div class="border border-border rounded-lg max-h-72 overflow-auto p-3 space-y-2">
                                            @forelse ($sourceCatalog['mongo_collections'] as $collection)
                                                <label class="flex items-center gap-2 text-sm">
                                                    <input type="checkbox" name="mongo_collections[]" value="{{ $collection }}" data-kind="mongo" class="kt-checkbox">
                                                    <span>{{ $collection }}</span>
                                                </label>
                                            @empty
                                                <p class="text-xs text-muted-foreground">MongoDB no está disponible o no tiene colecciones visibles.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                                <div class="flex justify-end mt-5">
                                    <button type="submit" class="kt-btn kt-btn-primary" id="backup-submit">Encolar respaldo</button>
                                </div>
                            </form>
                        @else
                            <p class="text-sm text-muted-foreground">Tu usuario puede consultar respaldos, pero no crearlos.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Seguridad operativa</h2></div>
                <div class="card-body space-y-4 text-sm">
                    <div class="flex gap-3"><i class="ki-filled ki-lock text-primary text-xl"></i><span>Los manifiestos y dumps no se guardan en MySQL ni MongoDB.</span></div>
                    <div class="flex gap-3"><i class="ki-filled ki-cloud text-primary text-xl"></i><span>Al encolar se crea primero el <strong>manifest.json</strong>; los dumps aparecen en esa misma carpeta cuando el worker termina cada componente.</span></div>
                    <div class="flex gap-3"><i class="ki-filled ki-shield-tick text-primary text-xl"></i><span>Restaurar requiere permiso independiente y confirmación de contraseña.</span></div>
                    <div class="p-3 rounded-lg bg-warning-light text-warning text-xs">Mientras exista una tarea <strong>Pendiente</strong>, <strong>Creando</strong> o <strong>Restaurando</strong>, debe estar activo un worker de colas.</div>
                </div>
            </div>
        </div>

        <div class="card mt-7.5">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Respaldos y tareas en MinIO</h2>
                    <p class="text-xs text-muted-foreground mt-1">{{ count($backups) }} encontrados · {{ $activeBackups }} tarea(s) activa(s)</p>
                </div>
                @if ($activeBackups > 0)
                    <span class="kt-badge kt-badge-warning kt-badge-outline">Actualizando automáticamente</span>
                @endif
            </div>
            <div class="card-body p-0">
                <div class="overflow-x-auto">
                    <table class="kt-table align-middle">
                        <thead><tr><th>Estado</th><th>Fecha</th><th>Registros</th><th>Peso</th><th>Componentes</th><th class="text-end">Acción</th></tr></thead>
                        <tbody>
                        @forelse ($backups as $backup)
                            @php
                                $status = (string) ($backup['status'] ?? 'unknown');
                                $statusClass = match ($status) {
                                    'succeeded', 'restored' => 'kt-badge-success',
                                    'failed' => 'kt-badge-danger',
                                    'pending', 'running', 'restoring' => 'kt-badge-warning',
                                    default => 'kt-badge-secondary',
                                };
                                $label = match ($status) {
                                    'succeeded' => 'Completado', 'restored' => 'Restaurado', 'failed' => 'Fallido',
                                    'running' => 'Creando', 'restoring' => 'Restaurando', 'pending' => 'Pendiente / en cola', default => $status,
                                };
                                $date = $backup['created_at'] ?? null;
                                $updatedAt = $backup['updated_at'] ?? null;
                            @endphp
                            <tr>
                                <td><span class="kt-badge {{ $statusClass }} kt-badge-outline">{{ $label }}</span></td>
                                <td class="text-sm">
                                    {{ $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y H:i:s') : '—' }}
                                    @if ($updatedAt && $updatedAt !== $date)
                                        <span class="block text-xs text-muted-foreground">Actualizado: {{ \Illuminate\Support\Carbon::parse($updatedAt)->format('H:i:s') }}</span>
                                    @endif
                                </td>
                                <td>{{ number_format((int) ($backup['total_records'] ?? 0)) }}</td>
                                <td>{{ number_format(((int) ($backup['total_bytes'] ?? 0)) / 1048576, 2) }} MB</td>
                                <td><span class="text-xs text-muted-foreground">{{ count($backup['components'] ?? []) }} archivo(s)</span></td>
                                <td class="text-end">
                                    @if (auth()->user()->can('backup.restore') && in_array($status, ['succeeded', 'restored'], true))
                                        <form method="POST" action="{{ route('admin.backups.restore', $backup['id']) }}" class="inline restore-form">
                                            @csrf
                                            <input type="hidden" name="confirmation" value="RESTORE">
                                            <button type="submit" class="kt-btn kt-btn-sm kt-btn-danger kt-btn-outline">Restaurar</button>
                                        </form>
                                    @else
                                        <span class="text-xs text-muted-foreground">Sin acción</span>
                                    @endif
                                </td>
                            </tr>
                            @if (!empty($backup['error']))
                                <tr><td colspan="6" class="text-xs text-danger">{{ $backup['error'] }}</td></tr>
                            @endif
                        @empty
                            <tr><td colspan="6" class="text-center text-muted-foreground py-10">Aún no hay respaldos en el prefijo de MinIO.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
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
    document.querySelectorAll('.restore-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm('La restauración sobrescribirá datos actuales. ¿Deseas continuar?')) event.preventDefault();
        });
    });
</script>
@if ($activeBackups > 0)
    <script>
        window.setTimeout(() => window.location.reload(), 5000);
    </script>
@endif
@endpush
