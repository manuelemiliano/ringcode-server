<?php

namespace Database\Factories;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UsuarioFactory extends Factory
{
    /**
     * El nombre del modelo correspondiente al Factory.
     */
    protected $model = Usuario::class;

    /**
     * Define el estado predeterminado del modelo.
     */
    public function definition(): array
    {
        return [
            'usuario'          => fake()->unique()->userName(),
            'nombres'          => fake()->firstName(),
            'apellido_paterno' => fake()->lastName(),
            'correo'           => fake()->unique()->safeEmail(),
            'password'         => Hash::make('password123'), // Contraseña genérica para pruebas
            'cat_status'       => 6, // Usamos el estatus 6 que tienes en tu seeder
            'created_at'       => now(),
            'updated_at'       => now(),
        ];
    }
}