@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        <div class="flex flex-col justify-center gap-1.5">
            <h1 class="text-xl font-medium leading-none text-mono">
                Visitantes Bloqueados
            </h1>
            <p class="text-sm text-secondary-foreground">
                Control centralizado de dispositivos y huellas de navegador bloqueadas en tus timbres (enfoque híbrido).
            </p>
        </div>
        <button type="button" class="kt-btn kt-btn-primary kt-btn-sm" data-kt-modal-toggle="#modal_block_visitor">
            <i class="ki-filled ki-shield-cross"></i>
            Bloquear visitante
        </button>
    </div>

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex-wrap gap-3">
            <h3 class="kt-card-title text-sm">Lista de bloqueos ({{ $blockedCallers->total() }})</h3>
            <form method="GET" action="{{ route('ringcode.blocked-callers.index') }}" class="flex flex-wrap items-center gap-2.5">
                <select name="doorbell" class="kt-select w-52">
                    <option value="">Todos los timbres</option>
                    @foreach($doorbells as $db)
                        <option value="{{ $db->uuid }}" @selected($selectedDoorbellUuid === $db->uuid)>{{ $db->name }}</option>
                    @endforeach
                </select>
                <label class="flex items-center gap-1.5 text-xs text-secondary-foreground cursor-pointer">
                    <input type="checkbox" name="include_expired" value="1" class="kt-checkbox kt-checkbox-sm" @checked($showExpired)>
                    <span>Mostrar expirados</span>
                </label>
                <button type="submit" class="kt-btn kt-btn-outline kt-btn-sm">Filtrar</button>
                @if($selectedDoorbellUuid !== '' || $showExpired)
                    <a href="{{ route('ringcode.blocked-callers.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">Limpiar</a>
                @endif
            </form>
        </div>

        <div class="kt-card-content">
            @if($blockedCallers->isEmpty())
                <div class="p-10 text-center text-sm text-secondary-foreground">
                    No hay visitantes bloqueados con los filtros seleccionados. Puedes bloquear visitantes directamente desde la
                    <a href="{{ route('ringcode.calls.index') }}" class="text-primary hover:underline">Bitácora de Llamadas</a>
                    o desde la app móvil.
                </div>
            @else
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border">
                        <thead>
                            <tr>
                                <th>Visitante / Identificadores</th>
                                <th>Alcance (Timbre)</th>
                                <th>Motivo</th>
                                <th>Intentos</th>
                                <th>Vigencia</th>
                                <th>Bloqueado por</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="text-secondary-foreground">
                            @foreach($blockedCallers as $block)
                                @php
                                    $isActive = $block->isActive();
                                    $fpActive = $block->isFingerprintActive();
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex flex-col gap-1">
                                            <span class="font-medium text-mono">{{ $block->caller_label ?? 'Visitante bloqueado' }}</span>
                                            @if($block->caller_id)
                                                <span class="font-mono text-xs text-secondary-foreground" title="{{ $block->caller_id }}">
                                                    ID: {{ \Illuminate\Support\Str::limit($block->caller_id, 24) }}
                                                </span>
                                            @endif
                                            <div class="flex flex-wrap gap-1">
                                                @if($block->fingerprint_hash)
                                                    <span class="kt-badge kt-badge-xs {{ $fpActive ? 'kt-badge-info' : 'kt-badge-secondary' }}"
                                                          title="Huella de navegador: {{ $block->fingerprint_hash }}">
                                                        Huella {{ $fpActive ? 'activa' : 'expirada' }}
                                                    </span>
                                                @endif
                                                @if($block->ip_subnet_hash)
                                                    <span class="kt-badge kt-badge-xs kt-badge-outline">
                                                        Límite de red activo
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($block->doorbell)
                                            <a href="{{ route('ringcode.doorbells.show', $block->doorbell->uuid) }}" class="font-medium text-mono hover:text-primary">
                                                {{ $block->doorbell->name }}
                                            </a>
                                        @else
                                            <span class="kt-badge kt-badge-sm kt-badge-outline">Todos mis timbres</span>
                                        @endif
                                    </td>
                                    <td class="text-xs max-w-[220px]">{{ $block->reason ?: '—' }}</td>
                                    <td class="text-xs">
                                        <span class="font-medium text-mono">{{ $block->blocked_attempts_count }}</span>
                                        @if($block->last_blocked_at)
                                            <span class="block text-[11px] text-secondary-foreground">
                                                Último: {{ $block->last_blocked_at->format('d/m/Y H:i') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-xs">
                                        @if(! $isActive)
                                            <span class="kt-badge kt-badge-sm kt-badge-secondary">Expirado</span>
                                        @elseif($block->expires_at)
                                            <span class="kt-badge kt-badge-sm kt-badge-warning">
                                                Hasta {{ $block->expires_at->format('d/m/Y H:i') }}
                                            </span>
                                        @else
                                            <span class="kt-badge kt-badge-sm kt-badge-destructive">Permanente</span>
                                        @endif
                                    </td>
                                    <td class="text-xs">
                                        <span class="block text-mono">{{ $block->blockedBy->firmaActorNombre() }}</span>
                                        <span class="text-[11px] text-secondary-foreground">{{ $block->created_at?->format('d/m/Y H:i') }}</span>
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('ringcode.blocked-callers.destroy', $block->id) }}"
                                              onsubmit="return confirm('¿Desbloquear a {{ e($block->caller_label ?? 'este visitante') }}? Podrá volver a timbrar.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="kt-btn kt-btn-xs kt-btn-outline">
                                                <i class="ki-filled ki-check-circle"></i>
                                                Desbloquear
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($blockedCallers->hasPages())
                    <div class="kt-card-footer justify-between flex-wrap gap-3">
                        <span class="text-sm text-secondary-foreground">
                            Mostrando {{ $blockedCallers->firstItem() }}–{{ $blockedCallers->lastItem() }} de {{ $blockedCallers->total() }} registros
                        </span>
                        <div>{{ $blockedCallers->links() }}</div>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>

