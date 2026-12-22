<?php

namespace Tests\Feature\Admin;

use App\Events\ReverbDiagnosticPing;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReverbDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const MIDDLEWARE = [CheckActiveSession::class, CheckPendingDocuments::class];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'reverb.apps.apps.0.app_id' => '148200',
            'reverb.apps.apps.0.key' => 'test-app-key-123456',
            'reverb.apps.apps.0.secret' => 'test-app-secret-123456',
            'reverb.apps.apps.0.options.host' => '127.0.0.1',
            'reverb.apps.apps.0.options.port' => 8080,
            'reverb.apps.apps.0.options.scheme' => 'http',
            'reverb.apps.apps.0.options.useTLS' => false,
            'reverb.servers.reverb.path' => '',
        ]);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWith(array $slugs): Usuario
    {
        $user = Usuario::factory()->create();
        $rol = Role::create(['name' => 'Rol '.uniqid()]);

        foreach ($slugs as $slug) {
            $perm = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => 'Sistema y Configuración']
            );
            $rol->permissions()->attach($perm);
        }

        $user->roles()->attach($rol);

        return $user;
    }

    private function fakeReverbOnline(): void
    {
        Http::fake([
            'http://127.0.0.1:8080/up' => Http::response(['health' => 'OK'], 200),
            'http://127.0.0.1:8080/apps/148200/connections*' => Http::response(['connections' => 7], 200),
            'http://127.0.0.1:8080/apps/148200/channels*' => Http::response([
                'channels' => [
                    'private-admin.sessions' => ['subscription_count' => 2],
                    'private-admin.reverb' => ['subscription_count' => 1],
                    'presence-lobby' => ['subscription_count' => 3],
                    'public-alerts' => ['subscription_count' => 1],
                ],
            ], 200),
        ]);
    }

    #[Test]
    public function sin_permiso_no_puede_acceder_al_dashboard_ni_metricas_de_reverb(): void
    {
        $user = $this->userWith([]);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.reverb.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->getJson(route('admin.reverb.metrics'))
            ->assertForbidden();
    }

    #[Test]
    public function con_permiso_de_lectura_ve_el_dashboard_y_metricas_pero_no_puede_gestionar(): void
    {
        $this->fakeReverbOnline();
        $user = $this->userWith(['reverb.view']);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.reverb.index'))
            ->assertOk()
            ->assertSee('Dashboard de WebSockets (Laravel Reverb)')
            ->assertSee('WebSockets (Reverb)')
            ->assertSee('private-admin.sessions')
            ->assertSee('Requiere permiso');

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->getJson(route('admin.reverb.metrics'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('snapshot.status.online', true)
            ->assertJsonPath('snapshot.status.api_reachable', true)
            ->assertJsonPath('snapshot.metrics.connections', 7)
            ->assertJsonPath('snapshot.metrics.channels_count', 4)
            ->assertJsonPath('snapshot.metrics.total_subscriptions', 7)
            ->assertJsonPath('snapshot.metrics.channel_types.private', 2)
            ->assertJsonPath('snapshot.metrics.channel_types.presence', 1)
            ->assertJsonPath('snapshot.metrics.channel_types.public', 1);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->postJson(route('admin.reverb.ping'))
            ->assertForbidden();

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->postJson(route('admin.reverb.restart'))
            ->assertForbidden();
    }

    #[Test]
    public function con_permiso_de_gestion_puede_enviar_ping_y_reiniciar_reverb(): void
    {
        Event::fake([ReverbDiagnosticPing::class]);
        $user = $this->userWith(['reverb.view', 'reverb.manage']);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->postJson(route('admin.reverb.ping'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('channel', 'admin.reverb')
            ->assertJsonPath('event', 'reverb.ping');

        Event::assertDispatched(ReverbDiagnosticPing::class);

        Cache::forget('laravel:reverb:restart');

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->postJson(route('admin.reverb.restart'))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertIsInt(Cache::get('laravel:reverb:restart'));
    }

    #[Test]
    public function puede_inspeccionar_el_detalle_de_un_canal_en_tiempo_real(): void
    {
        $user = $this->userWith(['reverb.view']);

        Http::fake([
            'http://127.0.0.1:8080/apps/148200/channels/private-user.'.$user->id.'*' => Http::response([
                'occupied' => true,
                'subscription_count' => 2,
            ], 200),
            'http://127.0.0.1:8080/apps/148200/channels/presence-lobby/users*' => Http::response([
                'users' => [
                    ['id' => (string) $user->id],
                ],
            ], 200),
            'http://127.0.0.1:8080/apps/148200/channels/presence-lobby*' => Http::response([
                'occupied' => true,
                'subscription_count' => 1,
                'user_count' => 1,
            ], 200),
        ]);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->getJson(route('admin.reverb.channel', ['channel' => 'private-user.'.$user->id]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('channel.type', 'private')
            ->assertJsonPath('channel.occupied', true)
            ->assertJsonPath('channel.subscription_count', 2)
            ->assertJsonPath('channel.owner.id', $user->id);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->getJson(route('admin.reverb.channel', ['channel' => 'presence-lobby']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('channel.type', 'presence')
            ->assertJsonPath('channel.user_count', 1)
            ->assertJsonPath('channel.users.0.id', (string) $user->id);
    }

    #[Test]
    public function maneja_graciosamente_cuando_reverb_esta_fuera_de_linea(): void
    {
        Http::fake([
            'http://127.0.0.1:8080/*' => Http::response([], 503),
        ]);

        $user = $this->userWith(['reverb.view']);

        $this->actingAs($user)
            ->withoutMiddleware(self::MIDDLEWARE)
            ->getJson(route('admin.reverb.metrics'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('snapshot.status.online', false)
            ->assertJsonPath('snapshot.metrics.connections', null);
    }
}
