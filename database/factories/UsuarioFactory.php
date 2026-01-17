<?php

namespace Database\Factories;

use App\Models\Usuario;
use App\Models\Catalogo; // <--- Importar
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        return [
            'nombres' => $this->faker->firstName(),
            'apellido_paterno' => $this->faker->lastName(),
            'apellido_materno' => $this->faker->lastName(),
            'usuario' => $this->faker->unique()->userName(),
            'correo' => $this->faker->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'remember_token' => Str::random(10),
            
            // CORRECCIÓN: Crear o buscar el catálogo dinámicamente
            'cat_status' => function () {
                // Buscamos si ya existe un estatus activo, si no, lo creamos
                // Esto asegura que la llave foránea siempre sea válida en tests
                $cat = Catalogo::firstOrCreate(
                    ['catalogo' => 'USR_ACTIVO'],
                    ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]
                );
                return $cat->id;
            },
        ];
    }
}