<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class UserPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'users.view'   => 'Ver listado de Usuarios',
            'users.create' => 'Crear nuevos Usuarios',
            'users.edit'   => 'Editar Usuarios y asignar Roles',
            'users.delete' => 'Eliminar/Suspender Usuarios',
        ];

        $ids = [];
        foreach ($permissions as $slug => $name) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'module' => 'Gestión de Usuarios', 'auditable' => true
            ]);
            $ids[] = $perm->id;
        }

        $rolAdmin = Role::where('name', 'Super Admin')->first();
        if ($rolAdmin) {
            $rolAdmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}