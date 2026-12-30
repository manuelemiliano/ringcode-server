<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Http\Middleware\AuditMiddleware;
use App\Jobs\ProcessAuditLog;
use App\Models\ConfiguracionSistema;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditRetentionService;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\CorrelationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Mockery;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\DeleteResult;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditResilienceAndCompliancePhase4Test extends TestCase
{
    use RefreshDatabase;

    private string $tempFallbackDir;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        app(CorrelationContext::class)->clear();

        $this->tempFallbackDir = sys_get_temp_dir() . '/manuti_phase4_fallback_' . uniqid('', true);
        config()->set('audit.fallback.enabled', true);
        config()->set('audit.fallback.path', $this->tempFallbackDir);
        config()->set('audit.integrity.enabled', true);
        config()->set('audit.integrity.hmac_key', 'phase4-test-secret');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempFallbackDir)) {
            $files = glob($this->tempFallbackDir . '/*');
            if (is_array($files)) {
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
            @rmdir($this->tempFallbackDir);
        }

        parent::tearDown();
    }

    #[Test]
    public function correlation_id_middleware_genera_y_propaga_identificador_a_respuesta_y_cola(): void
    {
        Queue::fake();

        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Admin']);
        $permission = Permission::create([
            'slug' => 'test.corr.action',
            'name' => 'Acción Correlacionada',
            'module' => 'Auditoría',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        Route::middleware(['web', AuditMiddleware::class, 'can:test.corr.action'])
            ->post('/test-audit/correlated', static fn () => response()->json(['ok' => true]));

        // 1. Sin header entrante: genera correlation_id automático
        $response = $this->actingAs($user)
            ->post('/test-audit/correlated', ['nota' => 'hola'])
            ->assertOk();

        $generatedId = $response->headers->get('X-Correlation-Id');
        $this->assertIsString($generatedId);
        $this->assertStringStartsWith('req-', $generatedId);

        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job) use ($generatedId): bool {
            return ($job->data['correlation_id'] ?? null) === $generatedId
                && in_array('correlation:' . $generatedId, $job->tags(), true);
        });

        // 2. Con header entrante válido: preserva el correlation_id
        app(CorrelationContext::class)->clear();
        $response2 = $this->actingAs($user)
            ->withHeader('X-Correlation-Id', 'ext-trace-9988')
            ->post('/test-audit/correlated', ['nota' => 'externo'])
            ->assertOk();

        $this->assertSame('ext-trace-9988', $response2->headers->get('X-Correlation-Id'));

        // 3. Con header malicioso (inyección): rechaza y genera uno seguro
        app(CorrelationContext::class)->clear();
        $response3 = $this->actingAs($user)
            ->withHeader('X-Correlation-Id', "malicious value with spaces\r\nInjected: 1")
            ->post('/test-audit/correlated', ['nota' => 'sanitizado'])
            ->assertOk();

        $sanitizedHeader = $response3->headers->get('X-Correlation-Id');
        $this->assertIsString($sanitizedHeader);
        $this->assertStringStartsWith('req-', $sanitizedHeader);
    }

    #[Test]
    public function process_audit_log_firma_con_hmac_y_respalda_cifrado_en_disco_si_falla_mongodb(): void
    {
        app(CorrelationContext::class)->set('req-2026-mongo-down');

        $job = new ProcessAuditLog([
            'usuario_id' => 7,
            'usuario_nombre' => 'admin',
            'permiso' => 'users.update',
            'modulo' => 'Gestión de Usuarios',
            'url' => 'https://manuti.local/usuarios/7',
            'metodo' => 'PUT',
            'ip' => '127.0.0.1',
            'status' => 200,
            'payload' => ['nombres' => 'Ana'],
            'created_at' => now(),
        ]);

        $document = $job->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
            app(AuditDiffCalculator::class),
        );
        $this->assertNotNull($document);
        $this->assertSame('req-2026-mongo-down', $document['correlation_id']);

        $integrityService = app(AuditIntegrityService::class);
        $integrityService->rememberLastHash(AuditIntegrityService::GENESIS_HASH);
        $fallbackStorage = app(AuditFallbackStorage::class);

        // Simulamos caída de MongoDB en el persister
        $result = $job->persistWithIntegrityAndFallback(
            $document,
            $integrityService,
            $fallbackStorage,
            static function (): void {
                throw new \RuntimeException('MongoDB server selection timeout');
            },
        );

        $this->assertFalse($result['persisted']);
        $this->assertNotNull($result['fallback_path']);
        $this->assertFileExists($result['fallback_path']);
        $this->assertSame(1, $fallbackStorage->countPending());

        // El documento respaldado en disco ya contiene su firma HMAC-SHA256 válida
        $restored = $fallbackStorage->readDocument($result['fallback_path']);
        $this->assertTrue($integrityService->verifyDocument($restored));

        // Al recuperarse MongoDB, el replay re-inyecta y limpia el archivo
        $replayed = [];
        $summary = $fallbackStorage->replayPending(10, static function (array $doc) use (&$replayed): void {
            $replayed[] = $doc;
        });

        $this->assertSame(1, $summary['replayed']);
        $this->assertSame(0, $summary['remaining']);
        $this->assertCount(1, $replayed);
        $this->assertTrue($integrityService->verifyDocument($replayed[0]));
    }

    #[Test]
    public function retencion_granular_respeta_retencion_hasta_y_excluye_legal_hold_en_prune_logs(): void
    {
        Queue::fake();

        ConfiguracionSistema::create([
            'clave' => 'security_log_retention_days',
            'valor' => '365',
            'tipo_dato' => 'number',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        $now = Carbon::parse('2026-12-01 03:00:00', 'UTC');
        $cutoff = $now->copy()->subDays(365);

        $service = app(AuditRetentionService::class);
        $filter = $service->buildMongoPruneFilter($now, $cutoff);

        // Verificar estructura exacta del filtro: inmunidad legal_hold + retencion_hasta + respaldo legado
        $this->assertSame(['$ne' => true], $filter['legal_hold']);
        $this->assertIsArray($filter['$or']);
        /** @var array<int, array<string, mixed>> $orBranches */
        $orBranches = $filter['$or'];
        $this->assertArrayHasKey('retencion_hasta', $orBranches[0]);
        $this->assertInstanceOf(UTCDateTime::class, $orBranches[0]['retencion_hasta']['$lt']);

        // Crear un LoginLog vencido y uno reciente en SQL
        $oldLogin = new LoginLog([
            'usuario_id' => null,
            'usuario_intento' => 'viejo',
            'ip' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => false,
        ]);
        $oldLogin->created_at = $now->copy()->subDays(400);
        $oldLogin->save();

        $recentLogin = new LoginLog([
            'usuario_id' => null,
            'usuario_intento' => 'reciente',
            'ip' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => true,
        ]);
        $recentLogin->created_at = $now->copy()->subDays(10);
        $recentLogin->save();

        $deleteResult = Mockery::mock(DeleteResult::class);
        $deleteResult->shouldReceive('getDeletedCount')->once()->andReturn(14);

        $mongoCollection = Mockery::mock(Collection::class);
        $mongoCollection->shouldReceive('countDocuments')
            ->once()
            ->with(Mockery::on(static fn (mixed $f): bool => is_array($f) && ($f['legal_hold'] ?? null) === true))
            ->andReturn(3);
        $mongoCollection->shouldReceive('deleteMany')
            ->once()
            ->with(Mockery::on(static fn (mixed $f): bool => is_array($f) && ($f['legal_hold'] ?? null) === ['$ne' => true]))
            ->andReturn($deleteResult);

        $summary = $service->executePrune($now, $mongoCollection);

        $this->assertSame(1, $summary['deleted_sql']);
        $this->assertSame(14, $summary['deleted_mongo']);
        $this->assertSame(3, $summary['mongo_legal_hold_protected']);
        $this->assertDatabaseMissing($oldLogin->getTable(), ['id' => $oldLogin->id]);
        $this->assertDatabaseHas($recentLogin->getTable(), ['id' => $recentLogin->id]);
    }

    #[Test]
    public function comando_prune_logs_soporta_dry_run_y_audita_la_ejecucion_real(): void
    {
        Queue::fake();

        $mockRetention = Mockery::mock(AuditRetentionService::class);
        $mockRetention->shouldReceive('previewPrune')->once()->andReturn([
            'retention_days' => 1825,
            'fallback_cutoff' => Carbon::parse('2021-12-01 03:00:00', 'UTC'),
            'sql_login_logs_eligible' => 5,
            'mongo_eligible' => 12,
            'mongo_legal_hold_protected' => 2,
        ]);
        $mockRetention->shouldReceive('executePrune')->once()->andReturn([
            'retention_days' => 1825,
            'fallback_cutoff' => Carbon::parse('2021-12-01 03:00:00', 'UTC'),
            'deleted_sql' => 5,
            'deleted_mongo' => 12,
            'mongo_legal_hold_protected' => 2,
        ]);

        $this->app->instance(AuditRetentionService::class, $mockRetention);

        // 1. Modo --dry-run no despacha auditoría de purga ni ejecuta borrado
        $this->artisan('privacy:prune-logs --dry-run')
            ->expectsOutputToContain('protegidos por Legal Hold')
            ->assertSuccessful();
        Queue::assertNothingPushed();

        // 2. Ejecución real despacha evento audit.retention.pruned
        $this->artisan('privacy:prune-logs')
            ->expectsOutputToContain('12 documentos eliminados')
            ->expectsOutputToContain('2 documentos vencidos preservados por Legal Hold')
            ->assertSuccessful();

        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job): bool {
            return ($job->data['permiso'] ?? null) === 'audit.retention.pruned'
                && ($job->data['canal'] ?? null) === 'cli';
        });
    }

    #[Test]
    public function comandos_artisan_de_integridad_y_rol_mongodb_operan_correctamente(): void
    {
        $this->artisan('audit:mongo-role-script --app-user=app_ro_ins --prune-user=pruner_bot')
            ->expectsOutputToContain('actions: ["insert", "find"]')
            ->expectsOutputToContain('user: "app_ro_ins"')
            ->expectsOutputToContain('actions: ["find", "remove"]')
            ->expectsOutputToContain('user: "pruner_bot"')
            ->assertSuccessful();

        $mockIntegrity = Mockery::mock(AuditIntegrityService::class);
        $mockIntegrity->shouldReceive('verifyMongoCollection')
            ->once()
            ->with(500)
            ->andReturn([
                'valid' => true,
                'checked' => 50,
                'signed_count' => 50,
                'unsigned_count' => 0,
                'invalid_hashes' => [],
                'broken_links' => [],
            ]);
        $this->app->instance(AuditIntegrityService::class, $mockIntegrity);

        $this->artisan('audit:verify-integrity --limit=500')
            ->expectsOutputToContain('[OK] Cadena de integridad HMAC-SHA256 válida')
            ->assertSuccessful();
    }
}
