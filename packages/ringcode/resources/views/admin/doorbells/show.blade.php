@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    {{-- Encabezado --}}
    <div class="flex flex-wrap items-center justify-between gap-4 pb-7.5">
        <div class="flex items-center gap-3">
            <a href="{{ route('ringcode.doorbells.index') }}" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Volver a Mis Timbres">
                <i class="ki-filled ki-black-left-line"></i>
            </a>
            <div class="flex flex-col gap-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-medium leading-none text-mono">{{ $doorbell->name }}</h1>
                    <span class="kt-badge kt-badge-sm {{ $doorbell->isCondominium() ? 'kt-badge-info' : 'kt-badge-outline' }}">
                        {{ $doorbell->isCondominium() ? 'Condominio' : 'Individual' }}
                    </span>
                    <span class="kt-badge kt-badge-sm {{ $isOwner ? 'kt-badge-primary' : 'kt-badge-secondary' }}">
                        {{ $isOwner ? 'Propietario' : 'Miembro' }}
                    </span>
                    @if($doorbell->isPaused())
                        <span class="kt-badge kt-badge-sm kt-badge-warning">En pausa</span>
                    @else
                        <span class="kt-badge kt-badge-sm kt-badge-success">Activo</span>
                    @endif
                </div>
                <span class="text-xs text-secondary-foreground">
                    Propietario: {{ $doorbell->owner->firmaActorNombre() }} ({{ $doorbell->owner->correo }})
                </span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $doorbell->qrUrl() }}" target="_blank" rel="noopener noreferrer" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-eye"></i>
                Abrir vista de visitante
            </a>
            @if($isOwner)
                @can('ringcode.doorbells.manage')
                    <form method="POST" action="{{ route('ringcode.doorbells.destroy', $doorbell->uuid) }}"
                          onsubmit="return confirm('¿Eliminar el timbre {{ e($doorbell->name) }}? Su QR dejará de funcionar.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="kt-btn kt-btn-destructive kt-btn-outline kt-btn-sm">
                            <i class="ki-filled ki-trash"></i>
                            Eliminar timbre
                        </button>
                    </form>
                @endcan
            @endif
        </div>
    </div>

    {{-- Banner de código de invitación recién generado --}}
    @if($generatedInviteCode)
        <div class="mb-6 rounded-xl border border-primary/40 bg-primary/10 p-4 flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="text-xs font-semibold uppercase text-primary">Código temporal de invitación (un solo uso)</span>
                <div class="flex items-center gap-3">
                    <span id="generated_code_text" class="text-2xl font-mono font-bold tracking-widest text-mono">{{ $generatedInviteCode }}</span>
                    <button type="button" class="kt-btn kt-btn-primary kt-btn-xs" onclick="navigator.clipboard.writeText('{{ $generatedInviteCode }}')">
                        <i class="ki-filled ki-copy"></i>
                        Copiar código
                    </button>
                </div>
                <span class="text-xs text-secondary-foreground">Expira: {{ $generatedInviteExpires }}</span>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- COLUMNA PRINCIPAL (2/3) --}}
        <div class="lg:col-span-2 flex flex-col gap-6">

            {{-- 1. Configuración y Geovalla --}}
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Configuración y Geovalla</h3>
                </div>
                <div class="kt-card-content">
                    @if($isOwner && auth()->user()->can('ringcode.doorbells.manage'))
                        <form method="POST" action="{{ route('ringcode.doorbells.update', $doorbell->uuid) }}" class="flex flex-col gap-4">
                            @csrf
                            @method('PUT')
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="kt-form-label mb-1" for="edit_name">Nombre del timbre *</label>
                                    <input type="text" id="edit_name" name="name" class="kt-input w-full" value="{{ old('name', $doorbell->name) }}" required maxlength="150">
                                </div>
                                <div>
                                    <label class="kt-form-label mb-1" for="edit_category">Categoría *</label>
                                    <select id="edit_category" name="asset_category" class="kt-select w-full" required>
                                        @foreach($categories as $key => $label)
                                            <option value="{{ $key }}" @selected(old('asset_category', $doorbell->asset_category) === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="rounded-lg border border-border p-4 flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex flex-col">
                                        <span class="text-sm font-medium text-mono">Geovalla (Geofencing GPS)</span>
                                        <span class="text-xs text-secondary-foreground">Si está activa, solo se puede timbrar estando dentro del radio definido.</span>
                                    </div>
                                    <input type="checkbox" name="geofence_enabled" value="1" id="edit_geo_toggle" class="kt-switch kt-switch-sm"
                                           @checked(old('geofence_enabled', $doorbell->geofence_enabled))
                                           onchange="document.getElementById('edit_geo_fields').classList.toggle('hidden', !this.checked)">
                                </div>
                                <div id="edit_geo_fields" class="{{ old('geofence_enabled', $doorbell->geofence_enabled) ? '' : 'hidden' }} flex flex-col gap-3 pt-2 border-t border-border">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs text-secondary-foreground">Coordenadas de referencia</span>
                                        <button type="button" class="kt-btn kt-btn-xs kt-btn-outline" onclick="window.fillGeoFromBrowser('edit_lat', 'edit_lng')">
                                            <i class="ki-filled ki-geolocation"></i>
                                            Usar mi ubicación actual
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <div>
                                            <label class="kt-form-label mb-1" for="edit_lat">Latitud</label>
                                            <input type="number" step="any" id="edit_lat" name="lat" class="kt-input w-full" value="{{ old('lat', $doorbell->lat) }}">
                                        </div>
                                        <div>
                                            <label class="kt-form-label mb-1" for="edit_lng">Longitud</label>
                                            <input type="number" step="any" id="edit_lng" name="lng" class="kt-input w-full" value="{{ old('lng', $doorbell->lng) }}">
                                        </div>
                                        <div>
                                            <label class="kt-form-label mb-1" for="edit_radius">Radio (m)</label>
                                            <input type="number" id="edit_radius" name="radius_meters" class="kt-input w-full" min="{{ $minRadius }}" max="{{ $maxRadius }}" value="{{ old('radius_meters', $doorbell->radius_meters) }}" required>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="flex justify-end">
                                <button type="submit" class="kt-btn kt-btn-primary">Guardar cambios</button>
                            </div>
                        </form>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                            <div>
                                <span class="text-xs text-secondary-foreground block">Categoría</span>
                                <span class="font-medium text-mono">{{ $categories[$doorbell->asset_category] ?? $doorbell->asset_category }}</span>
                            </div>
                            <div>
                                <span class="text-xs text-secondary-foreground block">Geovalla</span>
                                @if($doorbell->geofence_enabled)
                                    <span class="font-medium text-mono">Activa ({{ $doorbell->radius_meters }} m)</span>
                                @else
                                    <span class="text-secondary-foreground">Desactivada</span>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- 2. Miembros / Usuarios vinculados --}}
            @can('ringcode.members.manage')
            <div class="kt-card">
                <div class="kt-card-header flex-wrap gap-2">
                    <h3 class="kt-card-title">Miembros del Timbre ({{ $doorbell->memberRecords->count() }})</h3>
                    @if($isOwner)
                        <form method="POST" action="{{ route('ringcode.doorbells.members.invite-code', $doorbell->uuid) }}">
                            @csrf
                            <button type="submit" class="kt-btn kt-btn-outline kt-btn-sm">
                                <i class="ki-filled ki-shield-tick"></i>
                                Generar código de 8 dígitos
                            </button>
                        </form>
                    @endif
                </div>
                <div class="kt-card-content flex flex-col gap-5">
                    @if($isOwner)
                        <form method="POST" action="{{ route('ringcode.doorbells.members.invite-email', $doorbell->uuid) }}"
                              class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3 p-4 rounded-lg bg-muted/40 border border-border">
                            @csrf
                            <div class="grow">
                                <label class="kt-form-label mb-1" for="invite_email">Invitar miembro por correo registrado</label>
                                <input type="email" id="invite_email" name="email" class="kt-input w-full" placeholder="usuario@ejemplo.com" required>
                            </div>
                            <button type="submit" class="kt-btn kt-btn-primary shrink-0">
                                <i class="ki-filled ki-sms"></i>
                                Enviar invitación
                            </button>
                        </form>
                    @endif

                    <div class="kt-scrollable-x-auto">
                        <table class="kt-table table-auto kt-table-border">
                            <thead>
                                <tr>
                                    <th>Usuario</th>
                                    <th>Correo</th>
                                    <th>Rol</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-secondary-foreground">
                                @foreach($doorbell->memberRecords as $member)
                                    @php
                                        $isMemberOwner = (int) $member->user_id === (int) $doorbell->owner_id;
                                        $isSelf = (int) $member->user_id === (int) auth()->id();
                                    @endphp
                                    <tr>
                                        <td class="font-medium text-mono">{{ $member->user->firmaActorNombre() }}</td>
                                        <td>{{ $member->user->correo }}</td>
                                        <td>
                                            <span class="kt-badge kt-badge-sm {{ $isMemberOwner ? 'kt-badge-primary' : 'kt-badge-secondary' }}">
                                                {{ $isMemberOwner ? 'Propietario' : 'Miembro' }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            @if(! $isMemberOwner && ($isOwner || $isSelf))
                                                <form method="POST" action="{{ route('ringcode.doorbells.members.destroy', [$doorbell->uuid, $member->user_id]) }}"
                                                      onsubmit="return confirm('{{ $isSelf ? '¿Salir de este timbre?' : '¿Expulsar a este miembro del timbre?' }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive kt-btn-outline">
                                                        {{ $isSelf ? 'Salir' : 'Expulsar' }}
                                                    </button>
                                                </form>
                                            @else
                                                <span class="text-xs text-secondary-foreground">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($isOwner && $doorbell->invitations->isNotEmpty())
                        <div class="pt-2 border-t border-border">
                            <h4 class="text-xs font-semibold uppercase text-secondary-foreground mb-2">Invitaciones enviadas recientes</h4>
                            <div class="flex flex-col gap-2">
                                @foreach($doorbell->invitations as $inv)
                                    <div class="flex items-center justify-between text-xs p-2.5 rounded-lg border border-border">
                                        <span class="text-mono font-medium">{{ $inv->invitee_email }}</span>
                                        <span class="kt-badge kt-badge-xs {{ $inv->status === 'pending' ? 'kt-badge-warning' : ($inv->status === 'accepted' ? 'kt-badge-success' : 'kt-badge-secondary') }}">
                                            {{ ucfirst($inv->status) }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
            @endcan

            {{-- 3. Unidades Interiores (solo Condominios) --}}
            @if($doorbell->isCondominium())
                <div class="kt-card">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">Unidades Interiores del Condominio ({{ $doorbell->units->count() }})</h3>
                    </div>
                    <div class="kt-card-content flex flex-col gap-5">
                        @if($isOwner && auth()->user()->can('ringcode.doorbells.manage'))
                            <form method="POST" action="{{ route('ringcode.doorbells.units.store', $doorbell->uuid) }}"
                                  class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end p-4 rounded-lg bg-muted/40 border border-border">
                                @csrf
                                <div>
                                    <label class="kt-form-label mb-1" for="unit_label">Número / Etiqueta *</label>
                                    <input type="text" id="unit_label" name="unit_label" class="kt-input w-full" placeholder="Ej. 302-B" required maxlength="100">
                                </div>
                                <div>
                                    <label class="kt-form-label mb-1" for="unit_owner_email">Correo del residente *</label>
                                    <input type="email" id="unit_owner_email" name="owner_email" class="kt-input w-full" placeholder="residente@ejemplo.com" required>
                                </div>
                                <button type="submit" class="kt-btn kt-btn-primary">
                                    <i class="ki-filled ki-plus-circle"></i>
                                    Agregar unidad
                                </button>
                            </form>
                        @endif

                        @if($doorbell->units->isEmpty())
                            <p class="text-sm text-secondary-foreground">No hay unidades interiores registradas todavía.</p>
                        @else
                            <div class="kt-scrollable-x-auto">
                                <table class="kt-table table-auto kt-table-border">
                                    <thead>
                                        <tr>
                                            <th>Unidad</th>
                                            <th>Residente</th>
                                            <th>Estado</th>
                                            <th class="text-end">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody class="text-secondary-foreground">
                                        @foreach($doorbell->units as $unit)
                                            <tr>
                                                <td class="font-medium text-mono">{{ $unit->unit_label }}</td>
                                                <td>{{ $unit->owner->correo }}</td>
                                                <td>
                                                    <span class="kt-badge kt-badge-sm {{ $unit->isPaused() ? 'kt-badge-warning' : 'kt-badge-success' }}">
                                                        {{ $unit->isPaused() ? 'En pausa' : 'Activa' }}
                                                    </span>
                                                </td>
                                                <td class="text-end">
                                                    @if($isOwner && auth()->user()->can('ringcode.doorbells.manage'))
                                                        <form method="POST" action="{{ route('ringcode.doorbells.units.destroy', [$doorbell->uuid, $unit->uuid]) }}"
                                                              onsubmit="return confirm('¿Desvincular la unidad {{ e($unit->unit_label) }}?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive kt-btn-outline">Desvincular</button>
                                                        </form>
                                                    @else
                                                        <span class="text-xs text-secondary-foreground">—</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- 4. Últimas llamadas --}}
            @can('ringcode.calls.manage')
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Últimas llamadas</h3>
                    <a href="{{ route('ringcode.calls.index', ['doorbell' => $doorbell->uuid]) }}" class="kt-btn kt-btn-outline kt-btn-xs">
                        Ver bitácora completa
                    </a>
                </div>
                <div class="kt-card-content">
                    @if($doorbell->callLogs->isEmpty())
                        <p class="text-sm text-secondary-foreground">Aún no se han registrado llamadas en este timbre.</p>
                    @else
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table table-auto kt-table-border">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Estado</th>
                                        <th>Atendida por</th>
                                    </tr>
                                </thead>
                                <tbody class="text-secondary-foreground">
                                    @foreach($doorbell->callLogs as $log)
                                        <tr>
                                            <td class="text-xs">{{ $log->started_at?->format('d/m/Y H:i:s') }}</td>
                                            <td>
                                                <span class="kt-badge kt-badge-xs {{ $log->status === 'answered' || $log->status === 'ended' ? 'kt-badge-success' : ($log->status === 'ringing' ? 'kt-badge-warning' : 'kt-badge-secondary') }}">
                                                    {{ strtoupper($log->status) }}
                                                </span>
                                            </td>
                                            <td class="text-xs">{{ $log->answeredBy?->firmaActorNombre() ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            @endcan
        </div>

        {{-- COLUMNA LATERAL (1/3) --}}
        <div class="flex flex-col gap-6">
            {{-- Código QR --}}
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Código QR del Timbre</h3>
                </div>
                <div class="kt-card-content flex flex-col items-center gap-4">
                    <div class="p-4 bg-white rounded-xl border border-border w-56 h-56 flex items-center justify-center">
                        <img src="{{ route('ringcode.doorbells.qr', $doorbell->uuid) }}" alt="QR {{ $doorbell->name }}" class="w-full h-full object-contain">
                    </div>
                    <div class="w-full flex items-center gap-2">
                        <input type="text" id="detail_qr_url" value="{{ $doorbell->qrUrl() }}" class="kt-input w-full text-xs" readonly>
                        <button type="button" class="kt-btn kt-btn-outline kt-btn-sm shrink-0" onclick="navigator.clipboard.writeText(document.getElementById('detail_qr_url').value)">
                            <i class="ki-filled ki-copy"></i>
                        </button>
                    </div>
                    <div class="w-full flex flex-col gap-2">
                        <a href="{{ route('ringcode.doorbells.qr', ['uuid' => $doorbell->uuid, 'download' => 1]) }}" class="kt-btn kt-btn-primary w-full justify-center">
                            Descargar SVG imprimible
                        </a>
                        <a href="{{ $doorbell->qrUrl() }}" target="_blank" rel="noopener noreferrer" class="kt-btn kt-btn-outline w-full justify-center">
                            Probar enlace público
                        </a>
                    </div>
                </div>
            </div>

            {{-- Modo Pausa --}}
            @can('ringcode.doorbells.manage')
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Modo Pausa</h3>
                </div>
                <div class="kt-card-content flex flex-col gap-4">
                    @if($doorbell->isPaused())
                        <div class="rounded-lg border border-warning/40 bg-warning/10 p-3.5 text-sm">
                            <div class="font-medium text-mono mb-1">Timbre actualmente en pausa</div>
                            <p class="text-xs text-secondary-foreground">{{ $doorbell->activePauseMessage() }}</p>
                            @if($doorbell->paused_until)
                                <p class="text-xs text-secondary-foreground mt-1">Hasta: {{ $doorbell->paused_until->format('d/m/Y H:i') }}</p>
                            @elseif($doorbell->is_indefinitely_paused)
                                <p class="text-xs text-secondary-foreground mt-1">Duración: Indefinida</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('ringcode.doorbells.resume', $doorbell->uuid) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kt-btn kt-btn-primary w-full justify-center">
                                <i class="ki-filled ki-check"></i>
                                Reactivar timbre ahora
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('ringcode.doorbells.pause', $doorbell->uuid) }}" class="flex flex-col gap-3">
                            @csrf
                            <div>
                                <label class="kt-form-label mb-1" for="show_pause_preset">Duración</label>
                                <select id="show_pause_preset" name="duration_preset" class="kt-select w-full"
                                        onchange="document.getElementById('show_pause_custom').classList.toggle('hidden', this.value !== 'custom')">
                                    <option value="2h">2 horas</option>
                                    <option value="8h">8 horas</option>
                                    <option value="1w">1 semana</option>
                                    <option value="indefinite">Indefinido</option>
                                    <option value="custom">Personalizado</option>
                                </select>
                            </div>
                            <div id="show_pause_custom" class="hidden">
                                <label class="kt-form-label mb-1" for="show_pause_until">Hasta</label>
                                <input type="datetime-local" id="show_pause_until" name="paused_until" class="kt-input w-full">
                            </div>
                            <div>
                                <label class="kt-form-label mb-1" for="show_pause_msg">Mensaje al visitante</label>
                                <textarea id="show_pause_msg" name="pause_message" rows="2" class="kt-textarea w-full" placeholder="Ej. Regresamos en una hora."></textarea>
                            </div>
                            <button type="submit" class="kt-btn kt-btn-outline w-full justify-center">
                                <i class="ki-filled ki-time"></i>
                                Activar modo pausa
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            @endcan
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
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
