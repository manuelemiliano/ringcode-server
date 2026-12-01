<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\ValidateSsoSession;
use App\Models\Login;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ValidateSsoSessionTest extends TestCase
{
    use RefreshDatabase;

    private function makeJwt(array $payload): string
    {
        $header = rtrim(strtr(base64_encode('{"alg":"RS256","typ":"JWT"}'), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return "{$header}.{$body}.signature";
    }

    #[Test]
    public function omite_validacion_en_modo_local_y_rechaza_sin_token_o_malformado_en_remoto(): void
    {
        $middleware = new ValidateSsoSession();
        $next = static fn (): Response => new Response('ok', 200);

        // Modo local pasa directo
        config()->set('sso.mode', 'local');
        $this->assertSame(200, $middleware->handle(Request::create('/api/v1/test'), $next)->getStatusCode());

        // Modo remoto sin Bearer token en JSON -> 401
        config()->set('sso.mode', 'remote');
        $reqJson = Request::create('/api/v1/test', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $this->app->instance('request', $reqJson);

        $resNoToken = $middleware->handle($reqJson, $next);
        $this->assertSame(401, $resNoToken->getStatusCode());

        // JWT sin jti -> 401 malformado
        $badJwt = $this->makeJwt(['sub' => 'user-1']);
        $reqBad = Request::create('/api/v1/test', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $badJwt,
        ]);
        $this->app->instance('request', $reqBad);
        $resBad = $middleware->handle($reqBad, $next);
        $this->assertSame(401, $resBad->getStatusCode());
    }

    #[Test]
    public function bloquea_token_en_blacklist_redis_y_acepta_sesion_sso_activa_actualizando_actividad(): void
    {
        config()->set('sso.mode', 'remote');
        $middleware = new ValidateSsoSession();
        $next = static fn (): Response => new Response('ok', 200);

        $jwt = $this->makeJwt(['jti' => 'jti-valido-123']);
        $req = Request::create('/api/v1/test', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
        ]);
        $this->app->instance('request', $req);

        // 1. Token revocado en Redis -> 401
        $redisRevoked = Mockery::mock();
        $redisRevoked->shouldReceive('exists')->once()->with('sso:blacklist:jti-valido-123')->andReturn(1);
        Redis::shouldReceive('connection')->once()->with('sso_local')->andReturn($redisRevoked);

        $resRevoked = $middleware->handle($req, $next);
        $this->assertSame(401, $resRevoked->getStatusCode());

        // 2. Token válido con sesión activa -> 200 y actualiza last_activity_at
        $session = SsoSession::create([
            'jti' => 'jti-valido-123',
            'access_token' => $jwt,
            'usuario_sub' => 'sub-1',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
            'last_activity_at' => now()->subMinutes(5),
        ]);

        $redisOk = Mockery::mock();
        $redisOk->shouldReceive('exists')->once()->with('sso:blacklist:jti-valido-123')->andReturn(0);
        Redis::shouldReceive('connection')->once()->with('sso_local')->andReturn($redisOk);

        $resOk = $middleware->handle($req, $next);
        $this->assertSame(200, $resOk->getStatusCode());
        $this->assertTrue($session->fresh()->last_activity_at->greaterThan(now()->subSeconds(10)));
    }

    #[Test]
    public function tolera_caida_de_redis_usa_fallback_login_legacy_y_redirige_en_web(): void
    {
        config()->set('sso.mode', 'remote');
        config()->set('sso.base_url', 'https://sso.ejemplo.local');
        config()->set('sso.app_key', 'app-key-demo');

        $middleware = new ValidateSsoSession();
        $next = static fn (): Response => new Response('ok', 200);

        $user = Usuario::factory()->create();
        Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'jti-legacy-99',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        // Redis falla -> cae a BD y encuentra Login legacy -> 200
        Redis::shouldReceive('connection')->twice()->with('sso_local')->andThrow(new \RuntimeException('Redis down'));

        $jwtLegacy = $this->makeJwt(['jti' => 'jti-legacy-99']);
        $reqLegacy = Request::create('/api/v1/test', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwtLegacy,
        ]);
        $this->app->instance('request', $reqLegacy);
        $this->assertSame(200, $middleware->handle($reqLegacy, $next)->getStatusCode());

        // Sesión inexistente en request web -> redirige al SSO authorize
        $jwtMissing = $this->makeJwt(['jti' => 'jti-missing-00']);
        $reqWeb = Request::create('/panel', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwtMissing,
        ]);
        $this->app->instance('request', $reqWeb);

        $resWeb = $middleware->handle($reqWeb, $next);
        $this->assertSame(302, $resWeb->getStatusCode());
        $this->assertStringStartsWith('https://sso.ejemplo.local/sso/authorize?', (string) $resWeb->headers->get('Location'));
    }
}
