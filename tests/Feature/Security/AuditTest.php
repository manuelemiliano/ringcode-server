<?php

namespace Tests\Feature\Security;

use Tests\TestCase;
use App\Models\Usuario;
use App\Models\Role;
use App\Models\Permission;
use App\Models\Catalogo;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Cache;
use App\Jobs\ProcessAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Http\Middleware\CheckPasswordExpiration;
use App\Http\Middleware\CheckSystemMaintenance;

class AuditTest extends TestCase
{
    use RefreshDatabase;

#[Test]
    public function acciones_auditables_despachan_un_job_a_la_cola()
    {
        // 1. Limpieza
        Queue::fake();
        Cache::flush();
        // Aseguramos borrar la llave específica por si acaso
        Cache::forget("audit_check_users.create");

        // 2. Setup
        $user = Usuario::factory()->create();
        $rol = Role::create(['name' => 'Admin']);
        
        $permiso = Permission::create([
            'slug' => 'users.create', 
            'name' => 'Crear', 
            'module' => 'Users', 
            'auditable' => true
        ]);
        
        $rol->permissions()->attach($permiso);
        $user->roles()->attach($rol);

        $estatus = Catalogo::create([
            'catalogo' => 'USR_ACTIVO', 
            'etiqueta' => 'Activo', 
            'activo' => 'true',
            'orden' => 1
        ]);

        // 3. Ejecución
        $response = $this->actingAs($user)
             ->withoutMiddleware([
                 CheckActiveSession::class, 
                 CheckPendingDocuments::class,
                 CheckPasswordExpiration::class,
                 CheckSystemMaintenance::class
             ])
             ->post(route('admin.users.store'), [
                'nombres' => 'Juan',
                'apellido_paterno' => 'Perez',
                'usuario' => 'juan.perez',
                'correo' => 'juan@test.com',
                'password' => 'password123',
                'cat_status' => $estatus->id,
                'roles' => [$rol->id]
            ]);

        // 4. DIAGNÓSTICO DE ERRORES
        // Si hay errores de validación, esto hará que el test falle y nos muestre cuáles son
        if ($response->status() === 302) {
            $errors = session('errors');
            if ($errors) {
                // Imprimimos el error en la consola para verlo
                fwrite(STDERR, print_r($errors->all(), TRUE));
            }
        }

        // 5. Aserción
        Queue::assertPushed(ProcessAuditLog::class);
    }
}