<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\ActiveSessionsChanged;
use App\Events\ArchitectureMapGenerated;
use App\Events\UserConfigUpdated;
use App\Events\UserSessionTerminated;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EventsTest extends TestCase
{
    #[Test]
    public function active_sessions_changed_configura_canal_privado_y_alias(): void
    {
        $event = new ActiveSessionsChanged('login', 'Nuevo acceso', 42);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
        $this->assertSame('login', $event->type);
        $this->assertSame('Nuevo acceso', $event->message);
        $this->assertSame(42, $event->userId);
        $this->assertSame('sessions.updated', $event->broadcastAs());

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-admin.sessions', $channels[0]->name);
    }

    #[Test]
    public function architecture_map_generated_emite_en_canal_architecture_tracker(): void
    {
        $event = new ArchitectureMapGenerated('https://cdn.local/map.svg');

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
        $this->assertSame('https://cdn.local/map.svg', $event->imageUrl);

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(Channel::class, $channels[0]);
        $this->assertSame('architecture-tracker', $channels[0]->name);
    }

    #[Test]
    public function user_config_updated_emite_en_canal_privado_de_usuario_con_mensaje_por_defecto(): void
    {
        $event = new UserConfigUpdated(7);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
        $this->assertSame(7, $event->userId);
        $this->assertSame('Tu perfil ha sido actualizado.', $event->message);
        $this->assertSame('user.updated', $event->broadcastAs());

        $channels = $event->broadcastOn();
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-'.UserSessionTerminated::channelName(7), $channels[0]->name);
    }

    #[Test]
    public function user_session_terminated_usa_broadcast_now_en_canal_privado(): void
    {
        $event = new UserSessionTerminated(99);

        $this->assertInstanceOf(ShouldBroadcastNow::class, $event);
        $this->assertSame(99, $event->userId);
        $this->assertNull($event->jti);
        $this->assertNull($event->ssoSessionId);
        $this->assertSame('session.terminated', $event->broadcastAs());

        $channels = $event->broadcastOn();
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-'.UserSessionTerminated::channelName(99), $channels[0]->name);

        $targeted = new UserSessionTerminated(99, 'jti-abc', 42);
        $this->assertSame('jti-abc', $targeted->jti);
        $this->assertSame(42, $targeted->ssoSessionId);
    }
}
