<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Login as LoginModel;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoSilentRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sso.mode'            => 'remote',
            'sso.base_url'        => 'https://sso.ejemplo.local',
            'sso.app_key'         => 'app-ventas',
            'sso.api_secret'      => 'secret-app-ventas',
            'sso.refresh_enabled' => true,
            'sso.jwt_public_key'  => null,
            'sso.jwks_uri'        => null,
        ]);
    }

    /**
     * Genera un JWT unsigned/dummy de 3 partes con el payload indicado para pruebas.
     *
     * @param array<string, mixed> $payload
     */
    private function buildFakeJwt(array $payload): string
    {
        $encode = static fn (array $data): string => rtrim(
            strtr(base64_encode((string) json_encode($data)), '+/', '-_'),
            '='
        );

        return $encode(['alg' => 'RS256', 'typ' => 'JWT'])
            . '.' . $encode($payload)
            . '.fake-signature';
    }

    #[Test]
    public function renovacion_silenciosa_exitosa_actualiza_tokens_cifrados_en_bd_y_sesion_y_permite_request(): void
    {
        $user = Usuario::factory()->create(['uuid' => 'uuid-refresh-1']);

        $newAccessToken = $this->buildFakeJwt([
            'sub' => 'uuid-refresh-1',
            'jti' => 'jti-rotado-1',
        ]);
        $newRefreshToken = 'refresh-token-rotado-1';
        $newIdToken = $this->buildFakeJwt([
            'sub'   => 'uuid-refresh-1',
            'nonce' => 'nonce-rotado-1',
        ]);

        Http::fake([
            'https://sso.ejemplo.local/sso/token' => Http::response([
                'access_token'  => $newAccessToken,
                'refresh_token' => $newRefreshToken,
                'id_token'      => $newIdToken,
                'expires_in'    => 1800,
                'token_type'    => 'Bearer',
            ], 200),
        ]);

        $ssoSession = SsoSession::create([
            'jti'              => 'jti-expirado-1',
            'access_token'     => 'access-token-expirado-1',
            'refresh_token'    => 'refresh-token-inicial-1',
            'id_token'         => 'id-token-inicial-1',
            'usuario_id'       => $user->id,
            'usuario_sub'      => 'uuid-refresh-1',
            'activa'           => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession([
                'sso_session_id'   => $ssoSession->id,
                'sso_access_token' => 'access-token-expirado-1',
            ])
            ->get(route('administracion.index'));

        $response->assertOk();
        $response->assertSessionHas('sso_access_token', $newAccessToken);
        $response->assertSessionHas('sso_id_token', $newIdToken);
        $response->assertSessionHas('sso_token_expires');

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/token'
                && $req['grant_type'] === 'refresh_token'
                && $req['refresh_token'] === 'refresh-token-inicial-1'
                && $req['client_id'] === 'app-ventas'
                && $req['client_secret'] === 'secret-app-ventas';
        });

        $refreshed = $ssoSession->fresh();
        $this->assertInstanceOf(SsoSession::class, $refreshed);
        $this->assertTrue($refreshed->activa);
        $this->assertSame('jti-rotado-1', $refreshed->jti);
        $this->assertSame($newAccessToken, $refreshed->access_token);
        $this->assertSame($newRefreshToken, $refreshed->refresh_token);
        $this->assertSame($newIdToken, $refreshed->id_token);
        $this->assertNotNull($refreshed->token_expires_at);
        $this->assertTrue($refreshed->token_expires_at->isFuture());

        // Verificar que las columnas en BD están cifradas (no en texto plano)
        $rawRow = DB::table('sso_sessions')->where('id', $ssoSession->id)->first();
        $this->assertNotNull($rawRow);
        $this->assertNotSame($newAccessToken, $rawRow->access_token);
        $this->assertNotSame($newRefreshToken, $rawRow->refresh_token);
        $this->assertNotSame($newIdToken, $rawRow->id_token);
    }

    #[Test]
    public function concurrencia_anti_carrera_con_cache_lock_no_dispara_segundo_refresh_y_sincroniza_sesion(): void
    {
        Http::fake();

        $user = Usuario::factory()->create(['uuid' => 'uuid-refresh-race']);

        $ssoSession = SsoSession::create([
            'jti'              => 'jti-expirado-race',
            'access_token'     => 'access-token-viejo',
            'refresh_token'    => 'refresh-token-viejo',
            'id_token'         => 'id-token-viejo',
            'usuario_id'       => $user->id,
            'usuario_sub'      => 'uuid-refresh-race',
            'activa'           => true,
            'token_expires_at' => now()->subSeconds(30),
        ]);

        // Simular que mientras esta petición espera el lock, otra petición concurrente ya renovó la SsoSession
        $fakeLock = Mockery::mock(Lock::class);
        $fakeLock->shouldReceive('block')
            ->once()
            ->with(5, Mockery::type('callable'))
            ->andReturnUsing(static function (int $seconds, callable $callback) use ($ssoSession) {
                $ssoSession->update([
                    'jti'              => 'jti-renovado-por-otro-request',
                    'access_token'     => 'access-token-renovado-concurrente',
                    'refresh_token'    => 'refresh-token-renovado-concurrente',
                    'id_token'         => 'id-token-renovado-concurrente',
                    'token_expires_at' => now()->addMinutes(30),
                ]);

                return $callback();
            });

        $cacheMock = Mockery::mock(\Illuminate\Cache\CacheManager::class, [$this->app])->makePartial();
        $cacheMock->shouldReceive('lock')
            ->once()
            ->with("sso_refresh:{$ssoSession->id}", 10)
            ->andReturn($fakeLock);
        Cache::swap($cacheMock);

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession([
                'sso_session_id'   => $ssoSession->id,
                'sso_access_token' => 'access-token-viejo',
            ])
            ->get(route('administracion.index'));

        $response->assertOk();
        $response->assertSessionHas('sso_access_token', 'access-token-renovado-concurrente');
        $response->assertSessionHas('sso_id_token', 'id-token-renovado-concurrente');
        $response->assertSessionHas('sso_token_expires');

        // Ninguna llamada HTTP adicional al SSO (evita Reuse Detection)
        Http::assertNothingSent();
    }

    #[Test]
    public function rechazo_del_sso_marca_sesion_refresh_failed_cierra_sesion_y_devuelve_401_o_redirect(): void
    {
        $user = Usuario::factory()->create(['uuid' => 'uuid-refresh-fail']);

        // 1. Respuesta 400 en petición JSON -> 401
        Http::fake([
            'https://sso.ejemplo.local/sso/token' => Http::response([
                'error'             => 'invalid_grant',
                'error_description' => 'Refresh token revocado o reutilizado.',
            ], 400),
        ]);

        $sessionJson = SsoSession::create([
            'jti'              => 'jti-fail-400',
            'access_token'     => 'access-fail-400',
            'refresh_token'    => 'refresh-fail-400',
            'usuario_id'       => $user->id,
            'usuario_sub'      => 'uuid-refresh-fail',
            'activa'           => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $sessionJson->id])
            ->getJson(route('administracion.index'))
            ->assertUnauthorized();

        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $sessionJson->fresh()?->activa);
        $this->assertSame('refresh_failed', $sessionJson->fresh()?->cerrada_razon);

        // 2. Respuesta 401 en petición web -> redirect a login
        Http::fake([
            'https://sso.ejemplo.local/sso/token' => Http::response([
                'error' => 'unauthorized_client',
            ], 401),
        ]);

        $sessionWeb = SsoSession::create([
            'jti'              => 'jti-fail-401',
            'access_token'     => 'access-fail-401',
            'refresh_token'    => 'refresh-fail-401',
            'usuario_id'       => $user->id,
            'usuario_sub'      => 'uuid-refresh-fail',
            'activa'           => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $sessionWeb->id])
            ->get(route('administracion.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertFalse(Auth::check());
        $this->assertFalse((bool) $sessionWeb->fresh()?->activa);
        $this->assertSame('refresh_failed', $sessionWeb->fresh()?->cerrada_razon);
    }

    #[Test]
    public function refresh_disabled_no_envia_http_y_cierra_sesion_al_expirar_token(): void
    {
        config(['sso.refresh_enabled' => false]);
        Http::fake();

        $user = Usuario::factory()->create(['uuid' => 'uuid-refresh-disabled']);
        $ssoSession = SsoSession::create([
            'jti'              => 'jti-refresh-disabled',
            'access_token'     => 'access-disabled',
            'refresh_token'    => 'refresh-disabled',
            'usuario_id'       => $user->id,
            'usuario_sub'      => 'uuid-refresh-disabled',
            'activa'           => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withSession(['sso_session_id' => $ssoSession->id])
            ->get(route('administracion.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        Http::assertNothingSent();
        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_persiste_refresh_token_e_id_token_cifrados_y_logout_usa_fallback_de_bd(): void
    {
        $nonce = 'nonce-callback-f3';
        $state = 'state-callback-f3';
        $accessToken = $this->buildFakeJwt([
            'sub' => 'uuid-callback-f3',
            'jti' => 'jti-callback-f3',
        ]);
        $refreshToken = 'refresh-callback-f3';
        $idToken = $this->buildFakeJwt([
            'sub'   => 'uuid-callback-f3',
            'nonce' => $nonce,
        ]);

        Http::fake([
            'https://sso.ejemplo.local/sso/token' => Http::response([
                'access_token'  => $accessToken,
                'refresh_token' => $refreshToken,
                'id_token'      => $idToken,
                'expires_in'    => 3600,
            ], 200),
            'https://sso.ejemplo.local/sso/userinfo' => Http::response([
                'sub'       => 'uuid-callback-f3',
                'usuario'   => 'usuario_f3',
                'nombre'    => 'Usuario F3',
                'correo'    => 'usuario.f3@ejemplo.local',
                'role_name' => 'Administrador',
                'roles'     => [],
            ], 200),
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $callbackResponse = $this->withSession([
            'sso_oauth_state' => $state,
            'sso_oidc_nonce'  => $nonce,
        ])->get(route('sso.client.callback', [
            'code'  => 'auth-code-f3',
            'state' => $state,
        ]));

        $callbackResponse->assertRedirect(route('administracion.index'));
        $callbackResponse->assertSessionHas('sso_id_token', $idToken);

        $ssoSession = SsoSession::where('jti', 'jti-callback-f3')->first();
        $this->assertInstanceOf(SsoSession::class, $ssoSession);
        $this->assertSame($refreshToken, $ssoSession->refresh_token);
        $this->assertSame($idToken, $ssoSession->id_token);

        // Verificar cifrado en columna raw
        $rawRow = DB::table('sso_sessions')->where('id', $ssoSession->id)->first();
        $this->assertNotNull($rawRow);
        $this->assertNotSame($refreshToken, $rawRow->refresh_token);
        $this->assertNotSame($idToken, $rawRow->id_token);

        // Verificar fallback en SsoClientLogoutService cuando sso_id_token no está en session()
        config(['sso.end_session_path' => '/sso/end-session']);
        $user = Usuario::where('uuid', 'uuid-callback-f3')->firstOrFail();

        $logoutResponse = $this->actingAs($user)
            ->withSession([
                'sso_access_token' => $accessToken,
                'sso_session_id'   => $ssoSession->id,
            ])
            ->post(route('logout'));

        $location = (string) $logoutResponse->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame($idToken, $query['id_token_hint'] ?? null);
    }

    #[Test]
    public function no_regresion_auth_mode_local_valida_login_model_sin_sso_session_ni_http(): void
    {
        config(['sso.mode' => 'local']);
        Http::fake();

        $user = Usuario::factory()->create();

        // 1. Con sesión abierta en LoginModel (sin SsoSession) -> permite acceso (200)
        $this->startSession();
        $sessionId = (string) session()->getId();
        $sessionCookieName = (string) config('session.cookie');

        LoginModel::create([
            'usuario_id'    => $user->id,
            'session_id'    => $sessionId,
            'ip_address'    => '127.0.0.1',
            'user_agent'    => 'PHPUnit',
            'last_activity' => now(),
            'open'          => true,
        ]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withCookie($sessionCookieName, $sessionId)
            ->get(route('administracion.index'))
            ->assertOk();

        Http::assertNothingSent();

        // 2. Si la sesión en LoginModel se cierra (open = false) -> expulsa
        LoginModel::where('session_id', $sessionId)->update(['open' => false]);

        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->withCookie($sessionCookieName, $sessionId)
            ->get(route('administracion.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertFalse(Auth::check());
        Http::assertNothingSent();

        // 3. Si no existe registro en LoginModel -> expulsa
        $this->actingAs($user)
            ->withoutMiddleware([CheckPendingDocuments::class])
            ->get(route('administracion.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertFalse(Auth::check());
        Http::assertNothingSent();
    }
}
