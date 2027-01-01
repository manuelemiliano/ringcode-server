@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        <div class="flex flex-col justify-center gap-1.5">
            <h1 class="text-xl font-medium leading-none text-mono">
                Bitácora de Llamadas
            </h1>
            <p class="text-sm text-secondary-foreground">
                Historial de timbrados recibidos en tus timbres y fotografías temporales de visitantes.
            </p>
        </div>
    </div>

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex-wrap gap-3">
            <h3 class="kt-card-title text-sm">Llamadas registradas</h3>
            <form method="GET" action="{{ route('ringcode.calls.index') }}" class="flex flex-wrap items-center gap-2.5">
                <select name="doorbell" class="kt-select w-52">
                    <option value="">Todos los timbres</option>
                    @foreach($doorbells as $db)
                        <option value="{{ $db->uuid }}" @selected($selectedDoorbellUuid === $db->uuid)>{{ $db->name }}</option>
                    @endforeach
                </select>
                <select name="status" class="kt-select w-40">
                    <option value="">Todos los estados</option>
                    <option value="ringing" @selected($selectedStatus === 'ringing')>Timbrando</option>
                    <option value="answered" @selected($selectedStatus === 'answered')>Contestada</option>
                    <option value="ended" @selected($selectedStatus === 'ended')>Finalizada</option>
                    <option value="cancelled" @selected($selectedStatus === 'cancelled')>Cancelada</option>
                    <option value="missed" @selected($selectedStatus === 'missed')>Perdida</option>
                </select>
                <button type="submit" class="kt-btn kt-btn-outline kt-btn-sm">Filtrar</button>
                @if($selectedDoorbellUuid !== '' || $selectedStatus !== '')
                    <a href="{{ route('ringcode.calls.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">Limpiar</a>
                @endif
            </form>
        </div>

        <div class="kt-card-content">
            @if($calls->isEmpty())
                <div class="p-10 text-center text-sm text-secondary-foreground">
                    No se encontraron llamadas con los filtros seleccionados.
                </div>
            @else
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border">
                        <thead>
                            <tr>
                                <th class="w-20">Foto</th>
                                <th>Timbre</th>
                                <th>Visitante</th>
                                <th>Estado</th>
                                <th>Atendida por</th>
                                <th>Inicio</th>
                                <th>Duración</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="text-secondary-foreground">
                            @foreach($calls as $call)
                                @php
                                    $duration = ($call->answered_at && $call->ended_at)
                                        ? $call->answered_at->diffInSeconds($call->ended_at).' s'
                                        : '—';
                                    $statusBadge = match ($call->status) {
                                        'answered', 'ended' => 'kt-badge-success',
                                        'ringing' => 'kt-badge-warning',
                                        'cancelled' => 'kt-badge-secondary',
                                        default => 'kt-badge-destructive',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        @if($call->snapshot_path)
                                            <button type="button"
                                                    class="block size-12 rounded-lg overflow-hidden border border-border hover:opacity-80"
                                                    onclick="window.openSnapshotModal('{{ route('ringcode.calls.snapshot', $call->uuid) }}', '{{ e($call->doorbell?->name ?? 'Visitante') }} — {{ $call->started_at?->format('d/m/Y H:i:s') }}')">
                                                <img src="{{ route('ringcode.calls.snapshot', $call->uuid) }}" alt="Visitante" class="w-full h-full object-cover" onerror="this.parentElement.innerHTML='<span class=\'text-xs text-secondary-foreground\'>Expirada</span>'">
                                            </button>
                                        @else
                                            <span class="text-xs text-secondary-foreground">Sin foto</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($call->doorbell)
                                            <a href="{{ route('ringcode.doorbells.show', $call->doorbell->uuid) }}" class="font-medium text-mono hover:text-primary">
                                                {{ $call->doorbell->name }}
                                            </a>
                                        @else
                                            <span class="text-secondary-foreground">Timbre eliminado</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($call->visitor_device_id || $call->caller_label)
                                            <div class="flex flex-col gap-0.5">
                                                <span class="text-xs font-medium text-mono">{{ $call->caller_label ?? 'Visitante' }}</span>
                                                @if($call->visitor_device_id)
                                                    <span class="font-mono text-2xs text-secondary-foreground">{{ \Illuminate\Support\Str::limit($call->visitor_device_id, 18) }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-xs text-secondary-foreground">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="kt-badge kt-badge-sm {{ $statusBadge }}">
                                            {{ strtoupper($call->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $call->answeredBy?->firmaActorNombre() ?? '—' }}</td>
                                    <td class="text-xs">{{ $call->started_at?->format('d/m/Y H:i:s') }}</td>
                                    <td class="text-xs">{{ $duration }}</td>
                                    <td class="text-end">
                                        @if(isset($blockedCallIds[$call->id]))
                                            <a href="{{ route('ringcode.blocked-callers.index', ['doorbell' => $call->doorbell?->uuid]) }}"
                                               class="kt-badge kt-badge-sm kt-badge-destructive">
                                                Bloqueado
                                            </a>
                                        @elseif($call->visitor_device_id || $call->visitor_fingerprint)
                                            <form method="POST" action="{{ route('ringcode.blocked-callers.store') }}"
                                                  onsubmit="return confirm('¿Bloquear a {{ e($call->caller_label ?? 'este visitante') }} en {{ e($call->doorbell?->name ?? 'este timbre') }}?');">
                                                @csrf
                                                <input type="hidden" name="call_uuid" value="{{ $call->uuid }}">
                                                <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive kt-btn-outline">
                                                    <i class="ki-filled ki-shield-cross"></i>
                                                    Bloquear
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-2xs text-secondary-foreground">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($calls->hasPages())
                    <div class="kt-card-footer justify-between flex-wrap gap-3">
                        <span class="text-sm text-secondary-foreground">
                            Mostrando {{ $calls->firstItem() }}–{{ $calls->lastItem() }} de {{ $calls->total() }} llamadas
                        </span>
                        <div>{{ $calls->links() }}</div>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>

{{-- MODAL: SNAPSHOT DE VISITANTE --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_snapshot">
    <div class="kt-modal-content max-w-[540px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title" id="snapshot_modal_title">Captura del visitante</h3>
            <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body flex justify-center">
            <img id="snapshot_modal_img" src="" alt="Captura del visitante" class="max-h-[420px] rounded-xl object-contain border border-border">
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.openSnapshotModal = function (url, title) {
    document.getElementById('snapshot_modal_title').textContent = title;
    document.getElementById('snapshot_modal_img').src = url;
    const el = document.querySelector('#modal_snapshot');
    if (el && window.KTModal && typeof window.KTModal.getOrCreateInstance === 'function') {
        window.KTModal.getOrCreateInstance(el).show();
    }
};
</script>
@endpush
