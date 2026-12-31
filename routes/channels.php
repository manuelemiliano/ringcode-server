<?php

use App\Events\UserSessionTerminated;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('{app}.user.{id}', function ($user, string $app, $id) {
    // El usuario solo puede escuchar su propio canal dentro de este aplicativo
    return $app === UserSessionTerminated::appChannelPrefix()
        && (int) $user->id === (int) $id;
});

// Canal para monitoreo de sesiones (Solo Admins)
Broadcast::channel('admin.sessions', function ($user) {
    return $user->can('sessions.manage') || $user->hasRole('Super Admin');
});

// Canal para diagnóstico y monitoreo en vivo de Laravel Reverb
Broadcast::channel('admin.reverb', function ($user) {
    return $user->can('reverb.view') || $user->hasRole('Super Admin');
});