{{-- MODAL: BLOQUEAR VISITANTE MANUALMENTE --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_block_visitor">
    <div class="kt-modal-content max-w-[500px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Bloquear visitante</h3>
            <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('ringcode.blocked-callers.store') }}">
            @csrf
            <div class="kt-modal-body flex flex-col gap-4">
                <div>
                    <label class="kt-form-label mb-1" for="block_doorbell_uuid">Timbre</label>
                    <select id="block_doorbell_uuid" name="doorbell_uuid" class="kt-select w-full">
                        <option value="">Todos mis timbres</option>
                        @foreach($doorbells as $db)
                            <option value="{{ $db->uuid }}">{{ $db->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="kt-form-label mb-1" for="block_caller_id">Identificador del visitante (caller_id) *</label>
                    <input type="text" id="block_caller_id" name="caller_id" class="kt-input w-full font-mono text-xs"
                           required minlength="6" maxlength="128" placeholder="Ej. 550e8400-e29b-41d4-a716-446655440000">
                </div>
                <div>
                    <label class="kt-form-label mb-1" for="block_caller_label">Etiqueta (opcional)</label>
                    <input type="text" id="block_caller_label" name="caller_label" class="kt-input w-full"
                           maxlength="150" placeholder="Ej. Visitante recurrente">
                </div>
                <div>
                    <label class="kt-form-label mb-1" for="block_duration_preset">Duración</label>
                    <select id="block_duration_preset" name="duration_preset" class="kt-select w-full">
                        <option value="permanent">Permanente</option>
                        <option value="24h">24 horas</option>
                        <option value="7d">7 días</option>
                        <option value="30d">30 días</option>
                    </select>
                </div>
                <div>
                    <label class="kt-form-label mb-1" for="block_reason">Motivo (opcional)</label>
                    <input type="text" id="block_reason" name="reason" class="kt-input w-full"
                           maxlength="255" placeholder="Ej. Llamadas de broma o spam">
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-destructive">Bloquear visitante</button>
            </div>
        </form>
    </div>
</div>
@endsection
