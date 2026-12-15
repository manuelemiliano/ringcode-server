<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Database\Seeders\AclFullPermissionsSeeder;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirmaElectronicaPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_de_permisos_es_idempotente_y_registra_modulo_firma_electronica(): void
    {
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
        $this->seed(FirmaElectronicaPermissionsSeeder::class);

        $expectedSlugs = array_keys(FirmaElectronicaPermissionsSeeder::definitions());
        $this->assertCount(9, $expectedSlugs);

        $permissions = Permission::query()
            ->where('module', 'Firma Electrónica')
            ->get();

        $this->assertCount(9, $permissions);

        foreach ($expectedSlugs as $slug) {
            $perm = $permissions->firstWhere('slug', $slug);
            $this->assertInstanceOf(Permission::class, $perm);
            $this->assertTrue((bool) $perm->auditable);
        }

        $superAdmin = Role::query()->where('name', 'Super Admin')->firstOrFail();
        foreach ($permissions as $permission) {
            $this->assertTrue($superAdmin->permissions()->where('permissions.id', $permission->id)->exists());
        }
    }

    public function test_acl_full_permissions_seeder_incluye_permisos_de_firma_electronica(): void
    {
        $this->seed(AclFullPermissionsSeeder::class);

        $expectedSlugs = array_keys(FirmaElectronicaPermissionsSeeder::definitions());
        foreach ($expectedSlugs as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'module' => 'Firma Electrónica',
                'auditable' => true,
            ]);
        }
    }

    public function test_usuario_verifica_permiso_de_firma_electronica(): void
    {
        $this->seed(FirmaElectronicaPermissionsSeeder::class);

        $usuario = Usuario::factory()->create();
        $this->assertFalse($usuario->tienePermisoFirma('firma_electronica.sign'));

        $permiso = Permission::query()->where('slug', 'firma_electronica.sign')->firstOrFail();
        $rol = Role::query()->create([
            'name' => 'Firmante Test',
            'description' => 'Rol de prueba para firma',
        ]);
        $rol->permissions()->attach($permiso->id);
        $usuario->roles()->attach($rol->id);

        $usuario->refresh();
        $this->assertTrue($usuario->tienePermisoFirma('firma_electronica.sign'));
        $this->assertFalse($usuario->tienePermisoFirma('firma_electronica.config.edit'));
    }
}
