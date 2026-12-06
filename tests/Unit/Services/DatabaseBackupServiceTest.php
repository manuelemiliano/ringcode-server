<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class DatabaseBackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private DatabaseBackupService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('s3');

        config()->set('database_backups.disk', 's3');
        config()->set('database_backups.prefix', 'database-backups');
        config()->set('database_backups.queue_connection', 'redis');
        config()->set('database_backups.queue', 'default');

        // Aislar MongoDB sin abrir sockets de red
        DB::extend('mongodb', static function (): never {
            throw new RuntimeException('MongoDB deshabilitado en prueba unitaria');
        });
        DB::purge('mongodb');

        $this->service = new DatabaseBackupService();
    }

    #[Test]
    public function resuelve_disco_y_prefijo_con_valores_por_defecto_y_personalizados(): void
    {
        $this->assertSame('s3', $this->service->diskName());
        $this->assertSame('database-backups', $this->service->prefix());

        config()->set('database_backups.disk', '');
        config()->set('database_backups.prefix', '/custom/backups/');

        $this->assertSame('s3', $this->service->diskName());
        $this->assertSame('custom/backups', $this->service->prefix());

        config()->set('database_backups.disk', 'minio_private');
        config()->set('database_backups.prefix', '');

        $this->assertSame('minio_private', $this->service->diskName());
        $this->assertSame('database-backups', $this->service->prefix());
    }

    #[Test]
    public function crea_lee_actualiza_lista_y_elimina_manifiestos_en_almacenamiento(): void
    {
        $idPrimero = '11111111-1111-4111-8111-111111111111';
        $idSegundo = '22222222-2222-4222-8222-222222222222';

        $primero = $this->service->createPendingManifest($idPrimero, ['full' => true], 1);
        $primero['created_at'] = '2026-12-01T10:00:00.000000Z';
        $this->service->updateManifest($primero);

        $segundo = $this->service->createPendingManifest($idSegundo, ['full' => false, 'sql_tables' => ['usuarios']], 2);
        $segundo['created_at'] = '2026-12-02T10:00:00.000000Z';
        $this->service->updateManifest($segundo);

        // Archivo corrupto que debe ser ignorado sin romper el listado
        Storage::disk('s3')->put('database-backups/corrupto/manifest.json', '{invalid-json');
        // Archivo adicional dentro del respaldo para validar borrado completo
        Storage::disk('s3')->put("database-backups/{$idPrimero}/database.sql", '-- dump');

        Storage::disk('s3')->assertExists('database-backups/.keep');
        Storage::disk('s3')->assertExists("database-backups/{$idPrimero}/manifest.json");

        $leido = $this->service->readManifest($idPrimero);
        $this->assertSame($idPrimero, $leido['id']);
        $this->assertSame('DB-11111111', $leido['reference']);
        $this->assertSame(DatabaseBackupService::STATUS_PENDING, $leido['status']);
        $this->assertSame(1, $leido['requested_by']);

        $lista = $this->service->listBackups();
        $this->assertCount(2, $lista);
        $this->assertSame($idSegundo, $lista[0]['id']);
        $this->assertSame($idPrimero, $lista[1]['id']);

        $this->service->deleteBackup($idPrimero);
        Storage::disk('s3')->assertMissing("database-backups/{$idPrimero}/manifest.json");
        Storage::disk('s3')->assertMissing("database-backups/{$idPrimero}/database.sql");
        Storage::disk('s3')->assertExists("database-backups/{$idSegundo}/manifest.json");
    }

    #[Test]
    public function rechaza_identificadores_y_manifiestos_invalidos(): void
    {
        try {
            $this->service->readManifest('../escape');
            $this->fail('Debió lanzar RuntimeException por identificador inválido.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('inválido', $e->getMessage());
        }

        $id = '33333333-3333-4333-8333-333333333333';
        Storage::disk('s3')->put("database-backups/{$id}/manifest.json", json_encode([
            'id' => '44444444-4444-4444-8444-444444444444',
            'status' => DatabaseBackupService::STATUS_PENDING,
        ], JSON_THROW_ON_ERROR));

        try {
            $this->service->readManifest($id);
            $this->fail('Debió lanzar RuntimeException por discrepancia de ID.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Manifiesto de respaldo inválido', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->service->updateManifest(['status' => DatabaseBackupService::STATUS_FAILED]);
    }

    #[Test]
    public function source_catalog_lista_tablas_sql_y_tolera_mongodb_offline(): void
    {
        $catalog = $this->service->sourceCatalog();

        $this->assertIsArray($catalog['sql_tables']);
        $this->assertContains('usuarios', $catalog['sql_tables']);
        $this->assertContains('roles', $catalog['sql_tables']);
        $this->assertSame([], $catalog['mongo_collections']);
    }

    #[Test]
    public function run_create_marca_manifiesto_como_fallido_si_conexion_sql_no_es_mysql_o_mariadb(): void
    {
        $id = '55555555-5555-4555-8555-555555555555';
        $this->service->createPendingManifest($id, [
            'full' => false,
            'sql_tables' => ['usuarios'],
            'mongo_collections' => [],
        ], 1);

        try {
            $this->service->runCreate($id);
            $this->fail('Debió fallar al intentar respaldar una conexión sqlite.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('MySQL/MariaDB', $e->getMessage());
        }

        $manifest = $this->service->readManifest($id);
        $this->assertSame(DatabaseBackupService::STATUS_FAILED, $manifest['status']);
        $this->assertStringContainsString('MySQL/MariaDB', (string) $manifest['error']);
        $this->assertDirectoryDoesNotExist(storage_path('app/backup-temp/'.$id));
    }

    #[Test]
    public function run_restore_rechaza_ejecucion_concurrente_cuando_existe_lock_activo(): void
    {
        $id = '66666666-6666-4666-8666-666666666666';
        $lock = Cache::lock('database-backup:restore:'.$id, 60);
        $this->assertTrue($lock->get());

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Ya existe una restauración en curso');
            $this->service->runRestore($id);
        } finally {
            $lock->release();
        }
    }
}
