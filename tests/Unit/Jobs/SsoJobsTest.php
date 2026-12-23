<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Events\UserSessionTerminated;
use App\Jobs\Sso\NotificarCambioRolAlSso;
use App\Jobs\Sso\ProcessSsoRevocation;
use App\Jobs\Sso\ProcessSsoRoleSync;
use App\Jobs\Sso\RegistrarSuspensionEnSso;
use App\Models\Catalogo;
use App\Models\Login;
use App\Models\Role;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SsoJobsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function notificar_cambio_rol_envia_webhook_hmac_omite_sin_url_y_lanza_en_error(): void
    {
        Role::create(['name' => 'Editor', 'description' => 'Edita']);

        Http::fake([
            'https://sso.ejemplo.local/sso/webhook/roles-updated' => Http::sequence()
                ->push(['ok' => true], 200)
                ->push('fail', 500),
        ]);

        // Sin base_url retorna sin enviar HTTP
        config()->set('sso.base_url', '');
        $jobSkip = new NotificarCambioRolAlSso('client.role.created', ['rol' => 'Editor']);
        $this->assertSame('sso-outbound', $jobSkip->queue);
        $this->assertSame([30, 120, 300], $jobSkip->backoff());
        $jobSkip->handle();
        Http::assertNothingSent();

        // Con base_url y secreto envía POST firmado con HMAC-SHA256 (1° éxito 200, 2° error 500)
        config()->set('sso.base_url', 'https://sso.ejemplo.local');
        config()->set('sso.app_key', 'app-123');
        config()->set('sso.webhook_secret', 'wh-secret');

        (new NotificarCambioRolAlSso('client.role.updated', ['rol' => 'Editor']))->handle();

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/webhook/roles-updated'
                && $req->hasHeader('X-SSO-Event', 'client.role.updated')
                && $req->hasHeader('X-SSO-App-Key', 'app-123')
                && str_starts_with((string) $req->header('X-SSO-Signature')[0], 'sha256=');
        });

        // Respuesta 500 lanza RuntimeException para reintento
        $this->expectException(\RuntimeException::class);
        (new NotificarCambioRolAlSso('client.role.deleted', ['rol' => 'Editor']))->handle();
    }

    #[Test]
    public function registrar_suspension_en_sso_envia_webhook_omite_sin_url_y_propaga_connection_exception(): void
    {
        Http::fake([
            'https://sso.ejemplo.local/sso/webhook/usuario-suspendido-local' => Http::sequence()
                ->push(['ok' => true], 200)
                ->pushFailedConnection('Timeout'),
        ]);

        config()->set('sso.base_url', '');
        $job = new RegistrarSuspensionEnSso(10, 'jdoe');
        $this->assertSame('sso-outbound', $job->queue);
        $this->assertSame([30, 120, 300], $job->backoff());
        $job->handle();
        Http::assertNothingSent();

        config()->set('sso.base_url', 'https://sso.ejemplo.local');
        config()->set('sso.app_key', 'app-123');
        config()->set('sso.webhook_secret', 'wh-secret');

        $job->handle();

        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->url() === 'https://sso.ejemplo.local/sso/webhook/usuario-suspendido-local'
                && $req->hasHeader('X-SSO-Event', 'client.user.suspended_local');
        });

        // ConnectionException se propaga
        $this->expectException(ConnectionException::class);
        $job->handle();
    }

    #[Test]
    public function process_sso_revocation_maneja_token_sesion_y_acceso_conservando_roles_locales(): void
    {
        Event::fake([UserSessionTerminated::class]);

        $user = Usuario::factory()->create(['uuid' => 'uuid-rev-1']);
        $roleSso = Role::create(['name' => 'RolSSO']);
        $roleLocal = Role::create(['name' => 'RolLocal']);

        DB::table('role_user')->insert([
            ['usuario_id' => $user->id, 'role_id' => $roleSso->id, 'sso_managed' => true, 'created_at' => now(), 'updated_at' => now()],
            ['usuario_id' => $user->id, 'role_id' => $roleLocal->id, 'sso_managed' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 1. Revocación de token sin sesión local -> agrega JTI a Redis blacklist
        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('setex')->twice()->andReturnTrue();
        Redis::shouldReceive('connection')->twice()->with('sso_local')->andReturn($redisConn);

        $jobTokenMissing = new ProcessSsoRevocation('token', [
            'jti' => 'jti-orphan-1',
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);
        $this->assertSame('sso-inbound', $jobTokenMissing->queue);
        $jobTokenMissing->handle();

        // 2. Revocación de token con sesión existente -> cierra sesión y emite UserSessionTerminated
        $sesion = SsoSession::create([
            'jti' => 'jti-active-2',
            'access_token' => 'tok',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-rev-1',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        (new ProcessSsoRevocation('token', [
            'jti' => 'jti-active-2',
            'user_uuid' => 'uuid-rev-1',
            'razon' => 'webhook_revoked',
        ]))->handle();

        $this->assertFalse($sesion->fresh()->activa);
        Event::assertDispatched(
            UserSessionTerminated::class,
            static fn (UserSessionTerminated $e): bool => $e->userId === $user->id
                && $e->jti === 'jti-active-2'
                && $e->ssoSessionId === $sesion->id
        );

        // 3. Revocación de acceso elimina solo sso_managed=true y cierra Login
        $loginRow = Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'sess-rev-1',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        (new ProcessSsoRevocation('access', [
            'user_uuid' => 'uuid-rev-1',
            'revoke_session' => true,
        ]))->handle();

        $this->assertDatabaseMissing('role_user', ['usuario_id' => $user->id, 'role_id' => $roleSso->id]);
        $this->assertDatabaseHas('role_user', ['usuario_id' => $user->id, 'role_id' => $roleLocal->id]);
        $this->assertFalse($loginRow->fresh()->open);

        // 4. Tipo desconocido no lanza excepción
        (new ProcessSsoRevocation('unknown_type', []))->handle();
        $this->assertTrue(true);
    }

    #[Test]
    public function process_sso_role_sync_provisiona_usuario_asigna_rol_y_actualiza_sesion(): void
    {
        Catalogo::firstOrCreate(['catalogo' => 'USR_ACTIVO'], ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $role = Role::create(['name' => 'Analista']);

        $sesion = SsoSession::create([
            'jti' => 'jti-sync-1',
            'access_token' => 'tok',
            'usuario_sub' => 'uuid-nuevo-99',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $job = new ProcessSsoRoleSync('granted', [
            'user_uuid' => 'uuid-nuevo-99',
            'rol' => 'Analista',
            'datos_usuario' => [
                'correo' => 'nuevo.sso@ejemplo.com',
                'usuario' => 'nuevo.sso',
                'nombres' => 'Elena',
                'apellido_paterno' => 'Vega',
            ],
        ]);
        $this->assertSame('sso-inbound', $job->queue);
        $job->handle();

        $createdUser = Usuario::where('uuid', 'uuid-nuevo-99')->first();
        $this->assertNotNull($createdUser);
        $this->assertTrue((bool) $createdUser->sso_managed);
        $this->assertDatabaseHas('role_user', [
            'usuario_id' => $createdUser->id,
            'role_id' => $role->id,
            'sso_managed' => true,
        ]);

        $sesion->refresh();
        $this->assertSame('Analista', $sesion->role_name);
        $this->assertSame($role->id, $sesion->role_id);

        // Rol inexistente o tipo desconocido no lanzan excepción
        (new ProcessSsoRoleSync('granted', ['user_uuid' => 'uuid-nuevo-99', 'rol' => 'NoExiste']))->handle();
        (new ProcessSsoRoleSync('other', []))->handle();
    }

    #[Test]
    public function process_sso_revocation_token_no_expulsa_si_sesion_ya_cerrada_o_hay_otra_mas_reciente(): void
    {
        Event::fake([UserSessionTerminated::class]);

        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('setex')->twice()->andReturnTrue();
        Redis::shouldReceive('connection')->twice()->with('sso_local')->andReturn($redisConn);

        $user = Usuario::factory()->create(['uuid' => 'uuid-rev-race']);

        $sesionVieja = SsoSession::create([
            'jti' => 'jti-old-race',
            'access_token' => 'tok-old',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-rev-race',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $sesionNueva = SsoSession::create([
            'jti' => 'jti-new-race',
            'access_token' => 'tok-new',
            'usuario_id' => $user->id,
            'usuario_sub' => 'uuid-rev-race',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        // 1. Revocar token viejo cuando existe una sesión activa más reciente -> no emite WS
        (new ProcessSsoRevocation('token', [
            'jti' => 'jti-old-race',
            'user_uuid' => 'uuid-rev-race',
            'reason' => 'single_device',
        ]))->handle();

        $this->assertFalse($sesionVieja->fresh()->activa);
        $this->assertTrue($sesionNueva->fresh()->activa);
        Event::assertNotDispatched(UserSessionTerminated::class);

        // 2. Reprocesar revocación de sesión ya cerrada -> no emite WS
        (new ProcessSsoRevocation('token', [
            'jti' => 'jti-old-race',
            'user_uuid' => 'uuid-rev-race',
            'reason' => 'single_device',
        ]))->handle();

        Event::assertNotDispatched(UserSessionTerminated::class);
    }
}
