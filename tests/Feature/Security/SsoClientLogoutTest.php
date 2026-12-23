<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoClientLogoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sso.mode' => 'remote',
            'sso.base_url' => 'https://sso.ejemplo.local',
            'sso.app_key' => 'app-ventas',
            'sso.end_session_path' => '/sso/signout',
        ]);
    }

    #[Test]
    public function logout_global_via_post_logout_cierra_sesion_notifica_sso_y_redirige_a_signout_por_defecto(): void
    {
        Http::fake([
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $user = Usuario::factory()->create(['uuid' => 'uuid-slo-1']);
        $ssoSession = SsoSession::create([
            'jti' => 'jti-slo-global-1',
            'access_token' => 'token-slo-1',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-slo-1',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-slo-1',
                'sso_session_id' => $ssoSession->id,
            ])
            ->post(route('logout'));

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/logout'
                && $req->hasHeader('Authorization', 'Bearer token-slo-1')
                && $req['type'] === 'global';
        });

        $location = (string) $response->headers->get('Location');
        $this->assertSame(
            'https://sso.ejemplo.local/sso/signout?redirect=' . urlencode(url('/')),
            $location
        );

        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $ssoSession->fresh()?->activa);
        $this->assertSame('logout_global', $ssoSession->fresh()?->cerrada_razon);
        $this->assertNotNull($ssoSession->fresh()?->cerrada_at);
    }

    #[Test]
    public function logout_global_via_auth_sso_logout_unifica_cierre_y_redirige_a_signout(): void
    {
        Http::fake([
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $user = Usuario::factory()->create(['uuid' => 'uuid-slo-2']);
        $ssoSession = SsoSession::create([
            'jti' => 'jti-slo-global-2',
            'access_token' => 'token-slo-2',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-slo-2',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-slo-2',
                'sso_session_id' => $ssoSession->id,
            ])
            ->post(route('sso.client.logout'), ['type' => 'global']);

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/logout'
                && $req['type'] === 'global';
        });

        $this->assertSame(
            'https://sso.ejemplo.local/sso/signout?redirect=' . urlencode(url('/')),
            (string) $response->headers->get('Location')
        );
        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $ssoSession->fresh()?->activa);
        $this->assertSame('logout_global', $ssoSession->fresh()?->cerrada_razon);
    }

    #[Test]
    public function logout_global_con_end_session_oidc_envia_post_logout_redirect_uri_e_id_token_hint(): void
    {
        config(['sso.end_session_path' => '/sso/end-session']);

        Http::fake([
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $user = Usuario::factory()->create(['uuid' => 'uuid-slo-3']);
        $ssoSession = SsoSession::create([
            'jti' => 'jti-slo-oidc-3',
            'access_token' => 'token-slo-3',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-slo-3',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-slo-3',
                'sso_session_id' => $ssoSession->id,
                'sso_id_token' => 'id-token-oidc-123',
            ])
            ->post(route('logout'));

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://sso.ejemplo.local/sso/end-session?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(route('sso.client.logged_out'), $query['post_logout_redirect_uri'] ?? null);
        $this->assertSame('id-token-oidc-123', $query['id_token_hint'] ?? null);
        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $ssoSession->fresh()?->activa);
    }

    #[Test]
    public function logout_local_y_expulsion_remota_no_notifican_al_sso_y_redirigen_a_vista_neutra_sin_bucle(): void
    {
        Http::fake();

        $user = Usuario::factory()->create(['uuid' => 'uuid-slo-4']);
        $ssoSessionLocal = SsoSession::create([
            'jti' => 'jti-slo-local-4',
            'access_token' => 'token-slo-local-4',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-slo-4',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        // 1. Logout local vía POST /auth/sso/logout (type=local)
        $localResponse = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-slo-local-4',
                'sso_session_id' => $ssoSessionLocal->id,
            ])
            ->post(route('sso.client.logout'), ['type' => 'local']);

        Http::assertNothingSent();
        $localResponse->assertRedirect(route('sso.client.logged_out'));
        $localResponse->assertSessionHas('status');
        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $ssoSessionLocal->fresh()?->activa);
        $this->assertSame('logout_local', $ssoSessionLocal->fresh()?->cerrada_razon);

        // 2. Expulsión remota vía POST /logout (local_only=true)
        $ssoSessionEvicted = SsoSession::create([
            'jti' => 'jti-slo-evict-4',
            'access_token' => 'token-slo-evict-4',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-slo-4',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $evictResponse = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => 'token-slo-evict-4',
                'sso_session_id' => $ssoSessionEvicted->id,
            ])
            ->post(route('logout'), ['local_only' => true]);

        Http::assertNothingSent();
        $evictResponse->assertRedirect(route('sso.client.logged_out'));
        $evictResponse->assertSessionHas('status');
        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $ssoSessionEvicted->fresh()?->activa);
        $this->assertSame('session_terminated', $ssoSessionEvicted->fresh()?->cerrada_razon);

        // 3. Vista neutra GET /auth/sso/logged-out responde 200 sin bucle y con botón manual hacia sso.client.login
        $viewResponse = $this->get(route('sso.client.logged_out'));
        $viewResponse->assertOk();
        $viewResponse->assertSee('Sesión cerrada');
        $viewResponse->assertSee('Volver a iniciar sesión');
        $viewResponse->assertSee(route('sso.client.login'), false);
    }

    #[Test]
    public function no_regresion_auth_mode_local_cierra_sesion_local_sin_http_y_oculta_logged_out(): void
    {
        config(['sso.mode' => 'local']);
        Http::fake();

        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('logout'));

        Http::assertNothingSent();
        $response->assertRedirect('/login');
        $this->assertFalse(Auth::check());

        // En AUTH_MODE=local la ruta GET /auth/sso/logged-out debe responder 404
        $this->get(route('sso.client.logged_out'))->assertNotFound();
    }
}
