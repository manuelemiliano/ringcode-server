<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class LegalPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'legal.view'   => 'Ver documentos legales',
            'legal.create' => 'Crear/Redactar documentos',
            'legal.edit'   => 'Editar documentos y versiones',
            'legal.delete' => 'Eliminar documentos',
            'legal.publish'=> 'Publicar versiones (Hacer vigente)',
        ];

        $ids = [];
        foreach ($permissions as $slug => $name) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'module' => 'Legal y Compliance', 'auditable' => true
            ]);
            $ids[] = $perm->id;
        }

        $rolAdmin = Role::where('name', 'Super Admin')->first();
        if ($rolAdmin) $rolAdmin->permissions()->syncWithoutDetaching($ids);
    }
}