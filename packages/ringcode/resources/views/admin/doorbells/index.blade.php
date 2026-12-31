@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        <div class="flex flex-col justify-center gap-1.5">
            <h1 class="text-xl font-medium leading-none text-mono">
                Mis Timbres
            </h1>
            <p class="text-sm text-secondary-foreground">
                Administra tus timbres digitales, códigos QR, geovallas, modo pausa, miembros y condominios.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @can('ringcode.invitations.manage')
                <a href="{{ route('ringcode.invitations.index') }}" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-sms"></i>
                    Invitaciones / Canjear código
                </a>
            @endcan
            @can('ringcode.doorbells.manage')
                <button type="button" class="kt-btn kt-btn-primary" data-kt-modal-toggle="#modal_create_doorbell">
                    <i class="ki-filled ki-plus-circle"></i>
                    Nuevo Timbre
                </button>
            @endcan
        </div>
    </div>

    {{-- Tarjetas KPI --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-6">
        <div class="kt-card p-5 flex items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="text-xs font-medium uppercase text-secondary-foreground">Total de Timbres</span>
                <span class="text-2xl font-semibold text-mono">{{ $stats['total'] }}</span>
            </div>
            <div class="flex items-center justify-center size-11 rounded-lg bg-primary/10 text-primary">
                <i class="ki-filled ki-notification-bing text-2xl"></i>
            </div>
        </div>
        <div class="kt-card p-5 flex items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="text-xs font-medium uppercase text-secondary-foreground">Propios</span>
                <span class="text-2xl font-semibold text-mono">{{ $stats['owned'] }}</span>
            </div>
            <div class="flex items-center justify-center size-11 rounded-lg bg-success/10 text-success">
                <i class="ki-filled ki-shield-tick text-2xl"></i>
            </div>
        </div>
        <div class="kt-card p-5 flex items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="text-xs font-medium uppercase text-secondary-foreground">Compartidos conmigo</span>
                <span class="text-2xl font-semibold text-mono">{{ $stats['shared'] }}</span>
            </div>
            <div class="flex items-center justify-center size-11 rounded-lg bg-info/10 text-info">
                <i class="ki-filled ki-users text-2xl"></i>
            </div>
        </div>
        <div class="kt-card p-5 flex items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="text-xs font-medium uppercase text-secondary-foreground">En pausa</span>
                <span class="text-2xl font-semibold text-mono">{{ $stats['paused'] }}</span>
            </div>
            <div class="flex items-center justify-center size-11 rounded-lg bg-warning/10 text-warning">
                <i class="ki-filled ki-time text-2xl"></i>
            </div>
        </div>
    </div>

    {{-- Tabla principal --}}
    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex-wrap gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('ringcode.doorbells.index', array_filter(['q' => $search])) }}"
                   class="kt-btn kt-btn-sm {{ $roleFilter === '' ? 'kt-btn-primary' : 'kt-btn-outline' }}">
                    Todos
                </a>
                <a href="{{ route('ringcode.doorbells.index', array_filter(['role' => 'owner', 'q' => $search])) }}"
                   class="kt-btn kt-btn-sm {{ $roleFilter === 'owner' ? 'kt-btn-primary' : 'kt-btn-outline' }}">
                    Propios
                </a>
                <a href="{{ route('ringcode.doorbells.index', array_filter(['role' => 'member', 'q' => $search])) }}"
                   class="kt-btn kt-btn-sm {{ $roleFilter === 'member' ? 'kt-btn-primary' : 'kt-btn-outline' }}">
                    Compartidos
                </a>
            </div>
            <form method="GET" action="{{ route('ringcode.doorbells.index') }}" class="flex items-center gap-2">
                @if($roleFilter !== '')
                    <input type="hidden" name="role" value="{{ $roleFilter }}">
                @endif
                <label class="kt-input">
                    <i class="ki-filled ki-magnifier"></i>
                    <input type="text" name="q" value="{{ $search }}" placeholder="Buscar timbre..." />
                </label>
                <button type="submit" class="kt-btn kt-btn-outline kt-btn-sm">Buscar</button>
            </form>
        </div>

        <div class="kt-card-content">
            @if($doorbells->isEmpty())
                <div class="p-10 text-center flex flex-col items-center gap-3">
                    <div class="flex items-center justify-center size-14 rounded-full bg-muted text-secondary-foreground">
                        <i class="ki-filled ki-notification-bing text-3xl"></i>
                    </div>
                    <h3 class="text-base font-medium text-mono">No tienes timbres registrados aún</h3>
                    <p class="text-sm text-secondary-foreground max-w-md">
                        Crea tu primer timbre digital para generar su código QR o canjea un código de invitación de 8 dígitos para unirte a un timbre existente.
                    </p>
                    @can('ringcode.doorbells.manage')
                        <button type="button" class="kt-btn kt-btn-primary kt-btn-sm mt-2" data-kt-modal-toggle="#modal_create_doorbell">
                            <i class="ki-filled ki-plus-circle"></i>
                            Crear mi primer timbre
                        </button>
                    @endcan
                </div>
            @else
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border">
                        <thead>
                            <tr>
                                <th class="min-w-[220px]">Timbre</th>
                                <th class="min-w-[120px]">Tipo / Rol</th>
                                <th class="min-w-[140px]">Geovalla</th>
                                <th class="min-w-[130px]">Estado</th>
                                <th class="min-w-[120px] text-center">Miembros / Unidades</th>
                                <th class="min-w-[200px] text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="text-secondary-foreground">
                            @foreach($doorbells as $doorbell)
                                @php
                                    $isOwner = $doorbell->isOwner(auth()->user());
                                    $isPaused = $doorbell->isPaused();
                                    $catLabel = $categories[$doorbell->asset_category] ?? ucfirst((string) $doorbell->asset_category);
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex flex-col gap-0.5">
                                            <a href="{{ route('ringcode.doorbells.show', $doorbell->uuid) }}"
                                               class="text-sm font-medium text-mono hover:text-primary">
                                                {{ $doorbell->name }}
                                            </a>
                                            <span class="text-xs text-secondary-foreground">
                                                {{ $catLabel }}
                                                @if($doorbell->unit_label)
                                                    · Interior {{ $doorbell->unit_label }}
                                                @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-1.5">
                                            <span class="kt-badge kt-badge-sm {{ $doorbell->isCondominium() ? 'kt-badge-info' : 'kt-badge-outline' }}">
                                                {{ $doorbell->isCondominium() ? 'Condominio' : 'Individual' }}
                                            </span>
                                            <span class="kt-badge kt-badge-sm {{ $isOwner ? 'kt-badge-primary' : 'kt-badge-secondary' }}">
                                                {{ $isOwner ? 'Propietario' : 'Miembro' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        @if($doorbell->geofence_enabled)
                                            <span class="kt-badge kt-badge-sm kt-badge-success kt-badge-outline">
                                                <i class="ki-filled ki-geolocation text-xs me-1"></i>
                                                {{ $doorbell->radius_meters }} m
                                            </span>
                                        @else
                                            <span class="text-xs text-secondary-foreground">Desactivada</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($isPaused)
                                            <span class="kt-badge kt-badge-sm kt-badge-warning">
                                                <i class="ki-filled ki-time text-xs me-1"></i>
                                                En pausa
                                            </span>
                                        @else
                                            <span class="kt-badge kt-badge-sm kt-badge-success">
                                                Activo
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="flex items-center justify-center gap-3 text-xs">
                                            <span title="Miembros">
                                                <i class="ki-filled ki-users me-0.5"></i> {{ max(1, (int) $doorbell->member_records_count) }}
                                            </span>
                                            @if($doorbell->isCondominium())
                                                <span title="Unidades interiores">
                                                    <i class="ki-filled ki-element-11 me-0.5"></i> {{ (int) $doorbell->units_count }}
                                                </span>
                                            @endif
                                            <span title="Llamadas registradas">
                                                <i class="ki-filled ki-call me-0.5"></i> {{ (int) $doorbell->call_logs_count }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <a href="{{ route('ringcode.doorbells.show', $doorbell->uuid) }}"
                                               class="kt-btn kt-btn-sm kt-btn-primary kt-btn-outline"
                                               title="Administrar timbre">
                                                <i class="ki-filled ki-setting-2"></i>
                                                Administrar
                                            </a>
                                            <button type="button"
                                                    class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline"
                                                    title="Ver código QR"
                                                    onclick="window.openQrPreview('{{ e($doorbell->name) }}', '{{ route('ringcode.doorbells.qr', $doorbell->uuid) }}', '{{ route('ringcode.doorbells.qr', ['uuid' => $doorbell->uuid, 'download' => 1]) }}', '{{ $doorbell->qrUrl() }}')">
                                                <i class="ki-filled ki-eye"></i>
                                            </button>
                                            @can('ringcode.doorbells.manage')
                                                @if($isPaused)
                                                    <form method="POST" action="{{ route('ringcode.doorbells.resume', $doorbell->uuid) }}" class="inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" title="Reactivar timbre">
                                                            <i class="ki-filled ki-check text-success"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <button type="button"
                                                            class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline"
                                                            title="Pausar timbre"
                                                            onclick="window.openPauseModal('{{ e($doorbell->name) }}', '{{ route('ringcode.doorbells.pause', $doorbell->uuid) }}')">
                                                        <i class="ki-filled ki-time text-warning"></i>
                                                    </button>
                                                @endif
                                                @if($isOwner)
                                                    <button type="button"
                                                            class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline"
                                                            title="Eliminar timbre"
                                                            onclick="window.openDeleteDoorbellModal('{{ e($doorbell->name) }}', '{{ route('ringcode.doorbells.destroy', $doorbell->uuid) }}')">
                                                        <i class="ki-filled ki-trash text-destructive"></i>
                                                    </button>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($doorbells->hasPages())
                    <div class="kt-card-footer justify-between flex-wrap gap-3">
                        <span class="text-sm text-secondary-foreground">
                            Mostrando {{ $doorbells->firstItem() }}–{{ $doorbells->lastItem() }} de {{ $doorbells->total() }} timbres
                        </span>
                        <div>
                            {{ $doorbells->links() }}
                        </div>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>

{{-- MODAL: NUEVO TIMBRE --}}
@can('ringcode.doorbells.manage')
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_create_doorbell">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form method="POST" action="{{ route('ringcode.doorbells.store') }}">
            @csrf
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Nuevo Timbre Digital</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div>
                    <label class="kt-form-label mb-1" for="create_name">Nombre del timbre *</label>
                    <input type="text" id="create_name" name="name" class="kt-input w-full" placeholder="Ej. Casa Principal, Oficina 204, Residencial Norte" required maxlength="150" value="{{ old('name') }}">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1" for="create_type">Tipo *</label>
                        <select id="create_type" name="type" class="kt-select w-full" required>
                            <option value="individual" @selected(old('type') === 'individual')>Individual</option>
                            <option value="condominium" @selected(old('type') === 'condominium')>Condominio (QR maestro)</option>
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1" for="create_category">Categoría</label>
                        <select id="create_category" name="asset_category" class="kt-select w-full">
                            @foreach($categories as $key => $label)
                                <option value="{{ $key }}" @selected(old('asset_category', 'home') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="rounded-lg border border-border p-4 flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex flex-col">
                            <span class="text-sm font-medium text-mono">Geovalla (Geofencing GPS)</span>
                            <span class="text-xs text-secondary-foreground">Exige que el visitante esté físicamente cerca del QR para timbrar.</span>
                        </div>
                        <input type="checkbox" name="geofence_enabled" value="1" id="create_geo_toggle" class="kt-switch kt-switch-sm" @checked(old('geofence_enabled')) onchange="document.getElementById('create_geo_fields').classList.toggle('hidden', !this.checked)">
                    </div>

                    <div id="create_geo_fields" class="{{ old('geofence_enabled') ? '' : 'hidden' }} flex flex-col gap-3 pt-2 border-t border-border">
                        <div class="flex items-center justify-between">
                            <span class="text-xs text-secondary-foreground">Coordenadas del timbre</span>
                            <button type="button" class="kt-btn kt-btn-xs kt-btn-outline" onclick="window.fillGeoFromBrowser('create_lat', 'create_lng')">
                                <i class="ki-filled ki-geolocation"></i>
                                Usar mi ubicación actual
                            </button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="kt-form-label mb-1" for="create_lat">Latitud</label>
                                <input type="number" step="any" id="create_lat" name="lat" class="kt-input w-full" placeholder="19.432608" value="{{ old('lat') }}">
                            </div>
                            <div>
                                <label class="kt-form-label mb-1" for="create_lng">Longitud</label>
                                <input type="number" step="any" id="create_lng" name="lng" class="kt-input w-full" placeholder="-99.133209" value="{{ old('lng') }}">
                            </div>
                            <div>
                                <label class="kt-form-label mb-1" for="create_radius">Radio (m)</label>
                                <input type="number" id="create_radius" name="radius_meters" class="kt-input w-full" min="{{ $minRadius }}" max="{{ $maxRadius }}" value="{{ old('radius_meters', $defaultRadius) }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Crear Timbre</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL: PAUSAR TIMBRE --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_pause_doorbell">
    <div class="kt-modal-content max-w-[480px] w-full">
        <form id="form_pause_doorbell" method="POST" action="">
            @csrf
            <div class="kt-modal-header">
                <h3 class="kt-modal-title" id="modal_pause_title">Pausar Timbre</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div>
                    <label class="kt-form-label mb-1" for="pause_preset">Duración *</label>
                    <select id="pause_preset" name="duration_preset" class="kt-select w-full" onchange="document.getElementById('pause_custom_wrap').classList.toggle('hidden', this.value !== 'custom')">
                        <option value="2h">2 horas</option>
                        <option value="8h">8 horas</option>
                        <option value="1w">1 semana</option>
                        <option value="indefinite">Indefinido</option>
                        <option value="custom">Fecha y hora personalizada</option>
                    </select>
                </div>
                <div id="pause_custom_wrap" class="hidden">
                    <label class="kt-form-label mb-1" for="pause_until">Pausar hasta *</label>
                    <input type="datetime-local" id="pause_until" name="paused_until" class="kt-input w-full">
                </div>
                <div>
                    <label class="kt-form-label mb-1" for="pause_message">Mensaje visible al visitante</label>
                    <textarea id="pause_message" name="pause_message" rows="3" class="kt-textarea w-full" placeholder="Ej. No estamos disponibles en este momento, regresa más tarde."></textarea>
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Activar Pausa</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL: ELIMINAR TIMBRE --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_doorbell">
    <div class="kt-modal-content max-w-[460px] w-full">
        <form id="form_delete_doorbell" method="POST" action="">
            @csrf
            @method('DELETE')
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Eliminar Timbre</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body">
                <p class="text-sm text-secondary-foreground">
                    ¿Seguro que deseas eliminar el timbre <strong class="text-mono" id="delete_doorbell_name"></strong>? Su código QR dejará de funcionar inmediatamente.
                </p>
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-destructive">Eliminar</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- MODAL: VISTA PREVIA QR --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_qr_preview">
    <div class="kt-modal-content max-w-[440px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title" id="qr_preview_title">Código QR</h3>
            <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body flex flex-col items-center gap-4">
            <div class="p-4 bg-white rounded-xl border border-border">
                <img id="qr_preview_img" src="" alt="Código QR" class="w-56 h-56 object-contain">
            </div>
            <div class="w-full flex items-center gap-2">
                <input type="text" id="qr_preview_url" class="kt-input w-full text-xs" readonly>
                <button type="button" class="kt-btn kt-btn-outline kt-btn-sm shrink-0" onclick="navigator.clipboard.writeText(document.getElementById('qr_preview_url').value)">
                    <i class="ki-filled ki-copy"></i>
                    Copiar
                </button>
            </div>
        </div>
        <div class="kt-modal-footer justify-between gap-2">
            <a id="qr_preview_open" href="#" target="_blank" rel="noopener noreferrer" class="kt-btn kt-btn-outline kt-btn-sm">
                Abrir enlace
            </a>
            <a id="qr_preview_download" href="#" class="kt-btn kt-btn-primary kt-btn-sm">
                Descargar SVG
            </a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.showKtModal = function (selector) {
    const el = document.querySelector(selector);
    if (!el) return;
    if (window.KTModal && typeof window.KTModal.getOrCreateInstance === 'function') {
        window.KTModal.getOrCreateInstance(el).show();
    } else if (window.KTModal && typeof window.KTModal.getInstance === 'function') {
        const inst = window.KTModal.getInstance(el);
        if (inst) inst.show();
    }
};

window.openQrPreview = function (name, imgUrl, downloadUrl, publicUrl) {
    document.getElementById('qr_preview_title').textContent = 'QR — ' + name;
    document.getElementById('qr_preview_img').src = imgUrl;
    document.getElementById('qr_preview_download').href = downloadUrl;
    document.getElementById('qr_preview_open').href = publicUrl;
    document.getElementById('qr_preview_url').value = publicUrl;
    window.showKtModal('#modal_qr_preview');
};

window.openPauseModal = function (name, actionUrl) {
    document.getElementById('modal_pause_title').textContent = 'Pausar — ' + name;
    document.getElementById('form_pause_doorbell').action = actionUrl;
    window.showKtModal('#modal_pause_doorbell');
};

window.openDeleteDoorbellModal = function (name, actionUrl) {
    document.getElementById('delete_doorbell_name').textContent = name;
    document.getElementById('form_delete_doorbell').action = actionUrl;
    window.showKtModal('#modal_delete_doorbell');
};

window.fillGeoFromBrowser = function (latId, lngId) {
    if (!navigator.geolocation) {
        alert('Tu navegador no soporta geolocalización GPS.');
        return;
    }
    navigator.geolocation.getCurrentPosition(
        function (pos) {
            document.getElementById(latId).value = pos.coords.latitude.toFixed(6);
            document.getElementById(lngId).value = pos.coords.longitude.toFixed(6);
        },
        function () {
            alert('No se pudo obtener la ubicación actual. Verifica permisos GPS y conexión HTTPS.');
        },
        { enableHighAccuracy: true, timeout: 10000 }
    );
};
</script>
@endpush
