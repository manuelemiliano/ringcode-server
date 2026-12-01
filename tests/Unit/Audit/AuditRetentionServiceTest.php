<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Models\ConfiguracionSistema;
use App\Models\LoginLog;
use App\Services\Audit\AuditRetentionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\DeleteResult;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditRetentionServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuditRetentionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->service = new AuditRetentionService();
    }

    #[Test]
    public function obtiene_retencion_global_desde_bd_o_config_y_valida_positivos(): void
    {
        config()->set('audit.defaults.retention_days', 900);
        $this->assertSame(900, $this->service->globalRetentionDays());

        ConfiguracionSistema::create([
            'clave' => 'security_log_retention_days',
            'valor' => '180',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);
        Cache::flush();

        $this->assertSame(180, $this->service->globalRetentionDays());
    }

    #[Test]
    public function lanza_invalid_argument_exception_si_dias_de_retencion_es_cero_o_negativo(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'security_log_retention_days',
            'valor' => '0',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);
        Cache::flush();

        $this->expectException(\InvalidArgumentException::class);
        $this->service->previewPrune();
    }

    #[Test]
    public function construye_filtros_mongodb_correctos_para_purga_y_legal_hold(): void
    {
        $now = Carbon::parse('2026-12-01 12:00:00', 'UTC');
        $cutoff = $now->copy()->subDays(365);

        $pruneFilter = $this->service->buildMongoPruneFilter($now->copy(), $cutoff->copy());
        $this->assertSame(['$ne' => true], $pruneFilter['legal_hold']);
        $this->assertCount(2, $pruneFilter['$or']);
        $this->assertInstanceOf(UTCDateTime::class, $pruneFilter['$or'][0]['retencion_hasta']['$lt']);

        $holdFilter = $this->service->buildLegalHoldProtectedFilter($now->copy(), $cutoff->copy());
        $this->assertTrue($holdFilter['legal_hold']);
        $this->assertCount(2, $holdFilter['$or']);
    }

    #[Test]
    public function preview_y_execute_prune_calculan_y_eliminan_correctamente_con_coleccion_mock(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'security_log_retention_days',
            'valor' => '30',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);
        Cache::flush();

        $now = Carbon::parse('2026-12-01 00:00:00', 'UTC');

        $oldLog = new LoginLog([
            'usuario_input' => 'antiguo',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => false,
        ]);
        $oldLog->created_at = $now->copy()->subDays(45);
        $oldLog->save();

        $freshLog = new LoginLog([
            'usuario_input' => 'reciente',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => true,
        ]);
        $freshLog->created_at = $now->copy()->subDays(5);
        $freshLog->save();

        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('countDocuments')->twice()->andReturn(10, 2);

        $preview = $this->service->previewPrune($now->copy(), $collection);
        $this->assertSame(30, $preview['retention_days']);
        $this->assertSame(1, $preview['sql_login_logs_eligible']);
        $this->assertSame(10, $preview['mongo_eligible']);
        $this->assertSame(2, $preview['mongo_legal_hold_protected']);

        $deleteResult = Mockery::mock(DeleteResult::class);
        $deleteResult->shouldReceive('getDeletedCount')->once()->andReturn(10);

        $execCollection = Mockery::mock(Collection::class);
        $execCollection->shouldReceive('countDocuments')->once()->andReturn(2);
        $execCollection->shouldReceive('deleteMany')->once()->andReturn($deleteResult);

        $summary = $this->service->executePrune($now->copy(), $execCollection);
        $this->assertSame(1, $summary['deleted_sql']);
        $this->assertSame(10, $summary['deleted_mongo']);
        $this->assertSame(2, $summary['mongo_legal_hold_protected']);
        $this->assertDatabaseMissing('login_log', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('login_log', ['id' => $freshLog->id]);
    }
}
