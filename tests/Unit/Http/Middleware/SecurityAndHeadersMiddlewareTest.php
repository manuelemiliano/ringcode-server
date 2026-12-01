<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\Api\VerifyWebhookSignature;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UserTimezoneMiddleware;
use App\Models\Catalogo;
use App\Models\Usuario;
use App\Services\Audit\CorrelationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityAndHeadersMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private string $originalTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
        Config::set('app.timezone', $this->originalTimezone);
        parent::tearDown();
    }

    #[Test]
    public function verify_webhook_signature_valida_firma_hmac_y_rechaza_errores(): void
    {
        $middleware = new VerifyWebhookSignature();
        $next = static fn (Request $req): Response => new Response('ok', 200);

        // 1. Sin header de firma -> 403
        $reqNoSig = Request::create('/webhook', 'POST', [], [], [], [], '{"event":"ping"}');
        $resNoSig = $middleware->handle($reqNoSig, $next);
        $this->assertSame(403, $resNoSig->getStatusCode());

        // 2. Sin secreto configurado -> 500
        config()->set('services.webhooks.client_secret', '');
        $reqNoSecret = Request::create('/webhook', 'POST', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=abc'], '{"event":"ping"}');
        $resNoSecret = $middleware->handle($reqNoSecret, $next);
        $this->assertSame(500, $resNoSecret->getStatusCode());

        // 3. Firma inválida -> 403
        config()->set('services.webhooks.client_secret', 'super-secret-webhook');
        $reqBad = Request::create('/webhook', 'POST', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid'], '{"event":"ping"}');
        $resBad = $middleware->handle($reqBad, $next);
        $this->assertSame(403, $resBad->getStatusCode());

        // 4. Firma válida -> 200
        $body = '{"event":"invoice.paid","amount":500}';
        $sig = 'sha256=' . hash_hmac('sha256', $body, 'super-secret-webhook');
        $reqOk = Request::create('/webhook', 'POST', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $sig], $body);
        $resOk = $middleware->handle($reqOk, $next);
        $this->assertSame(200, $resOk->getStatusCode());
        $this->assertSame('ok', $resOk->getContent());
    }

    #[Test]
    public function security_headers_agrega_cabeceras_de_seguridad_csp_y_hsts_en_https(): void
    {
        config()->set('filesystems.disks.s3.url', 'https://minio.manuti.local:9000/bucket');

        $middleware = new SecurityHeaders();
        $next = static fn (): Response => new Response('ok', 200);

        // HTTP en testing: sin HSTS
        $httpReq = Request::create('http://manuti.local/home', 'GET');
        $httpRes = $middleware->handle($httpReq, $next);
        $this->assertSame('SAMEORIGIN', $httpRes->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $httpRes->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $httpRes->headers->get('Referrer-Policy'));
        $this->assertSame('geolocation=(), microphone=(), camera=()', $httpRes->headers->get('Permissions-Policy'));
        $this->assertNull($httpRes->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString('https://minio.manuti.local:9000', (string) $httpRes->headers->get('Content-Security-Policy'));

        // HTTPS: incluye HSTS
        $httpsReq = Request::create('https://manuti.local/home', 'GET');
        $httpsRes = $middleware->handle($httpsReq, $next);
        $this->assertSame(
            'max-age=31536000; includeSubDomains; preload',
            $httpsRes->headers->get('Strict-Transport-Security'),
        );
    }

    #[Test]
    public function prevent_back_history_configura_cabeceras_anticache(): void
    {
        $middleware = new PreventBackHistory();
        $res = $middleware->handle(Request::create('/'), static fn (): Response => new Response('ok'));

        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $res->headers->get('Pragma'));
        $this->assertSame('Sun, 02 Jan 1990 00:00:00 GMT', $res->headers->get('Expires'));
    }

    #[Test]
    public function correlation_id_middleware_propaga_x_correlation_id_y_respaldo_x_request_id(): void
    {
        $ctx = new CorrelationContext();
        $ctx->clear();
        $middleware = new CorrelationIdMiddleware($ctx);

        // Usa X-Request-Id si X-Correlation-Id no viene presente
        $req1 = Request::create('/test', 'GET', [], [], [], ['HTTP_X_REQUEST_ID' => 'trace-from-proxy-99']);
        $res1 = $middleware->handle($req1, static fn (): Response => new Response('ok'));
        $this->assertSame('trace-from-proxy-99', $res1->headers->get('X-Correlation-Id'));
        $this->assertSame('trace-from-proxy-99', $req1->attributes->get(CorrelationContext::CONTEXT_KEY));

        // Sin headers genera uno automático
        $ctx->clear();
        $req2 = Request::create('/test', 'GET');
        $res2 = $middleware->handle($req2, static fn (): Response => new Response('ok'));
        $this->assertStringStartsWith('req-', (string) $res2->headers->get('X-Correlation-Id'));
    }

    #[Test]
    public function user_timezone_middleware_aplica_zona_horaria_de_usuario_autenticado(): void
    {
        Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);

        $middleware = new UserTimezoneMiddleware();

        // Invitado no altera zona horaria
        Auth::logout();
        $beforeTz = date_default_timezone_get();
        $middleware->handle(Request::create('/'), static fn (): Response => new Response('ok'));
        $this->assertSame($beforeTz, date_default_timezone_get());

        // Usuario con zona_horaria configurada
        $user = Usuario::factory()->create();
        $user->setConfig('zona_horaria', 'America/Monterrey');
        Auth::login($user);

        $middleware->handle(Request::create('/'), static fn (): Response => new Response('ok'));
        $this->assertSame('America/Monterrey', date_default_timezone_get());
        $this->assertSame('America/Monterrey', config('app.timezone'));
    }
}
