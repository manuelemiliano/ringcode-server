<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Services\Audit\AuditPolicyResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditPolicyResolverTest extends TestCase
{
    use RefreshDatabase;

    private AuditPolicyResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->resolver = app(AuditPolicyResolver::class);
    }

    #[Test]
    public function resuelve_politica_global_desde_configuracion_sistema_cuando_no_existen_reglas(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'audit_default_capture_mode',
            'valor' => AuditCaptureMode::MetadataOnly->value,
            'tipo_dato' => 'string',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        ConfiguracionSistema::create([
            'clave' => 'security_pii_fields',
            'valor' => json_encode(['celular', 'rfc'], JSON_THROW_ON_ERROR),
            'tipo_dato' => 'array',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        ConfiguracionSistema::create([
            'clave' => 'security_log_retention_days',
            'valor' => '730',
            'tipo_dato' => 'number',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        ConfiguracionSistema::create([
            'clave' => 'audit_default_sampling_rate',
            'valor' => '50',
            'tipo_dato' => 'number',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        $resolved = $this->resolver->resolveForPermission('users.view');

        $this->assertNull($resolved->policyId);
        $this->assertSame('global_config', $resolved->source);
        $this->assertTrue($resolved->auditable);
        $this->assertSame(AuditCaptureMode::MetadataOnly, $resolved->captureMode);
        $this->assertFalse($resolved->requiresDiff());
        $this->assertFalse($resolved->capturesPayload());
        $this->assertSame(['celular', 'rfc'], $resolved->maskedFields);
        $this->assertSame(730, $resolved->retentionDays);
        $this->assertSame(50, $resolved->samplingRate);
    }

    #[Test]
    public function aplica_jerarquia_determinista_evento_sobre_permiso_sobre_modulo_sobre_global(): void
    {
        Permission::create([
            'slug' => 'users.update',
            'name' => 'Actualizar Usuarios',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);

        $globalPolicy = AuditPolicy::factory()
            ->globalScope()
            ->captureMode(AuditCaptureMode::MetadataOnly)
            ->create(['name' => 'Global BD']);

        $modulePolicy = AuditPolicy::factory()
            ->forModule('Gestión de Usuarios')
            ->captureMode(AuditCaptureMode::PayloadFiltered)
            ->create(['name' => 'Módulo Usuarios', 'retention_days' => 365]);

        $permissionPolicy = AuditPolicy::factory()
            ->forPermission('users.update')
            ->captureMode(AuditCaptureMode::DiffAntesDespues)
            ->create(['name' => 'Permiso Update', 'retention_days' => 1095]);

        $eventPolicy = AuditPolicy::factory()
            ->forEvent('auditar:cambio_critico')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create(['name' => 'Evento Crítico', 'retention_days' => 3650, 'legal_hold_default' => true]);

        // 1. Evento gana incluso si se proveen permiso y módulo
        $fromEvent = $this->resolver->resolve(
            permissionSlug: 'users.update',
            module: 'Gestión de Usuarios',
            eventKey: 'auditar:cambio_critico',
        );
        $this->assertSame($eventPolicy->id, $fromEvent->policyId);
        $this->assertSame(AuditPolicyScope::Event->value, $fromEvent->source);
        $this->assertSame(AuditCaptureMode::FullSanitized, $fromEvent->captureMode);
        $this->assertTrue($fromEvent->legalHoldDefault);
        $this->assertTrue($fromEvent->requiresDiff());
        $this->assertTrue($fromEvent->capturesPayload());

        // 2. Permiso gana sobre módulo y global
        $fromPermission = $this->resolver->resolveForPermission('users.update');
        $this->assertSame($permissionPolicy->id, $fromPermission->policyId);
        $this->assertSame(AuditPolicyScope::Permission->value, $fromPermission->source);
        $this->assertSame(AuditCaptureMode::DiffAntesDespues, $fromPermission->captureMode);
        $this->assertSame(1095, $fromPermission->retentionDays);

        // 3. Módulo aplica por inferencia desde permissions.module para otro permiso del mismo módulo
        Permission::create([
            'slug' => 'users.delete',
            'name' => 'Eliminar Usuarios',
            'module' => 'Gestión de Usuarios',
            'auditable' => true,
        ]);
        $fromModule = $this->resolver->resolveForPermission('users.delete');
        $this->assertSame($modulePolicy->id, $fromModule->policyId);
        $this->assertSame(AuditPolicyScope::Module->value, $fromModule->source);
        $this->assertSame('Gestión de Usuarios', $fromModule->module);
        $this->assertSame(365, $fromModule->retentionDays);

        // 4. Global en BD aplica cuando no hay coincidencia de permiso ni módulo
        $fromGlobal = $this->resolver->resolveForPermission('catalogos.view');
        $this->assertSame($globalPolicy->id, $fromGlobal->policyId);
        $this->assertSame('global_policy', $fromGlobal->source);
        $this->assertSame(AuditCaptureMode::MetadataOnly, $fromGlobal->captureMode);
    }

    #[Test]
    public function ignora_politicas_inactivas_y_cae_al_siguiente_nivel(): void
    {
        Permission::create([
            'slug' => 'legal.publish',
            'name' => 'Publicar Documento',
            'module' => 'Legal y Compliance',
            'auditable' => true,
        ]);

        AuditPolicy::factory()
            ->forPermission('legal.publish')
            ->inactive()
            ->captureMode(AuditCaptureMode::MetadataOnly)
            ->create();

        $modulePolicy = AuditPolicy::factory()
            ->forModule('Legal y Compliance')
            ->captureMode(AuditCaptureMode::DiffAntesDespues)
            ->create();

        $resolved = $this->resolver->resolveForPermission('legal.publish');

        $this->assertSame($modulePolicy->id, $resolved->policyId);
        $this->assertSame(AuditPolicyScope::Module->value, $resolved->source);
        $this->assertSame(AuditCaptureMode::DiffAntesDespues, $resolved->captureMode);
    }

    #[Test]
    public function fusiona_campos_pii_globales_segun_inherit_global_pii(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'security_pii_fields',
            'valor' => json_encode(['celular', 'correo_alternativo'], JSON_THROW_ON_ERROR),
            'tipo_dato' => 'array',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        AuditPolicy::factory()
            ->forPermission('users.edit')
            ->create([
                'masked_fields' => ['curp', 'celular'],
                'inherit_global_pii' => true,
            ]);

        AuditPolicy::factory()
            ->forPermission('users.export')
            ->create([
                'masked_fields' => ['curp'],
                'inherit_global_pii' => false,
            ]);

        $inherited = $this->resolver->resolveForPermission('users.edit');
        $this->assertSame(['celular', 'correo_alternativo', 'curp'], $inherited->maskedFields);

        $isolated = $this->resolver->resolveForPermission('users.export');
        $this->assertSame(['curp'], $isolated->maskedFields);
    }

    #[Test]
    public function cachea_la_resolucion_con_tags_e_invalida_automaticamente_al_guardar_cambios(): void
    {
        $policy = AuditPolicy::factory()
            ->forPermission('users.create')
            ->captureMode(AuditCaptureMode::PayloadFiltered)
            ->create(['retention_days' => 180]);

        // Primera resolución: consulta BD y llena caché
        $first = $this->resolver->resolveForPermission('users.create');
        $this->assertSame(AuditCaptureMode::PayloadFiltered, $first->captureMode);
        $this->assertSame(180, $first->retentionDays);

        // Segunda resolución: debe provenir de caché sin ejecutar queries SQL
        DB::flushQueryLog();
        DB::enableQueryLog();
        $second = $this->resolver->resolveForPermission('users.create');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
        $this->assertSame($first->policyId, $second->policyId);

        // Actualizar política: el Observer debe disparar flush sobre Cache::tags(['audit_policies'])
        $policy->update([
            'capture_mode' => AuditCaptureMode::DiffAntesDespues,
            'retention_days' => 900,
        ]);

        $afterUpdate = $this->resolver->resolveForPermission('users.create');
        $this->assertSame(AuditCaptureMode::DiffAntesDespues, $afterUpdate->captureMode);
        $this->assertSame(900, $afterUpdate->retentionDays);

        // Eliminar política: el Observer debe invalidar nuevamente y caer a global_config
        $policy->delete();

        $afterDelete = $this->resolver->resolveForPermission('users.create');
        $this->assertNull($afterDelete->policyId);
        $this->assertSame('global_config', $afterDelete->source);
    }

    #[Test]
    public function invalida_cache_al_actualizar_configuracion_sistema_o_modulo_de_permiso(): void
    {
        $config = ConfiguracionSistema::create([
            'clave' => 'audit_default_capture_mode',
            'valor' => AuditCaptureMode::PayloadFiltered->value,
            'tipo_dato' => 'string',
            'categoria' => 'Cumplimiento Normativo',
        ]);

        $before = $this->resolver->resolveGlobal();
        $this->assertSame(AuditCaptureMode::PayloadFiltered, $before->captureMode);

        $config->update(['valor' => AuditCaptureMode::MetadataOnly->value]);

        $after = $this->resolver->resolveGlobal();
        $this->assertSame(AuditCaptureMode::MetadataOnly, $after->captureMode);

        // Cambio de módulo en Permission también invalida la resolución cacheada
        $permission = Permission::create([
            'slug' => 'sso.sync',
            'name' => 'Sincronizar SSO',
            'module' => 'General',
            'auditable' => true,
        ]);

        $ssoPolicy = AuditPolicy::factory()
            ->forModule('SSO')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create();

        $beforeMove = $this->resolver->resolveForPermission('sso.sync');
        $this->assertSame('global_config', $beforeMove->source);

        $permission->update(['module' => 'SSO']);

        $afterMove = $this->resolver->resolveForPermission('sso.sync');
        $this->assertSame($ssoPolicy->id, $afterMove->policyId);
        $this->assertSame(AuditPolicyScope::Module->value, $afterMove->source);
    }

    #[Test]
    public function genera_metadatos_bson_estandar_de_politica_aplicada(): void
    {
        $policy = AuditPolicy::factory()
            ->forPermission('users.update')
            ->captureMode(AuditCaptureMode::DiffAntesDespues)
            ->create();

        $resolved = $this->resolver->resolveForPermission('users.update');
        $bsonMeta = $resolved->toBsonPolicyMetadata(['correo', 'telefono_movil', 'correo']);

        $this->assertSame([
            'policy_id' => $policy->id,
            'fuente' => 'permission',
            'modo_captura' => 'diff_antes_despues',
            'campos_redactados' => ['correo', 'telefono_movil'],
        ], $bsonMeta);
    }

    #[Test]
    public function impide_duplicar_politicas_para_el_mismo_permiso_y_permite_multiples_nulos(): void
    {
        AuditPolicy::factory()->forModule('Usuarios')->create();
        AuditPolicy::factory()->forModule('SSO')->create();

        AuditPolicy::factory()->forPermission('roles.update')->create();

        $this->expectException(QueryException::class);
        AuditPolicy::factory()->forPermission('roles.update')->create();
    }
}
