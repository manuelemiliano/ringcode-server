<?php

use App\Events\UserSessionTerminated;
use App\Models\CallLog;
use App\Models\Usuario;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('{app}.user.{id}', function ($user, string $app, $id) {
    // El usuario solo puede escuchar su propio canal dentro de este aplicativo
    return $app === UserSessionTerminated::appChannelPrefix()
        && (int) $user->id === (int) $id;
});

// RingCode: Canal privado del residente (private-user.{user_id})
Broadcast::channel('user.{user_id}', function ($user, $userId): bool {
    return $user instanceof Usuario && (int) $user->id === (int) $userId;
});

// RingCode: Canal privado de señalización WebRTC por llamada (private-call.{call_uuid})
Broadcast::channel('call.{call_uuid}', function ($user, string $callUuid): bool {
    if (! $user instanceof Usuario) {
        return false;
    }

    $call = CallLog::query()
        ->with('doorbell')
        ->where('uuid', $callUuid)
        ->first();

    if (! $call instanceof CallLog || ! $call->isActive()) {
        return false;
    }

    return $call->doorbell->hasAccess($user);
});

// Canal para monitoreo de sesiones (Solo Admins)
Broadcast::channel('admin.sessions', function ($user) {
    return $user->can('sessions.manage') || $user->hasRole('Super Admin');
});

// Canal para diagnóstico y monitoreo en vivo de Laravel Reverb
Broadcast::channel('admin.reverb', function ($user) {
    return $user->can('reverb.view') || $user->hasRole('Super Admin');
});
