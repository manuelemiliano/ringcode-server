<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class RolePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Definir los permisos del módulo
        $permissions = [
            'roles.view'   => 'Ver listado de Roles',
            'roles.create' => 'Crear nuevos Roles',
            'roles.edit'   => 'Editar Roles y asignar permisos',
            'roles.delete' => 'Eliminar Roles',
            'permissions.view'   => 'Ver listado de Permisos',
            'permissions.create' => 'Crear nuevos Permisos',
            'permissions.edit'   => 'Editar Permisos',
            'permissions.delete' => 'Eliminar Permisos',
        ];

        $ids = [];

        foreach ($permissions as $slug => $name) {
            $perm = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => 'Gestión administrativa de roles',
                    'module' => 'Roles y Permisos',
                    'auditable' => true
                ]
            );
            $ids[] = $perm->id;
        }

        // 2. Asignar al Super Admin
        $rolAdmin = Role::where('name', 'Super Admin')->first();
        if ($rolAdmin) {
            $rolAdmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}
