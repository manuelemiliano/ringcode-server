<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Events\UserConfigUpdated;
use App\Events\UserSessionTerminated;
use App\Http\Middleware\CheckPendingDocuments;
use App\Jobs\Sso\ProcessSsoRevocation;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoRemoteSessionEvictionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sso.mode' => 'remote',
            'sso.base_url' => 'https://sso.ejemplo.local',
            'sso.app_key' => 'app-ventas',
        ]);
    }

    #[Test]
    public function check_active_session_permite_acceso_con_sso_session_activa_y_expulsa_al_desactivarse(): void
    {
        $user = Usuario::factory()->create(['uuid' => 'uuid-remote-1']);

        $ssoSession = SsoSession::create([
            'jti' => 'jti-remote-active-1',
            'access_token' => 'token-valido',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-remote-1',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        // Con SsoSession activa, pasa el middleware CheckActiveSession
        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $ssoSession->id])
            ->get(route('administracion.index'))
            ->assertOk();

        // Cuando ProcessSsoRevocation (por sso.user.suspended / sso.session.killed) cierra la sesión
        Event::fake([UserSessionTerminated::class]);
        (new ProcessSsoRevocation('session', [
            'user_uuid' => 'uuid-remote-1',
            'reason' => 'user_suspended',
        ]))->handle();

        $this->assertFalse($ssoSession->fresh()->activa);

        // El siguiente request web detecta activa=false, cierra sesión local y redirige a login
        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $ssoSession->id])
            ->get(route('administracion.index'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function check_active_session_expulsa_en_modo_remote_si_falta_sso_session_id_o_expiro(): void
    {
        $user = Usuario::factory()->create(['uuid' => 'uuid-remote-2']);

        // Sin sso_session_id en sesión
        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->get(route('administracion.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertFalse(Auth::check());

        // Con SsoSession expirada
        $expiredSession = SsoSession::create([
            'jti' => 'jti-remote-expired-2',
            'access_token' => 'token-expirado',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-remote-2',
            'activa' => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $expiredSession->id])
            ->getJson(route('administracion.index'))
            ->assertUnauthorized();

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function expulsion_remota_por_kill_switch_cierra_solo_sesion_local_sin_logout_global_al_sso(): void
    {
        Http::fake();

        $user = Usuario::factory()->create(['uuid' => 'uuid-remote-3']);
        $ssoSession = SsoSession::create([
            'jti' => 'jti-remote-kill-3',
            'access_token' => 'token-kill-3',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-remote-3',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-kill-3',
                'sso_session_id' => $ssoSession->id,
            ])
            ->post(route('logout'), [
                'type' => 'local',
                'reason' => 'session_terminated',
            ]);

        // No debe enviar ningún logout global hacia /sso/logout ni redirigir a /sso/signout
        Http::assertNothingSent();
        $response->assertRedirect(route('sso.client.logged_out'));
        $response->assertSessionHas('status');
        $this->assertFalse(Auth::check());
        $this->assertFalse($ssoSession->fresh()->activa);
        $this->assertSame('session_terminated', $ssoSession->fresh()->cerrada_razon);
    }

    #[Test]
    public function logout_manual_sigue_enviando_logout_global_al_sso(): void
    {
        Http::fake([
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $user = Usuario::factory()->create(['uuid' => 'uuid-remote-4']);
        $ssoSession = SsoSession::create([
            'jti' => 'jti-remote-manual-4',
            'access_token' => 'token-manual-4',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-remote-4',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-manual-4',
                'sso_session_id' => $ssoSession->id,
            ])
            ->post(route('logout'));

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/logout'
                && $req['type'] === 'global';
        });

        $this->assertStringStartsWith(
            'https://sso.ejemplo.local/sso/signout',
            (string) $response->headers->get('Location')
        );
        $this->assertFalse(Auth::check());
        $this->assertFalse($ssoSession->fresh()->activa);
    }

    #[Test]
    public function canal_reverb_esta_aislado_por_aplicativo_en_evento_vista_y_autorizacion(): void
    {
        $user = Usuario::factory()->create();

        $terminated = new UserSessionTerminated($user->id);
        $configUpdated = new UserConfigUpdated($user->id);

        $expectedChannel = 'app_ventas.user.'.$user->id;
        $this->assertSame($expectedChannel, UserSessionTerminated::channelName($user->id));
        $this->assertSame('private-'.$expectedChannel, $terminated->broadcastOn()[0]->name);
        $this->assertSame('private-'.$expectedChannel, $configUpdated->broadcastOn()[0]->name);

        // La vista auth-listener usa el canal prefijado y el formulario local del kill-switch
        $this->actingAs($user);
        $html = view('layouts.backend.partials.auth-listener')->render();
        $this->assertStringContainsString($expectedChannel, $html);
        $this->assertStringContainsString('id="kill-switch-logout-form"', $html);
        $this->assertStringContainsString('name="type" value="local"', $html);

        // Autorización de canal en routes/channels.php: solo permite el prefijo del aplicativo actual y el propio usuario
        $channels = Broadcast::getChannels();
        $this->assertArrayHasKey('{app}.user.{id}', $channels);
        $callback = $channels['{app}.user.{id}'];

        $this->assertTrue($callback($user, 'app_ventas', (string) $user->id));
        $this->assertFalse($callback($user, 'otro_aplicativo', (string) $user->id));
        $this->assertFalse($callback($user, 'app_ventas', (string) ($user->id + 999)));
    }
}
