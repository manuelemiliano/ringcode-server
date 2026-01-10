<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;

class UsuarioAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Usamos updateOrCreate para evitar errores si el usuario ya existe
        Usuario::updateOrCreate(
            ['usuario' => 'admin'], // Condición de búsqueda
            [
                'nombres' => 'Administrador',
                'apellido_paterno' => 'Sistema',
                'correo' => 'admin@email.com',
                'password' => Hash::make('090180452'),
                'cat_status' =>  6,
            ]
        );

        $this->command->info('Usuario administrador creado o actualizado con éxito.');
    }
}
