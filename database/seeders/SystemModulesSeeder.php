<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class SystemModulesSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Módulo Catálogos
            'catalogos.view'   => 'Ver configuración de Catálogos',
            'catalogos.create' => 'Crear nuevos Catálogos',
            'catalogos.edit'   => 'Editar Catálogos',
            'catalogos.delete' => 'Eliminar Catálogos',
            'catalogos.cache'  => 'Limpiar Caché de Catálogos',

            // Módulo Auditoría (Lo usaremos en el siguiente paso)
            'audit.search'     => 'Búsqueda avanzada en Auditoría',
            'audit.export'     => 'Exportar Logs',
        ];

        $ids = [];
        foreach ($permissions as $slug => $name) {
            $perm = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name, 
                    'module' => 'Sistema y Configuración', 
                    'auditable' => true
                ]
            );
            $ids[] = $perm->id;
        }

        // Asignar al Super Admin
        $rolAdmin = Role::where('name', 'Super Admin')->first();
        
        if ($rolAdmin) {
            $rolAdmin->permissions()->syncWithoutDetaching($ids);
            $this->command->info('Permisos de Sistema asignados al Super Admin.');
        } else {
            $this->command->warn('No se encontró el rol Super Admin.');
        }
    }
}