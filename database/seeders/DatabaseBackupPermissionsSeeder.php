<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseBackupPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'Super Admin'],
            ['description' => 'Acceso total al sistema']
        );

        $permissionDefinitions = [
            'backup.view' => [
                'name' => 'Ver Database Backup',
                'description' => 'Consultar el catálogo y estado de respaldos almacenados en MinIO.',
            ],
            'backup.create' => [
                'name' => 'Crear respaldos',
                'description' => 'Generar respaldos seleccionados o completos de las bases de datos.',
            ],
            'backup.restore' => [
                'name' => 'Restaurar respaldos',
                'description' => 'Restaurar bases de datos desde un respaldo privado de MinIO.',
            ],
            'backup.delete' => [
                'name' => 'Eliminar respaldos',
                'description' => 'Eliminar respaldos y sus archivos privados de MinIO.',
            ],
        ];

        $permissionIds = [];
        foreach ($permissionDefinitions as $slug => $definition) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'module' => 'Sistema y Configuración',
                    'auditable' => true,
                ]
            );

            $permissionIds[] = $permission->id;
        }

        $role->permissions()->syncWithoutDetaching($permissionIds);

        $administrator = Usuario::where('usuario', 'admin')->first() ?? Usuario::find(1);
        if (! $administrator) {
            throw new RuntimeException('No se encontró el usuario administrador (usuario=admin o id=1).');
        }

        $administrator->roles()->syncWithoutDetaching([$role->id]);

        $this->command?->info('Permisos de Database Backup asignados al usuario administrador.');
    }
}
