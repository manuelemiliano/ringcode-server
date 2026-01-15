<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{id}', function ($user, $id) {
    // El usuario solo puede escuchar su propio canal
    return (int) $user->id === (int) $id;
});
