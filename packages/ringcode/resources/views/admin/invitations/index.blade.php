@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        <div class="flex flex-col justify-center gap-1.5">
            <h1 class="text-xl font-medium leading-none text-mono">
                Invitaciones Ring Code
            </h1>
            <p class="text-sm text-secondary-foreground">
                Acepta o rechaza invitaciones recibidas, o canjea un código temporal de 8 dígitos para vincularte a un timbre.
            </p>
        </div>
    </div>

    <div class="grid gap-6">
        {{-- Canje de código de 8 dígitos --}}
        <div class="kt-card">
            <div class="kt-card-header">
                <h3 class="kt-card-title">Canjear código de invitación (8 dígitos)</h3>
            </div>
            <div class="kt-card-content">
                <form method="POST" action="{{ route('ringcode.invitations.redeem') }}" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3 max-w-xl">
                    @csrf
                    <div class="grow">
                        <label class="kt-form-label mb-1" for="redeem_code">Código temporal</label>
                        <input type="text" id="redeem_code" name="code" class="kt-input w-full uppercase font-mono tracking-widest" placeholder="ABCD1234" minlength="8" maxlength="8" required>
                    </div>
                    <button type="submit" class="kt-btn kt-btn-primary shrink-0">
                        <i class="ki-filled ki-check"></i>
                        Canjear código
                    </button>
                </form>
            </div>
        </div>

        {{-- Bandeja de invitaciones recibidas pendientes --}}
        <div class="kt-card kt-card-grid min-w-full">
            <div class="kt-card-header">
                <h3 class="kt-card-title">Invitaciones pendientes ({{ $pendingReceived->count() }})</h3>
            </div>
            <div class="kt-card-content">
                @if($pendingReceived->isEmpty())
                    <div class="p-8 text-center text-sm text-secondary-foreground">
                        No tienes invitaciones pendientes en tu bandeja.
                    </div>
                @else
                    <div class="kt-scrollable-x-auto">
                        <table class="kt-table table-auto kt-table-border">
                            <thead>
                                <tr>
                                    <th>Timbre</th>
                                    <th>Tipo</th>
                                    <th>Invitado por</th>
                                    <th>Fecha</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-secondary-foreground">
                                @foreach($pendingReceived as $invitation)
                                    <tr>
                                        <td class="font-medium text-mono">{{ $invitation->doorbell->name }}</td>
                                        <td>
                                            <span class="kt-badge kt-badge-sm kt-badge-outline">
                                                {{ $invitation->doorbell->isCondominium() ? 'Condominio' : 'Individual' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="flex flex-col">
                                                <span class="text-sm text-mono">{{ $invitation->inviter->firmaActorNombre() }}</span>
                                                <span class="text-xs text-secondary-foreground">{{ $invitation->inviter->correo }}</span>
                                            </div>
                                        </td>
                                        <td class="text-xs">{{ $invitation->created_at?->format('d/m/Y H:i') }}</td>
                                        <td class="text-end">
                                            <div class="flex items-center justify-end gap-2">
                                                <form method="POST" action="{{ route('ringcode.invitations.accept', $invitation->id) }}">
                                                    @csrf
                                                    <button type="submit" class="kt-btn kt-btn-primary kt-btn-sm">
                                                        <i class="ki-filled ki-check"></i>
                                                        Aceptar
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('ringcode.invitations.reject', $invitation->id) }}">
                                                    @csrf
                                                    <button type="submit" class="kt-btn kt-btn-outline kt-btn-sm">
                                                        <i class="ki-filled ki-cross"></i>
                                                        Rechazar
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Invitaciones enviadas e historial --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Invitaciones que enviaste</h3>
                </div>
                <div class="kt-card-content">
                    @if($sentInvitations->isEmpty())
                        <p class="text-sm text-secondary-foreground">No has enviado invitaciones por correo.</p>
                    @else
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table table-auto kt-table-border">
                                <thead>
                                    <tr>
                                        <th>Timbre</th>
                                        <th>Correo invitado</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody class="text-secondary-foreground">
                                    @foreach($sentInvitations as $sent)
                                        <tr>
                                            <td class="font-medium text-mono">{{ $sent->doorbell?->name ?? 'Timbre eliminado' }}</td>
                                            <td class="text-xs">{{ $sent->invitee_email }}</td>
                                            <td>
                                                <span class="kt-badge kt-badge-xs {{ $sent->status === 'pending' ? 'kt-badge-warning' : ($sent->status === 'accepted' ? 'kt-badge-success' : 'kt-badge-secondary') }}">
                                                    {{ ucfirst($sent->status) }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title">Historial de invitaciones recibidas</h3>
                </div>
                <div class="kt-card-content">
                    @if($historyReceived->isEmpty())
                        <p class="text-sm text-secondary-foreground">Sin invitaciones procesadas previamente.</p>
                    @else
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table table-auto kt-table-border">
                                <thead>
                                    <tr>
                                        <th>Timbre</th>
                                        <th>De</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody class="text-secondary-foreground">
                                    @foreach($historyReceived as $hist)
                                        <tr>
                                            <td class="font-medium text-mono">{{ $hist->doorbell?->name ?? 'Timbre eliminado' }}</td>
                                            <td class="text-xs">{{ $hist->inviter?->correo ?? '—' }}</td>
                                            <td>
                                                <span class="kt-badge kt-badge-xs {{ $hist->status === 'accepted' ? 'kt-badge-success' : 'kt-badge-secondary' }}">
                                                    {{ ucfirst($hist->status) }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
