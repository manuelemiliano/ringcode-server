<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use App\Models\Permission;
use App\Services\Audit\AuditDashboardService;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditRetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditDashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function recolecta_resumen_de_salud_degradando_con_gracia_sin_mongo_ni_redis(): void
    {
        // Deshabilitamos configuración de Mongo para aislar la prueba unitaria sin tocar red
        config()->set('audit.mongodb.connection', 'mongodb_unconfigured');
        config()->set('database.connections.mongodb_unconfigured', ['driver' => 'mongodb', 'dsn' => '', 'host' => '']);
        config()->set('audit.integrity.enabled', true);
        config()->set('audit.queue', 'auditoria');

        AuditPolicy::factory()->forPermission('users.create')->create(['is_active' => true]);
        AuditPolicy::factory()->forModule('Usuarios')->create(['is_active' => false]);
        Permission::create(['slug' => 'users.create', 'name' => 'Crear', 'module' => 'Usuarios', 'auditable' => true]);
        Permission::create(['slug' => 'users.view', 'name' => 'Ver', 'module' => 'Usuarios', 'auditable' => false]);

        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('ping')->once()->andReturn('PONG');
        $redisConn->shouldReceive('llen')->once()->with('queues:auditoria')->andReturn(4);
        Redis::shouldReceive('connection')->once()->andReturn($redisConn);

        $fallbackMock = Mockery::mock(AuditFallbackStorage::class);
        $fallbackMock->shouldReceive('isEnabled')->once()->andReturn(true);
        $fallbackMock->shouldReceive('countPending')->once()->andReturn(3);
        $fallbackMock->shouldReceive('directory')->once()->andReturn('/tmp/audit-fallback');

        $retentionMock = Mockery::mock(AuditRetentionService::class);
        $retentionMock->shouldReceive('globalRetentionDays')->once()->andReturn(1825);

        $service = new AuditDashboardService($fallbackMock, $retentionMock);
        $summary = $service->getHealthSummary();

        $this->assertFalse($summary['mongo']['connected']);
        $this->assertSame('Conexión MongoDB no configurada.', $summary['mongo']['error']);

        $this->assertTrue($summary['queue']['redis_connected']);
        $this->assertSame('auditoria', $summary['queue']['queue_name']);
        $this->assertSame(4, $summary['queue']['pending_jobs']);
        $this->assertSame(0, $summary['queue']['failed_jobs']);

        $this->assertSame(2, $summary['policies']['total']);
        $this->assertSame(1, $summary['policies']['active']);
        $this->assertSame(1, $summary['policies']['by_scope'][AuditPolicyScope::Permission->value]);
        $this->assertSame(1, $summary['policies']['by_scope'][AuditPolicyScope::Module->value]);
        $this->assertSame(1, $summary['policies']['auditable_permissions']);

        $this->assertSame(3, $summary['fallback']['pending_count']);
        $this->assertSame(1825, $summary['retention']['global_days']);
        $this->assertSame(AuditIntegrityService::ALGORITHM, $summary['integrity']['algorithm']);
        $this->assertNotEmpty($summary['generated_at']);
    }

    #[Test]
    public function reporta_redis_desconectado_si_falla_el_ping(): void
    {
        config()->set('audit.mongodb.connection', 'mongodb_unconfigured');
        config()->set('database.connections.mongodb_unconfigured', ['driver' => 'mongodb', 'dsn' => '', 'host' => '']);

        Redis::shouldReceive('connection')->once()->andThrow(new \RuntimeException('Redis down'));

        $fallbackMock = Mockery::mock(AuditFallbackStorage::class);
        $fallbackMock->shouldReceive('isEnabled')->andReturn(false);
        $fallbackMock->shouldReceive('countPending')->andReturn(0);
        $fallbackMock->shouldReceive('directory')->andReturn('/tmp/none');

        $retentionMock = Mockery::mock(AuditRetentionService::class);
        $retentionMock->shouldReceive('globalRetentionDays')->andReturn(365);

        $service = new AuditDashboardService($fallbackMock, $retentionMock);
        $summary = $service->getHealthSummary();

        $this->assertFalse($summary['queue']['redis_connected']);
        $this->assertSame(0, $summary['queue']['pending_jobs']);
    }
}
