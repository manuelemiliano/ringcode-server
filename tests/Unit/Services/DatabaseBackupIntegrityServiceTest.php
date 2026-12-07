<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DatabaseBackupIntegrityService;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class DatabaseBackupIntegrityServiceTest extends TestCase
{
    use RefreshDatabase;

    private DatabaseBackupService $backups;
    private DatabaseBackupIntegrityService $integrity;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        config()->set('database_backups.disk', 's3');
        config()->set('database_backups.prefix', 'database-backups');
        config()->set('database_backups.integrity.temporary_database.enabled', false);
        config()->set('database_backups.integrity.temporary_database.prefix', 'backup_preflight_');
        config()->set('database_backups.integrity.mongodb_relations', []);

        // Aislar MongoDB sin abrir sockets de red
        DB::extend('mongodb', static function (): never {
            throw new RuntimeException('MongoDB deshabilitado en prueba unitaria');
        });
        DB::purge('mongodb');

        $this->backups = new DatabaseBackupService();
        $this->integrity = new DatabaseBackupIntegrityService($this->backups);
    }

    #[Test]
    public function valida_respaldo_completo_como_passed_y_persiste_resultado_en_manifiesto(): void
    {
        $id = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $manifest = $this->backups->createPendingManifest($id, ['full' => true], 1);
        $manifest['status'] = DatabaseBackupService::STATUS_SUCCEEDED;
        $manifest['components'] = [
            [
                'type' => 'sql',
                'path' => "database-backups/{$id}/database.sql",
                'tables' => ['usuarios', 'roles'],
            ],
        ];
        $this->backups->updateManifest($manifest);

        $result = $this->integrity->validate($id);

        $this->assertSame(DatabaseBackupIntegrityService::STATUS_PASSED, $result['status']);
        $this->assertTrue($result['can_restore']);
        $this->assertFalse($result['requires_confirmation']);
        $this->assertTrue($result['is_full_backup']);
        $this->assertSame(['roles', 'usuarios'], $result['selected_sql_tables']);
        $this->assertSame('skipped', $result['deep_check']['status']);
        $this->assertSame(0, $result['summary']['critical']);
        $this->assertSame(0, $result['summary']['warnings']);
        $this->assertNotEmpty($result['notes']);

        $actualizado = $this->backups->readManifest($id);
        $this->assertSame(DatabaseBackupIntegrityService::STATUS_PASSED, $actualizado['integrity_check']['status']);
    }

    #[Test]
    public function retorna_warning_cuando_hay_relaciones_mongodb_y_no_se_puede_consultar_catalogo(): void
    {
        config()->set('database_backups.integrity.mongodb_relations', [
            [
                'from_collection' => 'orders',
                'from_field' => 'customer_id',
                'to_collection' => 'customers',
                'to_field' => '_id',
            ],
        ]);

        $id = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $manifest = $this->backups->createPendingManifest($id, [
            'full' => false,
            'sql_tables' => [],
            'mongo_collections' => ['orders'],
        ], 1);
        $manifest['status'] = DatabaseBackupService::STATUS_SUCCEEDED;
        $this->backups->updateManifest($manifest);

        $result = $this->integrity->validate($id);

        $this->assertSame(DatabaseBackupIntegrityService::STATUS_WARNING, $result['status']);
        $this->assertTrue($result['can_restore']);
        $this->assertTrue($result['requires_confirmation']);
        $this->assertSame(0, $result['summary']['critical']);
        $this->assertSame(1, $result['summary']['warnings']);
        $this->assertSame('mongodb_relation_catalog', $result['dependencies'][0]['type']);
    }

    #[Test]
    public function bloquea_restauracion_si_importacion_temporal_profunda_falla_al_leer_dump(): void
    {
        config()->set('database_backups.integrity.temporary_database.enabled', true);

        $id = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $manifest = $this->backups->createPendingManifest($id, ['full' => true], 1);
        $manifest['status'] = DatabaseBackupService::STATUS_SUCCEEDED;
        $manifest['components'] = [
            [
                'type' => 'sql',
                'path' => "database-backups/{$id}/inexistente.sql",
                'tables' => ['usuarios'],
            ],
        ];
        $this->backups->updateManifest($manifest);

        $result = $this->integrity->validate($id);

        $this->assertSame(DatabaseBackupIntegrityService::STATUS_BLOCKED, $result['status']);
        $this->assertFalse($result['can_restore']);
        $this->assertSame(DatabaseBackupIntegrityService::STATUS_FAILED, $result['deep_check']['status']);
        $this->assertSame(1, $result['summary']['critical']);
        $this->assertSame('temporary_sql_import', $result['dependencies'][0]['type']);
        $this->assertDirectoryDoesNotExist(storage_path('app/backup-temp/preflight-'.$id));
    }

    #[Test]
    public function omite_importacion_temporal_si_respaldo_no_tiene_componente_sql(): void
    {
        config()->set('database_backups.integrity.temporary_database.enabled', true);

        $id = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $manifest = $this->backups->createPendingManifest($id, [
            'full' => false,
            'sql_tables' => [],
            'mongo_collections' => ['audit_logs'],
        ], 1);
        $manifest['status'] = DatabaseBackupService::STATUS_SUCCEEDED;
        $manifest['components'] = [
            [
                'type' => 'mongo',
                'path' => "database-backups/{$id}/mongo-audit_logs.archive.gz",
                'collection' => 'audit_logs',
            ],
        ];
        $this->backups->updateManifest($manifest);

        $result = $this->integrity->validate($id);

        $this->assertSame(DatabaseBackupIntegrityService::STATUS_PASSED, $result['status']);
        $this->assertSame('skipped', $result['deep_check']['status']);
        $this->assertStringContainsString('no contiene un componente SQL', $result['deep_check']['message']);
    }

    #[Test]
    public function genera_recomendaciones_y_sanitiza_nombre_de_base_temporal(): void
    {
        $buildRecommendations = new ReflectionMethod($this->integrity, 'buildRecommendations');
        $recommendations = $buildRecommendations->invoke($this->integrity, [
            [
                'severity' => 'critical',
                'parent_table' => 'usuarios',
                'child_table' => 'direcciones',
            ],
            [
                'severity' => 'warning',
                'parent_table' => 'roles',
                'child_table' => 'role_user',
            ],
            [
                'severity' => 'info',
                'parent_table' => 'permissions',
                'child_table' => 'permission_role',
            ],
            [
                'severity' => 'critical',
                'message' => 'Error personalizado de preflight.',
            ],
        ]);

        $this->assertCount(3, $recommendations);
        $this->assertStringContainsString('Incluye la tabla usuarios antes de restaurar direcciones', $recommendations[0]);
        $this->assertStringContainsString('Verifica que la tabla destino roles tenga los datos compatibles con role_user', $recommendations[1]);
        $this->assertSame('Error personalizado de preflight.', $recommendations[2]);

        config()->set('database_backups.integrity.temporary_database.prefix', 'preflight-db!#');
        $tempNameMethod = new ReflectionMethod($this->integrity, 'temporaryDatabaseName');
        $tempName = $tempNameMethod->invoke($this->integrity, '12345678-1234-4123-8123-1234567890abcdef-extra-long-identifier');

        $this->assertLessThanOrEqual(60, strlen($tempName));
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_]+\z/', $tempName);
    }
}
