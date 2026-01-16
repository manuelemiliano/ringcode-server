<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Usuario;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CatalogoSeeder::class,
            UsuarioAdminSeeder::class,
            AclFullPermissionsSeeder::class,
            SystemConfigSeeder::class,
            TimezoneSeeder::class,
            // Generamos 100 usuarios adicionales aleatorios
            //Usuario::factory(100)->create(),
            //php artisan tinker
            //>>> \App\Models\Usuario::factory(100)->create();
        ]);
    }
}
