<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckForcedPasswordChange;
use App\Http\Middleware\CheckPasswordExpiration;
use App\Http\Middleware\CheckPendingDocuments;
use App\Http\Middleware\CheckSessionLock;
use App\Http\Middleware\CheckSystemMaintenance;
use App\Http\Middleware\CheckTwoFactor;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditDashboardService;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditRetentionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditAdminUiPhase5Test extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<class-string>
     */
    private const SKIP_SESSION_MIDDLEWARES = [
        CheckActiveSession::class,
        CheckPendingDocuments::class,
        CheckPasswordExpiration::class,
        CheckForcedPasswordChange::class,
        CheckSessionLock::class,
        CheckTwoFactor::class,
        CheckSystemMaintenance::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    /**
     * @param list<string> $permissionSlugs
     */
    private function createUserWithPermissions(array $permissionSlugs): Usuario
    {
        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Rol_' . uniqid()]);

        foreach ($permissionSlugs as $slug) {
            $perm = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => 'Permiso ' . $slug,
                    'module' => 'Auditoría',
                    'auditable' => true,
                ],
            );
            $role->permissions()->attach($perm->id);
        }

        $user->roles()->attach($role->id);

        return $user;
    }

    #[Test]
    public function protege_todas_las_vistas_de_fase_5_mediante_permisos_rbac_atomicos(): void
    {
        $userWithoutPerms = Usuario::factory()->create();

        $routes = [
            route('admin.auditoria.dashboard'),
            route('admin.auditoria.bitacora'),
            route('admin.auditoria.politicas.index'),
            route('admin.auditoria.retencion.index'),
        ];

        foreach ($routes as $url) {
            $this->actingAs($userWithoutPerms)
                ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
                ->get($url)
                ->assertForbidden();
        }
    }

    #[Test]
    public function tablero_ejecutivo_y_verificacion_hmac_funcionan_con_permiso_audit_view(): void
    {
        $mockDashboard = Mockery::mock(AuditDashboardService::class);
        $mockDashboard->shouldReceive('getHealthSummary')->once()->andReturn([
            'mongo' => [
                'connected' => true,
                'error' => null,
                'total' => 250,
                'today' => 15,
                'last_24h' => 30,
                'last_7_days' => 120,
                'legal_hold_count' => 4,
                'signed_count' => 200,
                'daily_series' => [
                    ['date' => '2026-12-01', 'count' => 15],
                ],
                'by_channel' => [
                    ['canal' => 'web', 'count' => 200],
                    ['canal' => 'api_rest', 'count' => 50],
                ],
            ],
            'queue' => [
                'redis_connected' => true,
                'queue_name' => 'auditoria',
                'pending_jobs' => 0,
                'failed_jobs' => 0,
            ],
            'policies' => [
                'total' => 5,
                'active' => 4,
                'by_scope' => ['permission' => 3, 'module' => 1, 'event' => 1, 'global' => 0],
                'auditable_permissions' => 20,
            ],
            'fallback' => [
                'enabled' => true,
                'pending_count' => 0,
                'directory' => '/tmp',
            ],
            'retention' => ['global_days' => 1825],
            'integrity' => ['enabled' => true, 'algorithm' => 'HMAC-SHA256'],
            'generated_at' => now()->toIso8601String(),
        ]);
        $this->app->instance(AuditDashboardService::class, $mockDashboard);

        $mockIntegrity = Mockery::mock(AuditIntegrityService::class);
        $mockIntegrity->shouldReceive('verifyMongoCollection')->once()->with(500)->andReturn([
            'valid' => true,
            'checked' => 50,
            'signed_count' => 50,
            'unsigned_count' => 0,
            'invalid_hashes' => [],
            'broken_links' => [],
        ]);
        $this->app->instance(AuditIntegrityService::class, $mockIntegrity);

        $user = $this->createUserWithPermissions(['audit.view']);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.auditoria.dashboard'))
            ->assertOk()
            ->assertSee('Tablero Ejecutivo y Salud de Auditoría')
            ->assertSee('HMAC-SHA256');

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->postJson(route('admin.auditoria.dashboard.verify_integrity'), ['limit' => 500])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('report.valid', true);
    }

    #[Test]
    public function explorador_forense_renderiza_filtros_avanzados_con_permiso_audit_search(): void
    {
        $user = $this->createUserWithPermissions(['audit.search']);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.auditoria.bitacora', ['correlation_id' => 'req-2026-abc']))
            ->assertOk()
            ->assertSee('Explorador Forense de Auditoría')
            ->assertSee('req-2026-abc')
            ->assertSee('Exportar CSV');
    }

    #[Test]
    public function gestor_de_politicas_permite_crud_completo_busqueda_ajax_y_sandbox_en_vivo(): void
    {
        $user = $this->createUserWithPermissions(['audit.policies.manage']);

        Permission::create([
            'slug' => 'users.update',
            'name' => 'Actualizar Usuarios',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);
        Permission::create([
            'slug' => 'users.silent',
            'name' => 'No Auditable',
            'module' => 'Gestión de Usuarios',
            'auditable' => false,
        ]);

        // 1. Index y Create prellenado desde permission_slug
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.auditoria.politicas.index', ['permission_slug' => 'users.update']))
            ->assertOk()
            ->assertSee('Gestor de Políticas de Auditoría')
            ->assertSee('users.update');

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.auditoria.politicas.create', ['permission_slug' => 'users.update']))
            ->assertOk()
            ->assertSee('Sandbox de Sanitización en Vivo');

        // 2. Buscador AJAX solo devuelve permisos con auditable = 1
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->getJson(route('admin.auditoria.politicas.permissions.search', ['q' => 'users']))
            ->assertOk()
            ->assertJsonFragment(['slug' => 'users.update'])
            ->assertJsonMissing(['slug' => 'users.silent']);

        // 3. Crear política (store) y verificar resolución inmediata en AuditPolicyResolver
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->post(route('admin.auditoria.politicas.store'), [
                'name' => 'Política Diff Usuarios',
                'scope_type' => AuditPolicyScope::Permission->value,
                'permission_slug' => 'users.update',
                'is_active' => '1',
                'is_auditable' => '1',
                'capture_mode' => AuditCaptureMode::DiffAntesDespues->value,
                'allowlist' => json_encode(['nombres', 'correo']),
                'denylist' => json_encode(['secret_field']),
                'masked_fields' => json_encode(['correo']),
                'inherit_global_pii' => '1',
                'sampling_rate' => 100,
                'retention_days' => 1095,
                'legal_hold_default' => '0',
            ])
            ->assertRedirect(route('admin.auditoria.politicas.index'));

        $policy = AuditPolicy::where('permission_slug', 'users.update')->firstOrFail();
        $this->assertSame(['nombres', 'correo'], $policy->allowlist);
        $this->assertSame(1095, $policy->retention_days);

        $resolved = app(AuditPolicyResolver::class)->resolveForPermission('users.update');
        $this->assertSame($policy->id, $resolved->policyId);
        $this->assertSame(AuditCaptureMode::DiffAntesDespues, $resolved->captureMode);

        // 4. API KTDataTable devuelve la política creada
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->getJson(route('admin.auditoria.politicas.data'))
            ->assertOk()
            ->assertJsonPath('totalCount', 1)
            ->assertJsonPath('data.0.target', 'users.update');

        // 5. Actualizar política (update) y toggle activo
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->put(route('admin.auditoria.politicas.update', $policy->id), [
                'name' => 'Política Full Usuarios',
                'scope_type' => AuditPolicyScope::Permission->value,
                'permission_slug' => 'users.update',
                'is_active' => '1',
                'is_auditable' => '1',
                'capture_mode' => AuditCaptureMode::FullSanitized->value,
                'sampling_rate' => 50,
                'retention_days' => 730,
            ])
            ->assertRedirect(route('admin.auditoria.politicas.index'));

        $resolvedAfterUpdate = app(AuditPolicyResolver::class)->resolveForPermission('users.update');
        $this->assertSame(AuditCaptureMode::FullSanitized, $resolvedAfterUpdate->captureMode);
        $this->assertSame(730, $resolvedAfterUpdate->retentionDays);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->patchJson(route('admin.auditoria.politicas.toggle', $policy->id))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        // 6. Sandbox de Sanitización en Vivo
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->postJson(route('admin.auditoria.politicas.sandbox'), [
                'capture_mode' => AuditCaptureMode::PayloadFiltered->value,
                'allowlist' => ['nombres', 'correo', 'telefono_movil', 'password'],
                'denylist' => ['password'],
                'masked_fields' => ['correo', 'telefono_movil'],
                'inherit_global_pii' => false,
                'sample_json' => json_encode([
                    'nombres' => 'Ana',
                    'correo' => 'ana.lopez@empresa.mx',
                    'telefono_movil' => '5512345678',
                    'password' => 'secreto123',
                    'omitido' => 'no-allowlist',
                ]),
                'sample_url' => 'https://manuti.local/test?token=xyz&page=1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('sanitized_payload.nombres', 'Ana')
            ->assertJsonPath('sanitized_payload.correo', 'a***@empresa.mx')
            ->assertJsonPath('sanitized_payload.telefono_movil', '****5678')
            ->assertJsonMissingPath('sanitized_payload.password')
            ->assertJsonMissingPath('sanitized_payload.omitido');

        // 7. Eliminar política (destroy)
        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->delete(route('admin.auditoria.politicas.destroy', $policy->id))
            ->assertRedirect(route('admin.auditoria.politicas.index'));

        $this->assertDatabaseMissing('audit_policies', ['id' => $policy->id]);
    }

    #[Test]
    public function gobierno_de_retencion_muestra_vista_previa_y_audita_purga_manual(): void
    {
        $mockRetention = Mockery::mock(AuditRetentionService::class);
        $mockRetention->shouldReceive('globalRetentionDays')->andReturn(1825);
        $mockRetention->shouldReceive('previewPrune')->twice()->andReturn([
            'retention_days' => 1825,
            'fallback_cutoff' => Carbon::parse('2021-12-01 00:00:00', 'UTC'),
            'sql_login_logs_eligible' => 8,
            'mongo_eligible' => 25,
            'mongo_legal_hold_protected' => 3,
        ]);
        $mockRetention->shouldReceive('executePrune')->once()->andReturn([
            'retention_days' => 1825,
            'fallback_cutoff' => Carbon::parse('2021-12-01 00:00:00', 'UTC'),
            'deleted_sql' => 8,
            'deleted_mongo' => 25,
            'mongo_legal_hold_protected' => 3,
        ]);
        $this->app->instance(AuditRetentionService::class, $mockRetention);

        $user = $this->createUserWithPermissions(['audit.retention.manage']);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.auditoria.retencion.index'))
            ->assertOk()
            ->assertSee('Gobierno de Retención y Legal Hold')
            ->assertSee('1825 días');

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->getJson(route('admin.auditoria.retencion.preview'))
            ->assertOk()
            ->assertJsonPath('preview.mongo_eligible', 25)
            ->assertJsonPath('preview.mongo_legal_hold_protected', 3);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->postJson(route('admin.auditoria.retencion.prune'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.deleted_mongo', 25);

        Queue::assertPushed(ProcessAuditLog::class, function (ProcessAuditLog $job): bool {
            return ($job->data['permiso'] ?? null) === 'audit.retention.pruned';
        });
    }

    #[Test]
    public function formulario_de_permisos_muestra_enlace_directo_a_politica_de_captura(): void
    {
        $user = $this->createUserWithPermissions(['permissions.edit', 'audit.policies.manage']);

        $perm = Permission::create([
            'slug' => 'legal.publish',
            'name' => 'Publicar Documento',
            'module' => 'Legal y Compliance',
            'auditable' => true,
        ]);

        $this->actingAs($user)
            ->withoutMiddleware(self::SKIP_SESSION_MIDDLEWARES)
            ->get(route('admin.permissions.edit', $perm->id))
            ->assertOk()
            ->assertSee('Configurar política de captura')
            ->assertSee('permission_slug=legal.publish');
    }
}
