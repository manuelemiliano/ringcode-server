<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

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
            AdminPermissionsSeeder::class,
            SystemConfigSeeder::class,
            TimezoneSeeder::class,
            RolePermissionsSeeder::class,
            UserPermissionsSeeder::class,
            HorizonPermissionSeeder::class,
            SystemModulesSeeder::class,
            ConfigPermissionSeeder::class,
            LegalCatalogsSeeder::class,
            LegalPermissionsSeeder::class,
        ]);
    }
}
