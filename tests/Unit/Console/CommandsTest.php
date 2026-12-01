<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use App\Jobs\ProcessAuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Login;
use App\Models\Usuario;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditMongoIndexManager;
use App\Services\Audit\AuditRetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function anonymize_user_maneja_inexistente_cancelacion_y_anonimizacion_completa(): void
    {
        // 1. ID vacío y usuario inexistente
        $this->artisan('privacy:anonymize', ['user_id' => '   '])
            ->expectsOutputToContain('requerido')
            ->assertFailed();

        $this->artisan('privacy:anonymize', ['user_id' => '99999'])
            ->expectsOutputToContain('No se encontró ningún usuario')
            ->assertFailed();

        $user = Usuario::factory()->create([
            'nombres' => 'Roberto',
            'correo' => 'roberto@empresa.com',
            'usuario' => 'roberto.m',
        ]);
        $suspendido = Catalogo::create(['catalogo' => 'USR_SUSPENDIDO', 'etiqueta' => 'Suspendido', 'activo' => 'true', 'orden' => 2]);
        $activoCfg = Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);

        ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'celular',
            'valor' => '5511223344',
            'cat_status' => $activoCfg->id,
        ]);
        $login = Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'sess-anon-1',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        $prompt = '¿Estás seguro de ANONIMIZAR al usuario roberto.m (Roberto)? Esta acción es IRREVERSIBLE.';

        // 2. Cancelación interactiva no modifica al usuario
        $this->artisan('privacy:anonymize', ['user_id' => (string) $user->id])
            ->expectsConfirmation($prompt, 'no')
            ->assertSuccessful();
        $this->assertSame('Roberto', $user->fresh()->nombres);

        // 3. Confirmación positiva anonimiza, cierra sesiones, borra configs, hace soft-delete y audita
        $this->artisan('privacy:anonymize', ['user_id' => (string) $user->id])
            ->expectsConfirmation($prompt, 'yes')
            ->expectsOutputToContain('anonimizado')
            ->assertSuccessful();

        $anon = Usuario::withTrashed()->findOrFail($user->id);
        $this->assertSame('Usuario', $anon->nombres);
        $this->assertSame('Eliminado', $anon->apellido_paterno);
        $this->assertSame('deleted_' . $user->id, $anon->usuario);
        $this->assertStringStartsWith("ANONIMO_{$user->id}_", $anon->correo);
        $this->assertSame($suspendido->id, $anon->cat_status);
        $this->assertNotNull($anon->deleted_at);
        $this->assertFalse($login->fresh()->open);
        $this->assertSoftDeleted('configuracion_usuarios', ['usuario_id' => $user->id]);

        Queue::assertPushed(ProcessAuditLog::class, static fn (ProcessAuditLog $j): bool => ($j->data['permiso'] ?? null) === 'privacy.right_to_erasure');
    }

    #[Test]
    public function ensure_audit_mongo_indexes_soporta_opcion_drop_y_maneja_errores(): void
    {
        $mockOk = Mockery::mock(AuditMongoIndexManager::class);
        $mockOk->shouldReceive('collectionName')->once()->andReturn('audit_logs');
        $mockOk->shouldReceive('dropManagedIndexes')->once()->andReturn(['idx_old']);
        $mockOk->shouldReceive('ensureIndexes')->once()->andReturn(['idx_new']);
        $this->app->instance(AuditMongoIndexManager::class, $mockOk);

        $this->artisan('audit:ensure-indexes --drop')
            ->expectsOutputToContain('idx_old')
            ->expectsOutputToContain('idx_new')
            ->assertSuccessful();

        $mockFail = Mockery::mock(AuditMongoIndexManager::class);
        $mockFail->shouldReceive('collectionName')->once()->andReturn('audit_logs');
        $mockFail->shouldReceive('ensureIndexes')->once()->andThrow(new \RuntimeException('Mongo down'));
        $this->app->instance(AuditMongoIndexManager::class, $mockFail);

        $this->artisan('audit:ensure-indexes')
            ->expectsOutputToContain('Mongo down')
            ->assertFailed();
    }

    #[Test]
    public function replay_audit_fallback_maneja_vacio_exito_y_fallos_parciales(): void
    {
        // 0 pendientes
        $mockEmpty = Mockery::mock(AuditFallbackStorage::class);
        $mockEmpty->shouldReceive('countPending')->once()->andReturn(0);
        $this->app->instance(AuditFallbackStorage::class, $mockEmpty);

        $this->artisan('audit:replay-fallback')
            ->expectsOutputToContain('No hay registros de auditoría pendientes')
            ->assertSuccessful();

        // Replay exitoso limpia caché de último hash
        $mockOk = Mockery::mock(AuditFallbackStorage::class);
        $mockOk->shouldReceive('countPending')->once()->andReturn(2);
        $mockOk->shouldReceive('replayPending')->once()->with(100)->andReturn([
            'replayed' => 2,
            'failed' => 0,
            'remaining' => 0,
        ]);
        $mockIntegrity = Mockery::mock(AuditIntegrityService::class);
        $mockIntegrity->shouldReceive('forgetCachedLastHash')->once();

        $this->app->instance(AuditFallbackStorage::class, $mockOk);
        $this->app->instance(AuditIntegrityService::class, $mockIntegrity);

        $this->artisan('audit:replay-fallback --limit=100')->assertSuccessful();

        // Replay con fallos devuelve FAILURE
        $mockPartial = Mockery::mock(AuditFallbackStorage::class);
        $mockPartial->shouldReceive('countPending')->once()->andReturn(1);
        $mockPartial->shouldReceive('replayPending')->once()->with(500)->andReturn([
            'replayed' => 0,
            'failed' => 1,
            'remaining' => 1,
        ]);
        $this->app->instance(AuditFallbackStorage::class, $mockPartial);

        $this->artisan('audit:replay-fallback')->assertFailed();
    }

    #[Test]
    public function verify_audit_integrity_reporta_cadena_comprometida_y_excepciones(): void
    {
        $mockBroken = Mockery::mock(AuditIntegrityService::class);
        $mockBroken->shouldReceive('verifyMongoCollection')->once()->with(200)->andReturn([
            'valid' => false,
            'checked' => 10,
            'signed_count' => 10,
            'unsigned_count' => 0,
            'invalid_hashes' => ['evt-tampered'],
            'broken_links' => ['evt-gap'],
        ]);
        $this->app->instance(AuditIntegrityService::class, $mockBroken);

        $this->artisan('audit:verify-integrity --limit=200')
            ->expectsOutputToContain('evt-tampered')
            ->expectsOutputToContain('evt-gap')
            ->assertFailed();

        $mockErr = Mockery::mock(AuditIntegrityService::class);
        $mockErr->shouldReceive('verifyMongoCollection')->once()->andThrow(new \RuntimeException('No connection'));
        $this->app->instance(AuditIntegrityService::class, $mockErr);

        $this->artisan('audit:verify-integrity')
            ->expectsOutputToContain('No connection')
            ->assertFailed();
    }

    #[Test]
    public function prune_system_logs_retorna_failure_ante_configuracion_invalida_o_excepcion(): void
    {
        $mockInvalid = Mockery::mock(AuditRetentionService::class);
        $mockInvalid->shouldReceive('executePrune')->once()->andThrow(new \InvalidArgumentException('Días inválidos'));
        $this->app->instance(AuditRetentionService::class, $mockInvalid);

        $this->artisan('privacy:prune-logs')
            ->expectsOutputToContain('Días inválidos')
            ->assertFailed();

        $mockError = Mockery::mock(AuditRetentionService::class);
        $mockError->shouldReceive('previewPrune')->once()->andThrow(new \RuntimeException('Error Mongo'));
        $this->app->instance(AuditRetentionService::class, $mockError);

        $this->artisan('privacy:prune-logs --dry-run')
            ->expectsOutputToContain('Error Mongo')
            ->assertFailed();
    }

    #[Test]
    public function run_system_backup_omite_ejecucion_cuando_esta_deshabilitado_y_mongo_role_script_usa_defaults(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'backup_enabled',
            'valor' => 'false',
            'tipo_dato' => 'boolean',
            'categoria' => 'Backups',
        ]);
        Cache::flush();

        $this->artisan('system:backup')
            ->expectsOutputToContain('Respaldos desactivados')
            ->assertSuccessful();

        $this->artisan('audit:mongo-role-script')
            ->expectsOutputToContain('manuti_audit_app')
            ->expectsOutputToContain('manuti_audit_pruner')
            ->assertSuccessful();
    }
}
