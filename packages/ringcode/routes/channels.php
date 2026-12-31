<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Support\Facades\Broadcast;
use RingCode\Models\CallLog;

// RingCode: Canal privado del residente (private-user.{user_id})
Broadcast::channel('user.{user_id}', function (mixed $user, int|string $userId): bool {
    return $user instanceof Usuario && (int) $user->id === (int) $userId;
});

// RingCode: Canal privado de señalización WebRTC por llamada (private-call.{call_uuid})
Broadcast::channel('call.{call_uuid}', function (mixed $user, string $callUuid): bool {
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
