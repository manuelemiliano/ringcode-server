<?php

namespace Database\Factories;

use App\Models\Catalogo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Nivel 6: Especificamos que esta factoría es para el modelo Usuario.
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Usuario>
 */
class UsuarioFactory extends Factory
{
    /**
     * El nombre del modelo que esta factoría representa.
     *
     * @var class-string<\App\Models\Usuario>
     */
    protected $model = Usuario::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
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

            'cat_status' => function () {
                $cat = Catalogo::firstOrCreate(
                    ['catalogo' => 'USR_ACTIVO'],
                    ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]
                );

                return $cat->id;
            },
        ];
    }
}