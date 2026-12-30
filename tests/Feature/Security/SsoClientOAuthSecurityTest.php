<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\ValidateSsoSession;
use App\Models\Catalogo;
use App\Models\Role;
use App\Models\Usuario;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoClientOAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    private string $ssoBaseUrl = 'https://sso.institucion.test';
    private string $ssoAppKey = 'app-framedev13-sec';
    private string $ssoApiSecret = 'api-secret-sec-123456';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogoSeeder::class);
        Role::firstOrCreate(['name' => 'Super Admin'], ['description' => 'Administrador']);

        config([
            'sso.mode'            => 'remote',
            'sso.base_url'        => $this->ssoBaseUrl,
            'sso.app_key'         => $this->ssoAppKey,
            'sso.api_secret'      => $this->ssoApiSecret,
            'sso.pkce_enabled'    => true,
            'sso.refresh_enabled' => true,
            'sso.scopes'          => 'openid profile email',
            'sso.jwt_public_key'  => null,
            'sso.jwks_uri'        => null,
        ]);
    }

    /**
     * Genera un par de llaves RSA efímero para firmar/verificar id_token RS256.
     *
     * @return array{private: string, public: string}
     */
    private function generateRsaKeyPair(): array
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($resource);

        $privatePem = '';
        $exported = openssl_pkey_export($resource, $privatePem);
        $this->assertTrue($exported);

        $details = openssl_pkey_get_details($resource);
        $this->assertIsArray($details);
        $this->assertIsString($details['key'] ?? null);

        return [
            'private' => $privatePem,
            'public'  => $details['key'],
        ];
    }

    /**
     * Construye un JWT firmado con RS256.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $headerExtra
     */
    private function signRs256Jwt(array $payload, string $privatePem, array $headerExtra = []): string
    {
        $header = array_merge(['alg' => 'RS256', 'typ' => 'JWT'], $headerExtra);
        $headerB64 = $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR));
        $payloadB64 = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signingInput = $headerB64 . '.' . $payloadB64;

        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privatePem, OPENSSL_ALGO_SHA256);
        $this->assertTrue($ok);

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function makeAccessToken(string $jti = 'jti-sec-001'): string
    {
        $header = $this->base64UrlEncode('{"alg":"RS256","typ":"JWT"}');
        $payload = $this->base64UrlEncode(json_encode(['jti' => $jti, 'sub' => 'sub-sec-001'], JSON_THROW_ON_ERROR));

        return "{$header}.{$payload}.sig";
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleUserInfo(): array
    {
        return [
            'sub'       => '11111111-2222-4333-8444-555555555555',
            'usuario'   => 'ana.seguridad',
            'nombre'    => 'Ana Seguridad',
            'correo'    => 'ana.seguridad@institucion.test',
            'role_name' => 'Super Admin',
            'roles'     => [
                ['role_id' => 1, 'role_name' => 'Super Admin'],
            ],
            'app_id'    => 7,
        ];
    }

    #[Test]
    public function auth_mode_local_devuelve_404_en_rutas_sso_manteniendo_rutas_nombradas(): void
    {
        config()->set('sso.mode', 'local');

        $loginUrl = route('sso.client.login');
        $callbackUrl = route('sso.client.callback');
        $logoutUrl = route('sso.client.logout');

        $this->assertStringEndsWith('/auth/sso/login', $loginUrl);
        $this->assertStringEndsWith('/auth/sso/callback', $callbackUrl);
        $this->assertStringEndsWith('/auth/sso/logout', $logoutUrl);

        $this->get($loginUrl)->assertNotFound();
        $this->get($callbackUrl)->assertNotFound();
        $this->post($logoutUrl)->assertNotFound();
    }

    #[Test]
    public function login_genera_state_nonce_y_pkce_s256_en_sesion_y_los_envia_a_authorize(): void
    {
        $response = $this->get(route('sso.client.login'));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith($this->ssoBaseUrl . '/sso/authorize?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $state = session('sso_oauth_state');
        $nonce = session('sso_oidc_nonce');
        $verifier = session('sso_pkce_verifier');

        $this->assertIsString($state);
        $this->assertSame(40, strlen($state));
        $this->assertIsString($nonce);
        $this->assertSame(40, strlen($nonce));
        $this->assertIsString($verifier);
        $this->assertSame(64, strlen($verifier));

        $expectedChallenge = $this->base64UrlEncode(hash('sha256', $verifier, true));

        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertSame($this->ssoAppKey, $query['client_id'] ?? null);
        $this->assertSame(route('sso.client.callback'), $query['redirect_uri'] ?? null);
        $this->assertSame($state, $query['state'] ?? null);
        $this->assertSame($nonce, $query['nonce'] ?? null);
        $this->assertSame('openid profile email', $query['scope'] ?? null);
        $this->assertSame($expectedChallenge, $query['code_challenge'] ?? null);
        $this->assertSame('S256', $query['code_challenge_method'] ?? null);
    }

    #[Test]
    public function login_sin_pkce_limpia_verifier_de_sesion_y_omite_parametros_pkce(): void
    {
        config()->set('sso.pkce_enabled', false);

        $response = $this->withSession(['sso_pkce_verifier' => 'stale-verifier'])
            ->get(route('sso.client.login'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertNull(session('sso_pkce_verifier'));
        $this->assertArrayNotHasKey('code_challenge', $query);
        $this->assertArrayNotHasKey('code_challenge_method', $query);
    }

    #[Test]
    public function prevencion_login_csrf_rechaza_state_ausente_invalido_de_otra_sesion_y_reutilizado(): void
    {
        // 1. State ausente
        $this->withSession(['sso_oauth_state' => 'state-esperado-1'])
            ->get(route('sso.client.callback', ['code' => 'abc']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');

        // 2. State inválido
        $this->withSession(['sso_oauth_state' => 'state-esperado-2'])
            ->get(route('sso.client.callback', ['code' => 'abc', 'state' => 'state-atacante']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');

        // 3. State de otra sesión (sin state almacenado en esta sesión)
        $this->flushSession();
        $this->get(route('sso.client.callback', ['code' => 'abc', 'state' => 'state-de-otra-sesion']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');

        // 4. State reutilizado (consume en primer uso, falla en el segundo)
        Http::fake([
            $this->ssoBaseUrl . '/sso/token' => Http::response([
                'access_token' => $this->makeAccessToken('jti-reuse-1'),
                'expires_in'   => 3600,
            ], 200),
            $this->ssoBaseUrl . '/sso/userinfo' => Http::response($this->sampleUserInfo(), 200),
        ]);

        $this->withSession(['sso_oauth_state' => 'state-unico-123'])
            ->get(route('sso.client.callback', ['code' => 'code-1', 'state' => 'state-unico-123']))
            ->assertRedirect(route('administracion.index'));

        // Cerrar sesión de Auth para poder volver a golpear el middleware guest del callback
        Auth::logout();

        $this->get(route('sso.client.callback', ['code' => 'code-1', 'state' => 'state-unico-123']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');
    }

    #[Test]
    public function callback_envia_code_verifier_en_token_exchange_y_previene_session_fixation(): void
    {
        $accessToken = $this->makeAccessToken('jti-pkce-fixation');

        Http::fake([
            $this->ssoBaseUrl . '/sso/token' => Http::response([
                'access_token' => $accessToken,
                'expires_in'   => 3600,
            ], 200),
            $this->ssoBaseUrl . '/sso/userinfo' => Http::response($this->sampleUserInfo(), 200),
        ]);

        // Iniciar flujo para obtener sesión real con state + pkce_verifier
        $loginResponse = $this->get(route('sso.client.login'));
        $loginResponse->assertRedirect();

        $sessionIdAntes = session()->getId();
        $state = (string) session('sso_oauth_state');
        $codeVerifier = (string) session('sso_pkce_verifier');

        $callbackResponse = $this->get(route('sso.client.callback', [
            'code'  => 'auth-code-pkce',
            'state' => $state,
        ]));

        $callbackResponse->assertRedirect(route('administracion.index'));
        $this->assertTrue(Auth::check());

        // Verificar envío de code_verifier al endpoint /sso/token
        Http::assertSent(function (HttpClientRequest $request) use ($codeVerifier): bool {
            return $request->url() === $this->ssoBaseUrl . '/sso/token'
                && $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'auth-code-pkce'
                && $request['code_verifier'] === $codeVerifier;
        });

        // Prevención de Session Fixation: ID de sesión regenerado y metadatos SSO preservados
        $sessionIdDespues = session()->getId();
        $this->assertNotSame($sessionIdAntes, $sessionIdDespues);
        $this->assertSame($accessToken, session('sso_access_token'));
        $this->assertNotEmpty(session('sso_token_expires'));
        $this->assertNotNull(session('sso_session_id'));
        $this->assertIsArray(session('sso_user'));
        $this->assertSame('ana.seguridad', session('sso_user.usuario'));

        // Claves de un solo uso ya fueron consumidas
        $this->assertNull(session('sso_oauth_state'));
        $this->assertNull(session('sso_pkce_verifier'));
        $this->assertNull(session('sso_oidc_nonce'));
    }

    #[Test]
    public function callback_valida_id_token_nonce_y_firma_rs256_aceptando_valido_y_rechazando_invalidos(): void
    {
        $keyPairA = $this->generateRsaKeyPair();
        $keyPairB = $this->generateRsaKeyPair();
        config()->set('sso.jwt_public_key', $keyPairA['public']);

        $nonceValido = 'nonce-oidc-valido-1234567890';
        $idTokenValido = $this->signRs256Jwt([
            'iss'   => $this->ssoBaseUrl,
            'sub'   => '11111111-2222-4333-8444-555555555555',
            'aud'   => $this->ssoAppKey,
            'nonce' => $nonceValido,
            'exp'   => time() + 600,
        ], $keyPairA['private']);

        $idTokenNonceInvalido = $this->signRs256Jwt([
            'iss'   => $this->ssoBaseUrl,
            'sub'   => '11111111-2222-4333-8444-555555555555',
            'nonce' => 'nonce-incorrecto',
            'exp'   => time() + 600,
        ], $keyPairA['private']);

        $idTokenFirmaInvalida = $this->signRs256Jwt([
            'iss'   => $this->ssoBaseUrl,
            'sub'   => '11111111-2222-4333-8444-555555555555',
            'nonce' => $nonceValido,
            'exp'   => time() + 600,
        ], $keyPairB['private']);

        Http::fake([
            $this->ssoBaseUrl . '/sso/token' => Http::sequence()
                ->push([
                    'access_token' => $this->makeAccessToken('jti-id-1'),
                    'id_token'     => $idTokenNonceInvalido,
                    'expires_in'   => 3600,
                ], 200)
                ->push([
                    'access_token' => $this->makeAccessToken('jti-id-2'),
                    'id_token'     => $idTokenFirmaInvalida,
                    'expires_in'   => 3600,
                ], 200)
                ->push([
                    'access_token' => $this->makeAccessToken('jti-id-3'),
                    'id_token'     => $idTokenValido,
                    'expires_in'   => 3600,
                ], 200),
            $this->ssoBaseUrl . '/sso/userinfo' => Http::response($this->sampleUserInfo(), 200),
        ]);

        // Caso 1: nonce inválido -> rechazado
        $this->withSession([
            'sso_oauth_state' => 'state-id-1',
            'sso_oidc_nonce'  => $nonceValido,
        ])->get(route('sso.client.callback', ['code' => 'c1', 'state' => 'state-id-1']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');
        $this->assertFalse(Auth::check());

        // Caso 2: firma RS256 inválida -> rechazado
        $this->withSession([
            'sso_oauth_state' => 'state-id-2',
            'sso_oidc_nonce'  => $nonceValido,
        ])->get(route('sso.client.callback', ['code' => 'c2', 'state' => 'state-id-2']))
            ->assertRedirect(route('sso.client.error'))
            ->assertSessionHasErrors('sso');
        $this->assertFalse(Auth::check());

        // Caso 3: nonce y firma RS256 válidos -> aceptado
        $this->withSession([
            'sso_oauth_state' => 'state-id-3',
            'sso_oidc_nonce'  => $nonceValido,
        ])->get(route('sso.client.callback', ['code' => 'c3', 'state' => 'state-id-3']))
            ->assertRedirect(route('administracion.index'));
        $this->assertTrue(Auth::check());
    }

    #[Test]
    public function validate_sso_session_redirige_web_a_sso_client_login_y_devuelve_401_json_para_api(): void
    {
        $middleware = new ValidateSsoSession();
        $next = static fn (): Response => new Response('ok', 200);

        // Tráfico web no autenticado -> redirige a route('sso.client.login')
        $webRequest = Request::create('/administracion', 'GET');
        $this->app->instance('request', $webRequest);

        $webResponse = $middleware->handle($webRequest, $next);
        $this->assertSame(302, $webResponse->getStatusCode());
        $this->assertSame(route('sso.client.login'), (string) $webResponse->headers->get('Location'));

        // Tráfico API (/api/*) no autenticado -> 401 JSON
        $apiRequest = Request::create('/api/v1/recursos', 'GET');
        $this->app->instance('request', $apiRequest);

        $apiResponse = $middleware->handle($apiRequest, $next);
        $this->assertSame(401, $apiResponse->getStatusCode());
        $apiJson = json_decode((string) $apiResponse->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('unauthenticated', $apiJson['error'] ?? null);

        // Tráfico con Accept: application/json -> 401 JSON
        $jsonRequest = Request::create('/administracion', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $this->app->instance('request', $jsonRequest);

        $jsonResponse = $middleware->handle($jsonRequest, $next);
        $this->assertSame(401, $jsonResponse->getStatusCode());
    }
}
