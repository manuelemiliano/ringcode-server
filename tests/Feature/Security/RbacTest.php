<?php

namespace Tests\Feature\Security;

use Tests\TestCase;
use App\Models\Usuario;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function un_usuario_sin_permisos_no_puede_ver_usuarios()
    {
        $user = Usuario::factory()->create();

        // Desactivamos los middlewares que no estamos probando aquí
        // para que solo falle si falta el permiso (RBAC)
        $response = $this->actingAs($user)
             ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
             ->get(route('admin.users.index'));

        $response->assertStatus(403);
    }

    #[Test]
    public function un_usuario_con_permiso_puede_ver_usuarios()
    {
        $user = Usuario::factory()->create();
        $rol = Role::create(['name' => 'Admin']);
        $permiso = Permission::create(['slug' => 'users.view', 'name' => 'Ver', 'module' => 'Users']);
        
        $rol->permissions()->attach($permiso);
        $user->roles()->attach($rol);

        $response = $this->actingAs($user)
             ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
             ->get(route('admin.users.index'));

        $response->assertStatus(200);
    }
}