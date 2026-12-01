<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditMongoIndexManager;
use ArrayIterator;
use Mockery;
use MongoDB\Collection;
use MongoDB\Model\IndexInfo;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditMongoIndexManagerTest extends TestCase
{
    #[Test]
    public function define_todos_los_indices_requeridos_por_la_fase_1(): void
    {
        $manager = new AuditMongoIndexManager();
        $definitions = $manager->indexDefinitions();

        $this->assertArrayHasKey('idx_audit_correlation_id', $definitions);
        $this->assertSame(['correlation_id' => 1], $definitions['idx_audit_correlation_id']['keys']);

        $this->assertArrayHasKey('idx_audit_accion_permiso_created_at', $definitions);
        $this->assertSame(['accion.permiso' => 1, 'created_at' => -1], $definitions['idx_audit_accion_permiso_created_at']['keys']);

        $this->assertArrayHasKey('idx_audit_accion_modulo_created_at', $definitions);
        $this->assertSame(['accion.modulo' => 1, 'created_at' => -1], $definitions['idx_audit_accion_modulo_created_at']['keys']);

        $this->assertArrayHasKey('idx_audit_retencion_hasta_legal_hold', $definitions);
        $this->assertSame(['retencion_hasta' => 1, 'legal_hold' => 1], $definitions['idx_audit_retencion_hasta_legal_hold']['keys']);

        $this->assertArrayHasKey('idx_audit_created_at_desc', $definitions);
        $this->assertSame(['created_at' => -1], $definitions['idx_audit_created_at_desc']['keys']);
    }

    #[Test]
    public function asegura_todos_los_indices_en_la_coleccion_mongodb(): void
    {
        $manager = new AuditMongoIndexManager();
        $definitions = $manager->indexDefinitions();

        $collection = Mockery::mock(Collection::class);

        foreach ($definitions as $name => $definition) {
            $expectedOptions = array_merge($definition['options'], ['name' => $name]);
            $collection->shouldReceive('createIndex')
                ->once()
                ->with($definition['keys'], $expectedOptions)
                ->andReturn($name);
        }

        $ensured = $manager->ensureIndexes($collection);

        $this->assertSame(array_keys($definitions), $ensured);
    }

    #[Test]
    public function elimina_unicamente_los_indices_administrados_que_existen(): void
    {
        $manager = new AuditMongoIndexManager();

        $indexInfoMock1 = Mockery::mock(IndexInfo::class);
        $indexInfoMock1->shouldReceive('getName')->andReturn('_id_');

        $indexInfoMock2 = Mockery::mock(IndexInfo::class);
        $indexInfoMock2->shouldReceive('getName')->andReturn('idx_audit_correlation_id');

        $indexInfoMock3 = Mockery::mock(IndexInfo::class);
        $indexInfoMock3->shouldReceive('getName')->andReturn('idx_audit_created_at_desc');

        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('listIndexes')
            ->once()
            ->andReturn(new ArrayIterator([$indexInfoMock1, $indexInfoMock2, $indexInfoMock3]));

        $collection->shouldReceive('dropIndex')
            ->once()
            ->with('idx_audit_correlation_id');

        $collection->shouldReceive('dropIndex')
            ->once()
            ->with('idx_audit_created_at_desc');

        $dropped = $manager->dropManagedIndexes($collection);

        $this->assertSame(['idx_audit_correlation_id', 'idx_audit_created_at_desc'], $dropped);
    }

    #[Test]
    public function el_comando_artisan_asegura_indices_usando_el_servicio(): void
    {
        $mock = Mockery::mock(AuditMongoIndexManager::class);
        $mock->shouldReceive('collectionName')->once()->andReturn('audit_logs');
        $mock->shouldReceive('ensureIndexes')->once()->andReturn([
            'idx_audit_correlation_id',
            'idx_audit_created_at_desc',
        ]);

        $this->app->instance(AuditMongoIndexManager::class, $mock);

        $this->artisan('audit:ensure-indexes')
            ->expectsOutputToContain('audit_logs')
            ->expectsOutputToContain('idx_audit_correlation_id')
            ->assertSuccessful();
    }

    #[Test]
    public function expone_nombres_de_coleccion_conexion_e_indices_existentes(): void
    {
        config()->set('audit.mongodb.collection', 'custom_audit_logs');
        config()->set('audit.mongodb.connection', 'custom_mongo');

        $manager = new AuditMongoIndexManager();
        $this->assertSame('custom_audit_logs', $manager->collectionName());
        $this->assertSame('custom_mongo', $manager->connectionName());

        $indexInfo = Mockery::mock(IndexInfo::class);
        $indexInfo->shouldReceive('getName')->andReturn('_id_');

        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('listIndexes')->twice()->andReturn(new ArrayIterator([$indexInfo]));

        $this->assertSame(['_id_'], $manager->existingIndexNames($collection));
        $this->assertSame([], $manager->dropManagedIndexes($collection));
    }
}
