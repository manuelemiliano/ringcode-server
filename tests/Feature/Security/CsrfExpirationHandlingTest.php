<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Usuario;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CsrfExpirationHandlingTest extends TestCase
{
    use RefreshDatabase;

    private function enableCsrfVerificationForTest(): void
    {
        $this->app->bind(ValidateCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });
    }

    #[Test]
    public function login_post_con_token_csrf_caducado_redirige_a_login_con_aviso_y_conserva_usuario(): void
    {
        $this->enableCsrfVerificationForTest();

        $response = $this->post(route('login.post'), [
            '_token' => 'token-invalido-o-caducado',
            'login' => 'usuario@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('warning');
        $response->assertSessionHasInput('login', 'usuario@ejemplo.com');
    }

    #[Test]
    public function bloqueo_post_sin_sesion_y_token_caducado_redirige_a_login_en_lugar_de_419(): void
    {
        $this->enableCsrfVerificationForTest();

        $response = $this->post(route('system.lock.unlock'), [
            '_token' => 'token-invalido-o-caducado',
            'password' => 'secreto123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('warning');
    }

    #[Test]
    public function bloqueo_post_autenticado_con_token_caducado_redirige_a_bloqueo_con_aviso(): void
    {
        $this->enableCsrfVerificationForTest();

        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->withSession(['is_locked' => true])
            ->post(route('system.lock.unlock'), [
                '_token' => 'token-invalido-o-caducado',
                'password' => 'secreto123',
            ]);

        $response->assertRedirect(route('system.lock.show'));
        $response->assertSessionHas('warning');
    }

    #[Test]
    public function peticion_json_con_token_csrf_caducado_devuelve_419_json(): void
    {
        $this->enableCsrfVerificationForTest();

        $response = $this->postJson(route('login.post'), [
            'login' => 'usuario@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $response->assertStatus(419)
            ->assertJson([
                'error' => 'csrf_token_expired',
            ]);
    }

    #[Test]
    public function login_y_bloqueo_envian_cabeceras_no_cache(): void
    {
        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $loginResponse->headers->get('Cache-Control'));

        $user = Usuario::factory()->create();
        $lockResponse = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->withSession(['is_locked' => true])
            ->get(route('system.lock.show'));

        $lockResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $lockResponse->headers->get('Cache-Control'));
    }

    #[Test]
    public function endpoint_csrf_refresh_devuelve_token_y_no_cache(): void
    {
        $response = $this->getJson(route('csrf.refresh'));

        $response->assertOk()
            ->assertJsonStructure(['token']);

        $this->assertNotEmpty($response->json('token'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
