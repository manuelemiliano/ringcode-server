<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class ConfigPermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Crear el permiso
        $perm = Permission::firstOrCreate(
            ['slug' => 'system.config'],
            [
                'name' => 'Configurar Parámetros del Sistema',
                'description' => 'Permite modificar reglas de login, mantenimiento y variables globales.',
                'module' => 'Sistema y Configuración',
                'auditable' => true
            ]
        );

        // Asignar al Super Admin
        $rolAdmin = Role::where('name', 'Super Admin')->first();
        if ($rolAdmin) {
            $rolAdmin->permissions()->syncWithoutDetaching([$perm->id]);
        }
    }
}