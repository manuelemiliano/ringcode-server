<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\CreateDatabaseBackup;
use App\Jobs\RestoreDatabaseBackup;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\DatabaseBackupIntegrityService;
use App\Services\DatabaseBackupService;
use Database\Seeders\DatabaseBackupPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class DatabaseBackupJobsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function create_database_backup_job_configura_cola_y_delega_en_el_servicio(): void
    {
        config()->set('database_backups.queue_connection', 'redis');
        config()->set('database_backups.queue', 'backups');

        $backupId = '11111111-1111-4111-8111-111111111111';
        $job = new CreateDatabaseBackup($backupId);

        $this->assertSame(1, $job->tries);
        $this->assertSame('redis', $job->connection);
        $this->assertSame('backups', $job->queue);

        $service = Mockery::mock(DatabaseBackupService::class);
        $service->shouldReceive('runCreate')->once()->with($backupId);

        $job->handle($service);
    }

    #[Test]
    public function restore_database_backup_job_ejecuta_restauracion_cuando_integridad_pasa(): void
    {
        $backupId = '22222222-2222-4222-8222-222222222222';
        $job = new RestoreDatabaseBackup($backupId);

        $integrity = Mockery::mock(DatabaseBackupIntegrityService::class);
        $integrity->shouldReceive('validate')->once()->with($backupId)->andReturn([
            'status' => DatabaseBackupIntegrityService::STATUS_PASSED,
        ]);

        $service = Mockery::mock(DatabaseBackupService::class);
        $service->shouldReceive('runRestore')->once()->with($backupId);

        $job->handle($service, $integrity);
    }

    #[Test]
    public function restore_database_backup_job_bloquea_cuando_integridad_esta_bloqueada(): void
    {
        $backupId = '33333333-3333-4333-8333-333333333333';
        $job = new RestoreDatabaseBackup($backupId, allowIntegrityWarnings: true);

        $integrity = Mockery::mock(DatabaseBackupIntegrityService::class);
        $integrity->shouldReceive('validate')->once()->with($backupId)->andReturn([
            'status' => DatabaseBackupIntegrityService::STATUS_BLOCKED,
        ]);

        $service = Mockery::mock(DatabaseBackupService::class);
        $service->shouldNotReceive('runRestore');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bloqueada');

        $job->handle($service, $integrity);
    }

    #[Test]
    public function restore_database_backup_job_rechaza_advertencias_si_no_fueron_aceptadas(): void
    {
        $backupId = '44444444-4444-4444-8444-444444444444';
        $job = new RestoreDatabaseBackup($backupId, allowIntegrityWarnings: false);

        $integrity = Mockery::mock(DatabaseBackupIntegrityService::class);
        $integrity->shouldReceive('validate')->once()->with($backupId)->andReturn([
            'status' => DatabaseBackupIntegrityService::STATUS_WARNING,
        ]);

        $service = Mockery::mock(DatabaseBackupService::class);
        $service->shouldNotReceive('runRestore');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('advertencias de integridad');

        $job->handle($service, $integrity);
    }

    #[Test]
    public function restore_database_backup_job_permite_restaurar_con_advertencias_aceptadas(): void
    {
        $backupId = '55555555-5555-4555-8555-555555555555';
        $job = new RestoreDatabaseBackup($backupId, allowIntegrityWarnings: true);

        $integrity = Mockery::mock(DatabaseBackupIntegrityService::class);
        $integrity->shouldReceive('validate')->once()->with($backupId)->andReturn([
            'status' => DatabaseBackupIntegrityService::STATUS_WARNING,
        ]);

        $service = Mockery::mock(DatabaseBackupService::class);
        $service->shouldReceive('runRestore')->once()->with($backupId);

        $job->handle($service, $integrity);
    }

    #[Test]
    public function seeder_de_permisos_de_respaldo_es_idempotente_y_asigna_los_cuatro_permisos_al_admin(): void
    {
        $admin = Usuario::factory()->create(['usuario' => 'admin']);

        $seeder = new DatabaseBackupPermissionsSeeder();
        $seeder->run();
        $seeder->run();

        $slugs = Permission::query()
            ->where('slug', 'like', 'backup.%')
            ->orderBy('slug')
            ->pluck('slug')
            ->all();

        $this->assertSame([
            'backup.create',
            'backup.delete',
            'backup.restore',
            'backup.view',
        ], $slugs);

        $role = Role::where('name', 'Super Admin')->first();
        $this->assertNotNull($role);
        $this->assertTrue($admin->fresh()->roles()->whereKey($role->id)->exists());
        $this->assertSame(4, $role->permissions()->where('slug', 'like', 'backup.%')->count());
    }
}
