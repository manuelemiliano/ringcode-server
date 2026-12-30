<?php

declare(strict_types=1);

namespace Tests\Unit\Listeners;

use App\Events\ActiveSessionsChanged;
use App\Listeners\LoginEventSubscriber;
use App\Models\Login as LoginModel;
use App\Models\LoginLog;
use App\Models\Usuario;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginEventSubscriberTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function subscribe_mapea_eventos_de_autenticacion_esperados(): void
    {
        $subscriber = new LoginEventSubscriber();
        $map = $subscriber->subscribe(app(Dispatcher::class));

        $this->assertSame([
            Login::class => 'handleUserLogin',
            Logout::class => 'handleUserLogout',
            Failed::class => 'handleFailedLogin',
        ], $map);
    }

    #[Test]
    public function handle_user_login_registra_login_log_exitoso(): void
    {
        $user = Usuario::factory()->create(['correo' => 'ana@ejemplo.com']);
        request()->merge(['login' => 'ana@ejemplo.com']);

        $subscriber = new LoginEventSubscriber();
        $subscriber->handleUserLogin(new Login('web', $user, false));

        $this->assertDatabaseHas('login_log', [
            'usuario_id' => $user->id,
            'usuario_input' => 'ana@ejemplo.com',
            'exitoso' => true,
            'mensaje_error' => 'Login Exitoso',
        ]);
    }

    #[Test]
    public function handle_user_logout_cierra_sesion_y_despacha_evento_para_usuario_y_nulo(): void
    {
        Event::fake([ActiveSessionsChanged::class]);

        $user = Usuario::factory()->create(['usuario' => 'jdoe']);
        $sessionId = session()->getId();

        $loginRow = LoginModel::create([
            'usuario_id' => $user->id,
            'session_id' => $sessionId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        $subscriber = new LoginEventSubscriber();
        $subscriber->handleUserLogout(new Logout('web', $user));

        $this->assertFalse($loginRow->fresh()->open);
        Event::assertDispatched(ActiveSessionsChanged::class, static function (ActiveSessionsChanged $e): bool {
            return $e->type === 'logout' && $e->message === 'Salida: jdoe';
        });

        // Caso sin usuario autenticado
        $subscriber->handleUserLogout(new Logout('web', null));
        Event::assertDispatched(ActiveSessionsChanged::class, static function (ActiveSessionsChanged $e): bool {
            return $e->type === 'logout' && $e->message === 'Salida: Un usuario';
        });
    }

    #[Test]
    public function handle_failed_login_asocia_usuario_existente_o_registra_desconocido(): void
    {
        $user = Usuario::factory()->create(['usuario' => 'carlos.m', 'correo' => 'carlos@ejemplo.com']);
        $subscriber = new LoginEventSubscriber();

        // Coincidencia por usuario
        request()->replace(['login' => 'carlos.m']);
        $subscriber->handleFailedLogin(new Failed('web', null, ['usuario' => 'carlos.m']));

        $this->assertDatabaseHas('login_log', [
            'usuario_id' => $user->id,
            'usuario_input' => 'carlos.m',
            'exitoso' => false,
            'mensaje_error' => 'Credenciales inválidas',
        ]);

        // Input no-string (ej. arreglo malicioso) cae a 'Desconocido'
        request()->replace(['login' => ['malicioso']]);
        $subscriber->handleFailedLogin(new Failed('web', null, []));

        $last = LoginLog::latest('id')->firstOrFail();
        $this->assertNull($last->usuario_id);
        $this->assertSame('Desconocido', $last->usuario_input);
        $this->assertFalse($last->exitoso);
    }
}
