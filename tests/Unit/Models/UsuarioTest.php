<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\Usuario;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class UsuarioTest extends TestCase
{
    use RefreshDatabase; // Borra y crea la BD en cada test

    #[Test]
    public function it_can_check_if_user_has_permission_through_roles()
    {
        // 1. Crear un Usuario
        $user = Usuario::factory()->create();

        // 2. Crear un Permiso y un Rol
        $permiso = Permission::create(['slug' => 'test.permission', 'name' => 'Test', 'module' => 'Test']);
        $rol = Role::create(['name' => 'Tester']);

        // 3. Asignar Permiso al Rol y Rol al Usuario
        $rol->permissions()->attach($permiso);
        $user->roles()->attach($rol);

        // 4. Aserción: El usuario DEBE tener el permiso
        $this->assertTrue($user->hasPermission('test.permission'));
        
        // 5. Aserción: El usuario NO debe tener un permiso falso
        $this->assertFalse($user->hasPermission('fake.permission'));
    }
}