@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        <div class="flex flex-col justify-center gap-1.5">
            <h1 class="text-xl font-medium leading-none text-mono">
                Mis Dispositivos
            </h1>
            <p class="text-sm text-secondary-foreground">
                Dispositivos móviles vinculados a tu cuenta de Ring Code para recibir timbrados y notificaciones push (FCM).
            </p>
        </div>
    </div>

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header">
            <h3 class="kt-card-title text-sm">Dispositivos registrados ({{ $devices->count() }})</h3>
        </div>
        <div class="kt-card-content">
            @if($devices->isEmpty())
                <div class="p-10 text-center text-sm text-secondary-foreground">
                    Aún no has vinculado ningún dispositivo móvil. Inicia sesión desde la aplicación Android de Ring Code para registrarlo automáticamente.
                </div>
            @else
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border">
                        <thead>
                            <tr>
                                <th>ID de Dispositivo</th>
                                <th>Plataforma</th>
                                <th>Push (FCM)</th>
                                <th>Última actividad</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="text-secondary-foreground">
                            @foreach($devices as $device)
                                @php
                                    $token = (string) ($device->fcm_token ?? '');
                                    $hasRealToken = $token !== '' && $token !== 'pending_fcm_token' && strlen($token) >= 32;
                                @endphp
                                <tr>
                                    <td class="font-mono text-xs text-mono">{{ $device->device_id }}</td>
                                    <td>
                                        <span class="kt-badge kt-badge-sm kt-badge-outline uppercase">
                                            {{ $device->platform }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($hasRealToken)
                                            <span class="kt-badge kt-badge-sm kt-badge-success">Token activo</span>
                                        @elseif($token !== '')
                                            <span class="kt-badge kt-badge-sm kt-badge-warning">Pendiente</span>
                                        @else
                                            <span class="kt-badge kt-badge-sm kt-badge-secondary">Desvinculado</span>
                                        @endif
                                    </td>
                                    <td class="text-xs">{{ $device->last_active_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('ringcode.devices.destroy', $device->id) }}"
                                              onsubmit="return confirm('¿Desvincular este dispositivo de tu cuenta?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive kt-btn-outline">
                                                <i class="ki-filled ki-trash"></i>
                                                Desvincular
                                            </button>
                                        </form>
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
@endsection
