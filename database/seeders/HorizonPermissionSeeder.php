<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class HorizonPermissionSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Crear el permiso
        $permiso = Permission::firstOrCreate(
            ['slug' => 'horizon.view'],
            [
                'name' => 'Acceder a Laravel Horizon',
                'description' => 'Permite visualizar el panel de monitoreo de colas y trabajos.',
                'module' => 'Sistema y Configuración',
                'auditable' => true
            ]
        );

        // 2. Asignar al Super Admin
        $rolAdmin = Role::where('name', 'Super Admin')->first();
        if ($rolAdmin) {
            $rolAdmin->permissions()->syncWithoutDetaching([$permiso->id]);
        }
    }
}