<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Events\ActiveSessionsChanged;
use App\Models\Login;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoViewsAndLocalModeRegressionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function vista_sso_error_renderiza_html_valido_ortografia_corregida_y_boton_cierre_global_signout_por_defecto(): void
    {
        config([
            'sso.mode' => 'remote',
            'sso.base_url' => 'https://sso.ejemplo.local',
            'sso.end_session_path' => '/sso/signout',
        ]);

        $response = $this->get(route('sso.client.error'));

        $response->assertOk();

        $expectedLang = 'lang="' . str_replace('_', '-', app()->getLocale()) . '"';
        $response->assertSee($expectedLang, false);
        $response->assertSee('porque existen errores de validación en el servidor SSO.');
        $response->assertDontSee('por que existen diversos errores');

        // Botón primario
        $response->assertSee('Intentar de nuevo');
        $response->assertSee('href="' . route('sso.client.login') . '"', false);

        // Botón secundario con /sso/signout por defecto
        $expectedGlobalLogoutUrl = 'https://sso.ejemplo.local/sso/signout?redirect=' . urlencode(url('/'));
        $response->assertSee('Cambiar de cuenta / Cerrar sesión global');
        $response->assertSee('href="' . $expectedGlobalLogoutUrl . '"', false);
    }

    #[Test]
    public function vista_sso_error_construye_url_oidc_cuando_end_session_path_termina_en_end_session(): void
    {
        config([
            'sso.mode' => 'remote',
            'sso.base_url' => 'https://sso.ejemplo.local/',
            'sso.end_session_path' => '/sso/end-session',
        ]);

        $response = $this->get(route('sso.client.error'));

        $response->assertOk();

        $expectedOidcLogoutUrl = 'https://sso.ejemplo.local/sso/end-session?post_logout_redirect_uri='
            . urlencode(route('sso.client.logged_out'));

        $response->assertSee('Cambiar de cuenta / Cerrar sesión global');
        $response->assertSee('href="' . $expectedOidcLogoutUrl . '"', false);
    }

    #[Test]
    public function vista_sso_error_oculta_boton_secundario_si_sso_base_url_esta_vacio(): void
    {
        config([
            'sso.mode' => 'remote',
            'sso.base_url' => '',
            'sso.end_session_path' => '/sso/signout',
        ]);

        $response = $this->get(route('sso.client.error'));

        $response->assertOk();
        $response->assertSee('Intentar de nuevo');
        $response->assertDontSee('Cambiar de cuenta / Cerrar sesión global');
    }

    #[Test]
    public function env_example_tiene_auth_mode_local_variables_sso_nuevas_y_sin_secretos_reales(): void
    {
        $envExamplePath = base_path('.env.example');
        $this->assertFileExists($envExamplePath);

        $contents = file_get_contents($envExamplePath);
        $this->assertIsString($contents);

        // Default AUTH_MODE=local
        $this->assertMatchesRegularExpression('/^AUTH_MODE=local$/m', $contents);
        $this->assertDoesNotMatchRegularExpression('/^AUTH_MODE=remote$/m', $contents);

        // 5 nuevas variables SSO documentadas
        $this->assertMatchesRegularExpression('/^SSO_PKCE_ENABLED=true$/m', $contents);
        $this->assertMatchesRegularExpression('/^SSO_REFRESH_ENABLED=true$/m', $contents);
        $this->assertMatchesRegularExpression('/^SSO_SCOPES="openid profile email"$/m', $contents);
        $this->assertMatchesRegularExpression('/^SSO_JWKS_URI=$/m', $contents);
        $this->assertMatchesRegularExpression('/^SSO_END_SESSION_PATH=\/sso\/signout$/m', $contents);

        // Variables sensibles limpias (sin valores hardcodeados)
        $emptySensitiveKeys = [
            'APP_KEY',
            'DB_PASSWORD',
            'MAIL_USERNAME',
            'MAIL_PASSWORD',
            'REVERB_APP_KEY',
            'REVERB_APP_SECRET',
            'WEBHOOK_CLIENT_SECRET',
            'AWS_ACCESS_KEY_ID',
            'AWS_SECRET_ACCESS_KEY',
            'SSO_APP_KEY',
            'SSO_API_SECRET',
            'SSO_WEBHOOK_SECRET',
            'SSO_JWT_PUBLIC_KEY',
        ];

        foreach ($emptySensitiveKeys as $key) {
            $this->assertMatchesRegularExpression('/^' . preg_quote($key, '/') . '=$/m', $contents, "La variable {$key} debe existir vacía en .env.example");
            $this->assertDoesNotMatchRegularExpression('/^' . preg_quote($key, '/') . '=.+$/m', $contents, "La variable {$key} no debe tener valor hardcodeado en .env.example");
        }

        // Ningún secreto real conocido presente en .env.example
        $forbiddenSecrets = [
            'XOaVIhC6pv8UGLNo3ABnac7VMmcj4BKdBRQ8yrX7tM8=',
            'kls2qr824',
            'f8f22238a4cdab',
            '654b88db3d8c34',
            'kr9xqenc91s2vmyyaqv7',
            'smdsjrgccehbv4yuyle9',
            'tu-clave-secreta-super-segura-123',
            'minioadmin',
            'tCT8H83o7U7Gm2',
            '8d898670ce8f4a94a8349ff959950d02',
            'WtUKFvgNB7zenCveruKvN0FuMAWgWdsTet1XAvX6kPFmoBE4Kfusmpdf5DNMdFYd',
            'vZcgLOzkx36vAgPlx2StzWMFpVCRDFMWlesENvmRwGXompOtaQJR0xTFJ2vKzJbj',
            'BEGIN PUBLIC KEY',
        ];

        foreach ($forbiddenSecrets as $secret) {
            $this->assertStringNotContainsString($secret, $contents, "Se detectó un secreto filtrado en .env.example");
        }
    }

    #[Test]
    public function no_regresion_flujo_completo_auth_mode_local_login_logout_y_rutas_sso_404(): void
    {
        config(['sso.mode' => 'local']);
        Http::fake();
        Event::fake([ActiveSessionsChanged::class]);

        // 1. GET /login responde 200 con vista local (sin redirigir a SSO)
        $loginViewResponse = $this->get('/login');
        $loginViewResponse->assertOk();

        // 2. POST /login autentica usuario local y crea registro en Login
        $user = Usuario::factory()->create([
            'usuario' => 'usuario_local_qa',
            'correo' => 'local.qa@ejemplo.local',
            'must_change_password' => false,
        ]);

        $loginPostResponse = $this->post('/login', [
            'login' => 'usuario_local_qa',
            'password' => 'password',
        ]);

        $loginPostResponse->assertRedirect('/administracion');
        $this->assertTrue(Auth::check());
        $this->assertSame($user->id, Auth::id());

        $this->assertDatabaseHas('login', [
            'usuario_id' => $user->id,
            'open' => true,
        ]);
        $this->assertSame(1, Login::where('usuario_id', $user->id)->where('open', true)->count());

        // 3. POST /logout cierra sesión local y redirige a /login sin peticiones HTTP
        $logoutResponse = $this->post('/logout');
        $logoutResponse->assertRedirect('/login');
        $this->assertFalse(Auth::check());
        Http::assertNothingSent();

        // 4. Rutas nombradas SSO siguen resolubles pero responden 404 en AUTH_MODE=local
        $this->assertTrue(Route::has('sso.client.login'));
        $this->assertTrue(Route::has('sso.client.callback'));
        $this->assertTrue(Route::has('sso.client.logout'));
        $this->assertTrue(Route::has('sso.client.logged_out'));

        $this->assertStringEndsWith('/auth/sso/login', route('sso.client.login'));
        $this->assertStringEndsWith('/auth/sso/callback', route('sso.client.callback'));
        $this->assertStringEndsWith('/auth/sso/logout', route('sso.client.logout'));
        $this->assertStringEndsWith('/auth/sso/logged-out', route('sso.client.logged_out'));

        $this->get('/auth/sso/login')->assertNotFound();
        $this->get('/auth/sso/callback')->assertNotFound();
        $this->post('/auth/sso/logout')->assertNotFound();
        $this->get('/auth/sso/logged-out')->assertNotFound();
    }
}
