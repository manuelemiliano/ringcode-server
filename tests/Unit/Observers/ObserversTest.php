<?php

declare(strict_types=1);

namespace Tests\Unit\Observers;

use App\Models\AuditPolicy;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Observers\AuditPolicyObserver;
use App\Observers\ConfiguracionSistemaObserver;
use App\Observers\PermissionObserver;
use App\Services\Audit\AuditPolicyResolver;
use Illuminate\Support\Facades\Cache;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ObserversTest extends TestCase
{
    #[Test]
    public function audit_policy_observer_invalida_cache_en_saved_y_deleted(): void
    {
        $resolver = Mockery::mock(AuditPolicyResolver::class);
        $resolver->shouldReceive('flushCache')->twice();

        $observer = new AuditPolicyObserver($resolver);
        $policy = new AuditPolicy(['name' => 'Test']);

        $observer->saved($policy);
        $observer->deleted($policy);
    }

    #[Test]
    public function configuracion_sistema_observer_limpia_claves_y_solo_flushea_auditoria_en_claves_relevantes(): void
    {
        Cache::put('sys_config_app_title', 'A', 60);
        Cache::put('global_site_config', ['app_title' => 'A'], 60);
        Cache::put('sys_config_security_pii_fields', '["celular"]', 60);
        Cache::put('sys_config_audit_enabled', 'true', 60);

        $resolver = Mockery::mock(AuditPolicyResolver::class);
        // Solo debe llamarse para security_pii_fields y audit_enabled, NO para app_title
        $resolver->shouldReceive('flushCache')->twice();

        $observer = new ConfiguracionSistemaObserver($resolver);

        $regular = new ConfiguracionSistema(['clave' => 'app_title', 'valor' => 'Nuevo']);
        $observer->saved($regular);
        $this->assertFalse(Cache::has('sys_config_app_title'));
        $this->assertFalse(Cache::has('global_site_config'));

        $pii = new ConfiguracionSistema(['clave' => 'security_pii_fields', 'valor' => '[]']);
        $observer->saved($pii);
        $this->assertFalse(Cache::has('sys_config_security_pii_fields'));

        $auditFlag = new ConfiguracionSistema(['clave' => 'audit_enabled', 'valor' => 'false']);
        $observer->deleted($auditFlag);
        $this->assertFalse(Cache::has('sys_config_audit_enabled'));
    }

    #[Test]
    public function permission_observer_invalida_slug_actual_original_y_cache_de_politicas(): void
    {
        Cache::put('audit_check_users.old', ['auditable' => true], 60);
        Cache::put('audit_check_users.new', ['auditable' => true], 60);

        $resolver = Mockery::mock(AuditPolicyResolver::class);
        $resolver->shouldReceive('flushCache')->twice();

        $observer = new PermissionObserver($resolver);

        $perm = new Permission();
        $perm->setRawAttributes(['slug' => 'users.old'], true);
        $perm->slug = 'users.new';

        $observer->saved($perm);
        $this->assertFalse(Cache::has('audit_check_users.old'));
        $this->assertFalse(Cache::has('audit_check_users.new'));

        Cache::put('audit_check_users.new', ['auditable' => true], 60);
        $observer->deleted($perm);
        $this->assertFalse(Cache::has('audit_check_users.new'));
    }
}
