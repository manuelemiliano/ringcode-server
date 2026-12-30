<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\AuditCaptureMode;
use App\Http\Middleware\AuditMiddleware;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSampler;
use App\Services\Audit\AuditSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditPipelinePhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function middleware_aplica_politica_de_permiso_y_worker_construye_bson_v2_sanitizado(): void
    {
        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Administrador']);
        $permission = Permission::create([
            'slug' => 'test.users.update',
            'name' => 'Actualizar Prueba',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $policy = AuditPolicy::factory()
            ->forPermission('test.users.update')
            ->captureMode(AuditCaptureMode::PayloadFiltered)
            ->create([
                'allowlist' => ['nombres', 'correo', 'telefono_movil', 'rfc', 'secret_interno'],
                'denylist' => ['secret_interno'],
                'masked_fields' => ['correo', 'telefono_movil'],
                'retention_days' => 730,
                'legal_hold_default' => true,
            ]);

        Route::middleware(['web', AuditMiddleware::class, 'can:test.users.update'])
            ->put('/test-audit/users/42', static fn () => response()->json(['ok' => true]))
            ->name('test.users.update');

        $this->actingAs($user)
            ->withHeader('X-Correlation-Id', 'req-2026-test-01')
            ->put('/test-audit/users/42?token=secreto_url&correo=query@test.com', [
                'nombres' => 'Carlos',
                'correo' => 'carlos@dominio.com',
                'telefono_movil' => '5512345678',
                'rfc' => 'XAXX010101000',
                'password' => 'ClaveUltraSecreta',
                'secret_interno' => 'no-persistir',
                'campo_extra' => 'excluido-por-allowlist',
            ])
            ->assertOk();

        /** @var ProcessAuditLog|null $dispatchedJob */
        $dispatchedJob = null;
        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job) use (&$dispatchedJob): bool {
            $dispatchedJob = $job;

            return true;
        });

        $this->assertNotNull($dispatchedJob);
        $this->assertSame('auditoria', $dispatchedJob->queue);
        // Password jamás debe viajar en texto plano hacia Redis
        $this->assertIsArray($dispatchedJob->data['payload']);
        $this->assertArrayNotHasKey('password', $dispatchedJob->data['payload']);

        // Ejecutar lógica del worker (sin depender de instancia MongoDB en pruebas)
        $document = $dispatchedJob->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
        );

        $this->assertNotNull($document);
        $this->assertSame('req-2026-test-01', $document['correlation_id']);
        $this->assertSame('web', $document['canal']);
        $this->assertTrue($document['legal_hold']);

        /** @var array<string, mixed> $politicaAplicada */
        $politicaAplicada = $document['politica_aplicada'];
        $this->assertSame($policy->id, $politicaAplicada['policy_id']);
        $this->assertSame('payload_filtered', $politicaAplicada['modo_captura']);
        $this->assertIsArray($politicaAplicada['campos_redactados']);
        $this->assertContains('correo', $politicaAplicada['campos_redactados']);
        $this->assertContains('telefono_movil', $politicaAplicada['campos_redactados']);
        $this->assertContains('secret_interno', $politicaAplicada['campos_redactados']);
        $this->assertContains('query.token', $politicaAplicada['campos_redactados']);

        /** @var array<string, mixed> $datos */
        $datos = $document['datos'];
        /** @var array<string, mixed> $sanitizedPayload */
        $sanitizedPayload = $datos['payload'];
        $this->assertSame([
            'nombres' => 'Carlos',
            'correo' => 'c***@dominio.com',
            'telefono_movil' => '****5678',
            'rfc' => 'XAXX*******00',
        ], $sanitizedPayload);

        // Compatibilidad v1 preservada con datos sanitizados
        $this->assertSame($sanitizedPayload, $document['payload']);
        $this->assertIsString($document['url']);
        $this->assertStringNotContainsString('secreto_url', $document['url']);
    }

    #[Test]
    public function respeta_politica_metadata_only_y_suprime_auditoria_si_is_auditable_es_false(): void
    {
        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Operador']);

        $permMeta = Permission::create([
            'slug' => 'test.meta.action',
            'name' => 'Solo Meta',
            'module' => 'Operación',
            'auditable' => true,
        ]);
        $permSilent = Permission::create([
            'slug' => 'test.silent.action',
            'name' => 'Silenciado',
            'module' => 'Operación',
            'auditable' => true,
        ]);
        $role->permissions()->attach([$permMeta->id, $permSilent->id]);
        $user->roles()->attach($role);

        AuditPolicy::factory()
            ->forPermission('test.meta.action')
            ->captureMode(AuditCaptureMode::MetadataOnly)
            ->create();

        AuditPolicy::factory()
            ->forPermission('test.silent.action')
            ->create(['is_auditable' => false]);

        Route::middleware(['web', AuditMiddleware::class, 'can:test.meta.action'])
            ->post('/test-audit/meta', static fn () => response()->json(['ok' => true]));

        Route::middleware(['web', AuditMiddleware::class, 'can:test.silent.action'])
            ->post('/test-audit/silent', static fn () => response()->json(['ok' => true]));

        $this->actingAs($user)->post('/test-audit/silent', ['dato' => 'no-auditar'])->assertOk();
        Queue::assertNothingPushed();

        $this->actingAs($user)->post('/test-audit/meta', ['dato' => 'secreto-no-enviar'])->assertOk();
        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job): bool {
            return $job->data['payload'] === [];
        });
    }

    #[Test]
    public function aplica_muestreo_en_lecturas_get_y_siempre_audita_post(): void
    {
        // Forzamos el dado en 75 (> 20) para que GET con sampling_rate=20 sea descartado
        $this->app->singleton(AuditSampler::class, static fn (): AuditSampler => new AuditSampler(static fn (): int => 75));

        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Auditor']);
        $permission = Permission::create([
            'slug' => 'test.reports.access',
            'name' => 'Acceso Reportes',
            'module' => 'Reportes',
            'auditable' => true,
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        AuditPolicy::factory()
            ->forPermission('test.reports.access')
            ->create(['sampling_rate' => 20]);

        Route::middleware(['web', AuditMiddleware::class, 'can:test.reports.access'])
            ->get('/test-audit/reports', static fn () => response()->json(['items' => []]));

        Route::middleware(['web', AuditMiddleware::class, 'can:test.reports.access'])
            ->post('/test-audit/reports', static fn () => response()->json(['created' => true]));

        // GET debe omitirse por sampling (roll 75 > 20)
        $this->actingAs($user)->get('/test-audit/reports')->assertOk();
        Queue::assertNothingPushed();

        // POST debe auditarse siempre aunque sampling_rate=20
        $this->actingAs($user)->post('/test-audit/reports', ['titulo' => 'Q4'])->assertOk();
        Queue::assertPushed(ProcessAuditLog::class, 1);
    }

    #[Test]
    public function soporta_eventos_explicitos_con_prefijo_auditar_y_cabeceras_en_full_sanitized(): void
    {
        $policy = AuditPolicy::factory()
            ->forEvent('auditar:webhook_received')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create(['retention_days' => 90]);

        Route::middleware(['web', AuditMiddleware::class . ':webhook_received'])
            ->post('/test-audit/webhook', static fn () => response()->json(['received' => true]));

        $this->withHeaders([
            'Authorization' => 'Bearer super-secret-jwt',
            'X-Webhook-Signature' => 'sha256=deadbeef',
            'X-Origin-Service' => 'billing-core',
        ])->postJson('/test-audit/webhook', [
            'event' => 'invoice.paid',
            'customer_email' => 'cliente@empresa.com',
        ])->assertOk();

        /** @var ProcessAuditLog|null $dispatchedJob */
        $dispatchedJob = null;
        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job) use (&$dispatchedJob): bool {
            $dispatchedJob = $job;

            return true;
        });

        $this->assertNotNull($dispatchedJob);
        $this->assertSame('webhook', $dispatchedJob->data['canal']);

        // Authorization nunca debe viajar en texto plano en el job hacia Redis
        /** @var array<string, mixed> $queuedHeaders */
        $queuedHeaders = $dispatchedJob->data['headers'];
        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $queuedHeaders['authorization']);
        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $queuedHeaders['x-webhook-signature']);

        $document = $dispatchedJob->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
        );

        $this->assertNotNull($document);
        /** @var array<string, mixed> $polMeta */
        $polMeta = $document['politica_aplicada'];
        $this->assertSame($policy->id, $polMeta['policy_id']);
        $this->assertSame('full_sanitized', $polMeta['modo_captura']);

        /** @var array<string, mixed> $datos */
        $datos = $document['datos'];
        /** @var array<string, mixed> $payload */
        $payload = $datos['payload'];
        $this->assertSame('c***@empresa.com', $payload['customer_email']);
    }

    #[Test]
    public function procesa_despachos_directos_legados_cli_aplicando_politica_y_sanitizacion(): void
    {
        AuditPolicy::factory()
            ->forEvent('system.backup')
            ->captureMode(AuditCaptureMode::PayloadFiltered)
            ->create(['retention_days' => 1095]);

        $job = new ProcessAuditLog([
            'usuario_id' => null,
            'usuario_nombre' => 'SYSTEM',
            'permiso' => 'system.backup',
            'url' => 'CLI',
            'metodo' => 'CRON',
            'ip' => '127.0.0.1',
            'status' => 200,
            'payload' => [
                'destination' => 'SFTP',
                'password' => 'sftp-secret',
                'notify_email' => 'ops@manuti.mx',
            ],
            'created_at' => now(),
        ]);

        $document = $job->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
        );

        $this->assertNotNull($document);
        $this->assertSame('cli', $document['canal']);
        $this->assertSame('SYSTEM', $document['usuario_nombre']);

        /** @var array<string, mixed> $payload */
        $payload = $document['payload'];
        $this->assertArrayNotHasKey('password', $payload);
        $this->assertSame('SFTP', $payload['destination']);
        $this->assertSame('o***@manuti.mx', $payload['notify_email']);
    }
}
