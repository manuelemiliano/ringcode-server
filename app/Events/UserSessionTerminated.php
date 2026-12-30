<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class UserSessionTerminated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    // Nivel 6: Definimos el tipo de la propiedad directamente
    public int|string $userId;

    public ?string $jti = null;

    public ?int $ssoSessionId = null;

    /**
     * Recibimos el ID del usuario al que vamos a expulsar.
     * Si se especifica jti/ssoSessionId, solo se expulsa esa sesión específica.
     * Nivel 6: El parámetro DEBE tener el tipo en la firma del método.
     */
    public function __construct(int|string $userId, ?string $jti = null, ?int $ssoSessionId = null)
    {
        $this->userId = $userId;
        $this->jti = $jti;
        $this->ssoSessionId = $ssoSessionId;
    }

    /**
     * Prefijo único del aplicativo para aislar canales privados cuando varios
     * aplicativos comparten el mismo servidor Reverb.
     */
    public static function appChannelPrefix(): string
    {
        $raw = null;

        if (function_exists('app') && app()->bound('config')) {
            $appKey = config('sso.app_key');
            $appName = config('app.name');

            if (is_string($appKey) && trim($appKey) !== '') {
                $raw = $appKey;
            } elseif (is_string($appName) && trim($appName) !== '') {
                $raw = $appName;
            }
        }

        $slug = $raw !== null ? Str::slug($raw, '_') : 'app';

        return $slug !== '' ? $slug : 'app';
    }

    /**
     * Nombre del canal privado de usuario aislado por aplicativo.
     */
    public static function channelName(int|string $userId): string
    {
        return self::appChannelPrefix().'.user.'.$userId;
    }

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(self::channelName($this->userId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'session.terminated';
    }
}