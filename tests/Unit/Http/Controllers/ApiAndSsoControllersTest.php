<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Http\Controllers\Api\AuthController as ApiAuthController;
use App\Http\Controllers\Api\Rest\CatalogoRestController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Sso\SsoClientController;
use App\Http\Controllers\Sso\SsoInboundWebhookController;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Jobs\HandleWebhookJob;
use App\Jobs\Sso\ProcessSsoRevocation;
use App\Jobs\Sso\ProcessSsoRoleSync;
use App\Models\Catalogo;
use App\Models\Role;
use App\Models\SsoSession;
use App\Models\Usuario;
use App\Services\External\CatalogoService;
use App\Services\Sso\SsoClientLogoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiAndSsoControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function api_auth_controller_gestiona_login_me_logout_y_logout_all(): void
    {
        $activo = Catalogo::firstOrCreate(['catalogo' => 'USR_ACTIVO'], ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $inactivo = Catalogo::create(['catalogo' => 'USR_SUSPENDIDO', 'etiqueta' => 'Suspendido', 'activo' => 'true', 'orden' => 2]);

        $role = Role::create(['name' => 'Operador']);
        $user = Usuario::factory()->create([
            'usuario' => 'movil.user',
            'correo' => 'movil@ejemplo.com',
            'password' => Hash::make('Password#2026'),
            'cat_status' => $activo->id,
        ]);
        $user->roles()->attach($role);

        $ctrl = new ApiAuthController();

        // 1. Credenciales inválidas -> 401
        $badReq = LoginRequest::create('/api/v1/auth/login', 'POST', [
            'login' => 'movil.user',
            'password' => 'Incorrecta#2026',
            'device_name' => 'Pixel 9',
        ]);
        $badReq->setContainer($this->app);
        $badReq->validateResolved();
        $this->assertSame(401, $ctrl->login($badReq)->getStatusCode());

        // 2. Usuario inactivo -> 401
        $user->update(['cat_status' => $inactivo->id]);
        $inactReq = LoginRequest::create('/api/v1/auth/login', 'POST', [
            'login' => 'movil.user',
            'password' => 'Password#2026',
            'device_name' => 'Pixel 9',
        ]);
        $inactReq->setContainer($this->app);
        $inactReq->validateResolved();
        $this->assertSame(401, $ctrl->login($inactReq)->getStatusCode());

        // 3. Login válido emite token Sanctum
        $user->update(['cat_status' => $activo->id]);
        $okReq = LoginRequest::create('/api/v1/auth/login', 'POST', [
            'login' => 'movil@ejemplo.com',
            'password' => 'Password#2026',
            'device_name' => 'Pixel 9',
        ]);
        $okReq->setContainer($this->app);
        $okReq->validateResolved();

        $loginRes = $ctrl->login($okReq);
        $this->assertSame(200, $loginRes->getStatusCode());
        $payload = json_decode((string) $loginRes->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($payload['success']);
        $this->assertNotEmpty($payload['data']['token']);

        // 4. me() y logout() con token actual
        $tokenInstance = $user->tokens()->firstOrFail();
        $user->withAccessToken($tokenInstance);

        $meReq = Request::create('/api/v1/auth/me', 'GET');
        $meReq->setUserResolver(static fn () => $user);
        $meRes = $ctrl->me($meReq);
        $this->assertSame(200, $meRes->getStatusCode());

        $logoutReq = Request::create('/api/v1/auth/logout', 'POST');
        $logoutReq->setUserResolver(static fn () => $user);
        $this->assertSame(200, $ctrl->logout($logoutReq)->getStatusCode());
        $this->assertSame(0, $user->tokens()->count());

        // 5. logoutAll revoca múltiples tokens
        $user->createToken('Dev 1');
        $user->createToken('Dev 2');
        $logoutAllReq = Request::create('/api/v1/auth/logout-all', 'POST');
        $logoutAllReq->setUserResolver(static fn () => $user);
        $this->assertSame(200, $ctrl->logoutAll($logoutAllReq)->getStatusCode());
        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function catalogo_rest_y_webhook_controllers_delegan_al_servicio_y_cola(): void
    {
        $serviceMock = Mockery::mock(CatalogoService::class);
        $serviceMock->shouldReceive('getOptions')->once()->with('ESTADOS')->andReturn([
            ['id' => 1, 'etiqueta' => 'CDMX', 'valor' => 'CMX'],
        ]);

        $restCtrl = new CatalogoRestController($serviceMock);
        $res = $restCtrl->index('ESTADOS');
        $this->assertSame(200, $res->getStatusCode());
        $body = json_decode((string) $res->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertCount(1, $body['data']);

        $whCtrl = new WebhookController();
        $whRes1 = $whCtrl->handle(Request::create('/webhook', 'POST', ['type' => 'payment.success', 'id' => 9]));
        $this->assertSame(200, $whRes1->getStatusCode());
        Queue::assertPushed(HandleWebhookJob::class, static fn (HandleWebhookJob $j): bool => $j->eventType === 'payment.success');

        $whCtrl->handle(Request::create('/webhook', 'POST', ['foo' => 'bar']));
        Queue::assertPushed(HandleWebhookJob::class, static fn (HandleWebhookJob $j): bool => $j->eventType === 'unknown.event');
    }

    #[Test]
    public function sso_client_controller_maneja_login_callback_logout_y_endpoints_de_roles(): void
    {
        config()->set('sso.mode', 'remote');
        config()->set('sso.base_url', 'https://sso.ejemplo.local');
        config()->set('sso.app_key', 'app-key-01');
        config()->set('sso.api_secret', 'api-secret-01');

        $role = Role::create(['name' => 'Editor']);
        $ctrl = new SsoClientController();
        $sessionStore = app('session.store');
        $sessionStore->start();

        // 1. login() redirige al SSO y guarda state/nonce/pkce en sesión
        $loginReq = Request::create('/auth/sso/login', 'GET');
        $loginReq->setLaravelSession($sessionStore);
        $loginRedir = $ctrl->login($loginReq);
        $target = (string) $loginRedir->getTargetUrl();
        $this->assertStringStartsWith('https://sso.ejemplo.local/sso/authorize?', $target);
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        $state = (string) ($query['state'] ?? '');
        $this->assertNotEmpty($state);

        // 2. callback con error del SSO
        $errReq = Request::create('/auth/sso/callback', 'GET', ['error' => 'access_denied']);
        $errReq->setLaravelSession($sessionStore);
        $errRes = $ctrl->callback($errReq);
        $this->assertSame(route('sso.client.error'), $errRes->getTargetUrl());

        // 3. callback con state inválido (consume state almacenado)
        $badStateReq = Request::create('/auth/sso/callback', 'GET', ['state' => 'wrong-state', 'code' => '123']);
        $badStateReq->setLaravelSession($sessionStore);
        $badStateRes = $ctrl->callback($badStateReq);
        $this->assertSame(route('sso.client.error'), $badStateRes->getTargetUrl());

        // Restaurar state válido para callback exitoso
        $sessionStore->put('sso_oauth_state', $state);

        // 4. callback exitoso completo con Http::fake
        $jwtPayload = rtrim(strtr(base64_encode(json_encode(['jti' => 'jti-cb-1', 'sub' => 'uuid-cb-1'], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $fakeJwt = "eyJhbGciOiJSUzI1NiJ9.{$jwtPayload}.sig";

        Http::fake([
            'https://sso.ejemplo.local/sso/token' => Http::response([
                'access_token' => $fakeJwt,
                'expires_in' => 3600,
            ], 200),
            'https://sso.ejemplo.local/sso/userinfo' => Http::response([
                'sub' => 'uuid-cb-1',
                'correo' => 'sso.user@ejemplo.com',
                'usuario' => 'sso.user',
                'nombres' => 'Lucía',
                'apellido_paterno' => 'Paz',
                'roles' => ['Editor'],
            ], 200),
            'https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200),
        ]);

        $cbReq = Request::create('/auth/sso/callback', 'GET', ['state' => $state, 'code' => 'auth-code-xyz']);
        $cbReq->setLaravelSession($sessionStore);
        $cbRes = $ctrl->callback($cbReq);

        $this->assertStringContainsString('administracion', (string) $cbRes->getTargetUrl());
        $this->assertTrue(Auth::check());
        $this->assertDatabaseHas('sso_sessions', ['jti' => 'jti-cb-1', 'activa' => true]);
        $this->assertDatabaseHas('usuarios', ['uuid' => 'uuid-cb-1', 'correo' => 'sso.user@ejemplo.com']);

        // 5. logout()
        $logoutReq = Request::create('/auth/sso/logout', 'POST');
        $logoutReq->setLaravelSession($sessionStore);
        $logoutReq->session()->put('sso_access_token', $fakeJwt);
        $this->assertSame(
            route('sso.client.logged_out'),
            $ctrl->logout($logoutReq, new SsoClientLogoutService())->getTargetUrl()
        );

        // 6. roles() y rolesHash() rechazan sin X-SSO-Key y responden con clave válida
        $this->assertSame(401, $ctrl->roles(Request::create('/sso/roles', 'GET'))->getStatusCode());
        $this->assertSame(401, $ctrl->rolesHash(Request::create('/sso/roles/hash', 'GET'))->getStatusCode());

        $reqKey = Request::create('/sso/roles', 'GET', [], [], [], ['HTTP_X_SSO_KEY' => 'api-secret-01']);
        $rolesRes = $ctrl->roles($reqKey);
        $this->assertSame(200, $rolesRes->getStatusCode());
        $rolesJson = json_decode((string) $rolesRes->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Editor', $rolesJson['roles'][0]['name']);

        $hashRes = $ctrl->rolesHash($reqKey);
        $this->assertSame(200, $hashRes->getStatusCode());
    }

    #[Test]
    public function sso_inbound_webhook_controller_valida_hmac_idempotencia_y_despacha_jobs(): void
    {
        config()->set('sso.webhook_secret', 'inbound-secret-99');
        $ctrl = new SsoInboundWebhookController();

        $makeSignedReq = static function (array $payload, ?string $eventHeader, string $deliveryId, ?string $sigOverride = null): Request {
            $raw = json_encode($payload, JSON_THROW_ON_ERROR);
            $sig = $sigOverride ?? ('sha256=' . hash_hmac('sha256', $raw, 'inbound-secret-99'));
            $server = [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SSO_SIGNATURE' => $sig,
                'HTTP_X_SSO_DELIVERY' => $deliveryId,
            ];
            if ($eventHeader !== null) {
                $server['HTTP_X_SSO_EVENT'] = $eventHeader;
            }

            return Request::create('/sso/webhook/inbound', 'POST', [], [], [], $server, $raw);
        };

        // 1. Firma inválida -> 401
        $resBadSig = $ctrl->handle($makeSignedReq(['data' => []], 'sso.token.revoked', 'del-1', 'sha256=wrong'));
        $this->assertSame(401, $resBadSig->getStatusCode());

        // 2. Sin evento -> 422
        $resNoEvt = $ctrl->handle($makeSignedReq(['data' => []], null, 'del-2'));
        $this->assertSame(422, $resNoEvt->getStatusCode());

        // 3. Entrega duplicada en Redis -> 200 already_processed sin despachar jobs
        $redisDup = Mockery::mock();
        $redisDup->shouldReceive('exists')->once()->with('sso:webhook:processed:del-dup')->andReturn(1);
        Redis::shouldReceive('connection')->once()->with('sso_local')->andReturn($redisDup);

        $resDup = $ctrl->handle($makeSignedReq(['data' => ['jti' => 'x']], 'sso.token.revoked', 'del-dup'));
        $this->assertSame(200, $resDup->getStatusCode());
        $this->assertStringContainsString('already_processed', (string) $resDup->getContent());
        Queue::assertNothingPushed();

        // 4. Eventos válidos despachan los jobs correspondientes
        $redisFresh = Mockery::mock();
        $redisFresh->shouldReceive('exists')->times(3)->andReturn(0);
        $redisFresh->shouldReceive('setex')->times(3)->andReturnTrue();
        Redis::shouldReceive('connection')->times(6)->with('sso_local')->andReturn($redisFresh);

        $resRev = $ctrl->handle($makeSignedReq(['data' => ['jti' => 'jti-1']], 'sso.token.revoked', 'del-ok-1'));
        $this->assertSame(200, $resRev->getStatusCode());
        Queue::assertPushed(ProcessSsoRevocation::class, static fn (ProcessSsoRevocation $j): bool => $j->tipo === 'token');

        $resGrant = $ctrl->handle($makeSignedReq(['data' => ['user_uuid' => 'u1', 'rol' => 'Admin']], 'sso.access.granted', 'del-ok-2'));
        $this->assertSame(200, $resGrant->getStatusCode());
        Queue::assertPushed(ProcessSsoRoleSync::class, static fn (ProcessSsoRoleSync $j): bool => $j->tipo === 'granted');

        // 5. Evento desconocido responde 200 sin error
        $resUnknown = $ctrl->handle($makeSignedReq(['data' => []], 'sso.future.event', 'del-ok-3'));
        $this->assertSame(200, $resUnknown->getStatusCode());
    }
}
