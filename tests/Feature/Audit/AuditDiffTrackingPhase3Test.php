<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\AuditCaptureMode;
use App\Http\Middleware\AuditMiddleware;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditPolicy;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditDiffTrackingPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function captura_diff_en_memoria_sin_queries_extra_y_calcula_diff_en_horizon(): void
    {
        $admin = Usuario::factory()->create();
        $target = Usuario::factory()->create([
            'nombres' => 'Carlos',
            'correo' => 'carlos.viejo@dominio.com',
        ]);

        $role = Role::create(['name' => 'Administrador']);
        $permission = Permission::create([
            'slug' => 'test.diff.update',
            'name' => 'Actualizar Usuario con Diff',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $admin->roles()->attach($role);

        AuditPolicy::factory()
            ->forPermission('test.diff.update')
            ->captureMode(AuditCaptureMode::DiffAntesDespues)
            ->create([
                'masked_fields' => ['correo'],
            ]);

        // Precargamos la política en caché para aislar las queries durante la actualización
        app(AuditPolicyResolver::class)->resolveForPermission('test.diff.update', 'Gestión de Usuarios');

        $updateQueriesCount = 0;

        Route::middleware(['web', AuditMiddleware::class, 'can:test.diff.update'])
            ->put('/test-audit/diff-user/{usuario}', function (Usuario $usuario) use (&$updateQueriesCount) {
                DB::flushQueryLog();
                DB::enableQueryLog();

                $usuario->nombres = 'Carlos Alberto';
                $usuario->correo = 'carlos.nuevo@dominio.com';
                $usuario->password = 'NuevaPassword123!';
                $usuario->save();

                $updateQueriesCount = count(DB::getQueryLog());
                DB::disableQueryLog();

                return response()->json(['ok' => true]);
            });

        $this->actingAs($admin)
            ->put("/test-audit/diff-user/{$target->id}", [
                'nombres' => 'Carlos Alberto',
            ])
            ->assertOk();

        // Solo el UPDATE de Eloquent (cero SELECT extra N+1 para capturar before/after)
        $this->assertSame(1, $updateQueriesCount);

        /** @var ProcessAuditLog|null $dispatchedJob */
        $dispatchedJob = null;
        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job) use (&$dispatchedJob): bool {
            $dispatchedJob = $job;

            return true;
        });

        $this->assertNotNull($dispatchedJob);
        // En modo diff_antes_despues no se envía payload crudo
        $this->assertSame([], $dispatchedJob->data['payload']);
        $this->assertIsArray($dispatchedJob->data['raw_changes']);
        $this->assertCount(1, $dispatchedJob->data['raw_changes']);

        // Password jamás debe viajar en raw_changes hacia Redis
        /** @var array<string, mixed> $firstChange */
        $firstChange = $dispatchedJob->data['raw_changes'][0];
        /** @var array<string, mixed> $rawBefore */
        $rawBefore = $firstChange['before'];
        /** @var array<string, mixed> $rawAfter */
        $rawAfter = $firstChange['after'];
        $this->assertArrayNotHasKey('password', $rawBefore);
        $this->assertArrayNotHasKey('password', $rawAfter);
        $this->assertArrayNotHasKey('updated_at', $rawAfter);

        // El cálculo final de diff y enmascaramiento ocurre en el worker ProcessAuditLog
        $document = $dispatchedJob->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
            app(AuditDiffCalculator::class),
        );

        $this->assertNotNull($document);
        /** @var array<string, mixed> $datos */
        $datos = $document['datos'];
        $this->assertSame([], $datos['payload']);
        $this->assertSame([
            'nombres' => 'Carlos',
            'correo' => 'c***@dominio.com',
        ], $datos['antes']);
        $this->assertSame([
            'nombres' => 'Carlos Alberto',
            'correo' => 'c***@dominio.com',
        ], $datos['despues']);
        $this->assertSame(['nombres', 'correo'], $datos['campos_modificados']);

        /** @var array<string, mixed> $politicaAplicada */
        $politicaAplicada = $document['politica_aplicada'];
        $this->assertSame('diff_antes_despues', $politicaAplicada['modo_captura']);
        $this->assertIsArray($politicaAplicada['campos_redactados']);
        $this->assertContains('correo', $politicaAplicada['campos_redactados']);
    }

    #[Test]
    public function captura_cambios_eav_cifrados_y_planos_en_configuracion_usuarios_junto_al_modelo(): void
    {
        Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);

        ConfiguracionSistema::create([
            'clave' => 'security_pii_fields',
            'valor' => json_encode(['celular'], JSON_THROW_ON_ERROR),
            'tipo_dato' => 'array',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        $admin = Usuario::factory()->create();
        $target = Usuario::factory()->create(['nombres' => 'Laura']);

        // Estado inicial EAV previo a la petición auditable
        $target->setConfig('celular', '5511112222');
        $target->setConfig('tema', 'claro');

        $role = Role::create(['name' => 'Administrador']);
        $permission = Permission::create([
            'slug' => 'test.eav.update',
            'name' => 'Actualizar Perfil EAV',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $admin->roles()->attach($role);

        AuditPolicy::factory()
            ->forPermission('test.eav.update')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create(['inherit_global_pii' => true]);

        Route::middleware(['web', AuditMiddleware::class, 'can:test.eav.update'])
            ->put('/test-audit/eav-user/{usuario}', function (Usuario $usuario) {
                $usuario->nombres = 'Laura Elena';
                $usuario->save();

                $usuario->setConfig('celular', '5598765432');
                $usuario->setConfig('tema', 'oscuro');

                return response()->json(['ok' => true]);
            });

        $this->actingAs($admin)
            ->put("/test-audit/eav-user/{$target->id}", [
                'nombres' => 'Laura Elena',
                'celular' => '5598765432',
            ])
            ->assertOk();

        /** @var ProcessAuditLog|null $dispatchedJob */
        $dispatchedJob = null;
        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job) use (&$dispatchedJob): bool {
            $dispatchedJob = $job;

            return true;
        });

        $this->assertNotNull($dispatchedJob);

        $document = $dispatchedJob->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
            app(AuditDiffCalculator::class),
        );

        $this->assertNotNull($document);
        /** @var array<string, mixed> $datos */
        $datos = $document['datos'];

        // Modo full_sanitized conserva payload sanitizado + diff unificado (Eloquent + EAV)
        $this->assertSame([
            'nombres' => 'Laura Elena',
            'celular' => '****5432',
        ], $datos['payload']);

        $this->assertSame([
            'nombres' => 'Laura',
            'eav.celular' => '****2222',
            'eav.tema' => 'claro',
        ], $datos['antes']);

        $this->assertSame([
            'nombres' => 'Laura Elena',
            'eav.celular' => '****5432',
            'eav.tema' => 'oscuro',
        ], $datos['despues']);

        $this->assertSame(['nombres', 'eav.celular', 'eav.tema'], $datos['campos_modificados']);
        // No debe haber ruido de entidad secundaria ConfiguracionUsuario
        $this->assertSame([
            ['tipo' => 'Usuario', 'id' => $target->id, 'evento' => 'updated'],
        ], $datos['entidades']);
    }

    #[Test]
    public function no_activa_captura_de_cambios_cuando_la_politica_no_exige_diff(): void
    {
        $admin = Usuario::factory()->create();
        $role = Role::create(['name' => 'Administrador']);
        $permission = Permission::create([
            'slug' => 'test.nodiff.update',
            'name' => 'Actualizar sin Diff',
            'module' => 'Roles y Permisos',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $admin->roles()->attach($role);

        AuditPolicy::factory()
            ->forPermission('test.nodiff.update')
            ->captureMode(AuditCaptureMode::PayloadFiltered)
            ->create();

        $wasRecordingInsideController = null;

        Route::middleware(['web', AuditMiddleware::class, 'can:test.nodiff.update'])
            ->put('/test-audit/no-diff/{role}', function (Role $role) use (&$wasRecordingInsideController) {
                $wasRecordingInsideController = app(AuditChangeCollector::class)->isRecording();
                $role->description = 'Descripción nueva';
                $role->save();

                return response()->json(['ok' => true]);
            });

        $this->actingAs($admin)
            ->put("/test-audit/no-diff/{$role->id}", ['description' => 'Descripción nueva'])
            ->assertOk();

        $this->assertFalse($wasRecordingInsideController);

        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job): bool {
            return $job->data['raw_changes'] === [];
        });
    }

    #[Test]
    public function captura_ciclo_completo_created_deleted_restored_y_limpia_colector_tras_excepcion(): void
    {
        $collector = app(AuditChangeCollector::class);

        $tracked = $collector->recordDuring(static function (): Role {
            $role = Role::create([
                'name' => 'Revisor Temporal',
                'description' => 'Rol de prueba',
            ]);
            $role->delete();
            $role->restore();

            return $role;
        });

        $this->assertFalse($collector->isRecording());
        $this->assertCount(3, $tracked['changes']);
        $this->assertSame('created', $tracked['changes'][0]['event']);
        $this->assertSame('deleted', $tracked['changes'][1]['event']);
        $this->assertSame('restored', $tracked['changes'][2]['event']);

        // Si ocurre excepción durante recordDuring, el colector debe limpiarse sin fugas
        try {
            $collector->recordDuring(static function (): void {
                Role::create(['name' => 'Rol Abortado', 'description' => 'Temporal']);

                throw new \RuntimeException('Fallo simulado');
            });
            $this->fail('Se esperaba RuntimeException.');
        } catch (\RuntimeException) {
            $this->assertFalse($collector->isRecording());
            $this->assertSame([], $collector->flushAndStop());
        }
    }
}
