<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Resources;

use App\Http\Resources\Api\CatalogoResource;
use App\Http\Resources\ConfiguracionUsuarioResource;
use App\Http\Resources\UsuarioResource;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResourcesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function catalogo_resource_transforma_campos_api(): void
    {
        $resource = new CatalogoResource(['id' => 5, 'etiqueta' => 'Activo', 'valor' => 'ACT']);
        $this->assertSame([
            'id_interno' => 5,
            'texto' => 'Activo',
            'codigo_extra' => 'ACT',
        ], $resource->toArray(Request::create('/')));

        $withoutVal = new CatalogoResource(['id' => 6, 'etiqueta' => 'Sin valor']);
        $this->assertNull($withoutVal->toArray(Request::create('/'))['codigo_extra']);
    }

    #[Test]
    public function configuracion_usuario_resource_descifra_pii_y_maneja_corruptos(): void
    {
        $activo = Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        ConfiguracionSistema::create([
            'clave' => 'security_pii_fields',
            'valor' => json_encode(['celular'], JSON_THROW_ON_ERROR),
            'tipo_dato' => 'array',
            'categoria' => 'Seguridad',
        ]);
        Cache::flush();

        $user = Usuario::factory()->create();

        $plain = ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'tema',
            'valor' => 'oscuro',
            'cat_status' => $activo->id,
        ])->load('estatus');

        $plainArr = (new ConfiguracionUsuarioResource($plain))->resolve(Request::create('/'));
        $this->assertSame('oscuro', $plainArr['valor']);
        $this->assertSame($activo->id, $plainArr['estatus']['id']);

        $encrypted = ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'celular',
            'valor' => Crypt::encryptString('5599887766'),
            'cat_status' => $activo->id,
        ]);

        $encArr = (new ConfiguracionUsuarioResource($encrypted))->resolve(Request::create('/'));
        $this->assertSame('5599887766', $encArr['valor']);

        // Valor corrupto en clave PII devuelve null en lugar de excepción
        $corrupt = ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'celular',
            'valor' => 'texto-invalido',
            'cat_status' => $activo->id,
        ]);
        $corruptArr = (new ConfiguracionUsuarioResource($corrupt))->resolve(Request::create('/'));
        $this->assertNull($corruptArr['valor']);
    }

    #[Test]
    public function usuario_resource_resuelve_relaciones_filtra_configuraciones_activas_y_envuelve_to_response(): void
    {
        $activo = Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $historico = Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);

        $user = Usuario::factory()->create([
            'nombres' => 'Sofía',
            'apellido_paterno' => 'Gómez',
            'apellido_materno' => 'Ruiz',
        ]);

        $role = Role::create(['name' => 'Supervisor']);
        $perm = Permission::create(['slug' => 'users.view', 'name' => 'Ver', 'module' => 'Usuarios']);
        $role->permissions()->attach($perm);
        $user->roles()->attach($role);

        ConfiguracionUsuario::create(['usuario_id' => $user->id, 'clave' => 'tema', 'valor' => 'oscuro', 'cat_status' => $activo->id]);
        ConfiguracionUsuario::create(['usuario_id' => $user->id, 'clave' => 'tema', 'valor' => 'claro', 'cat_status' => $historico->id]);

        $user->load(['estatus', 'roles.permissions', 'configuraciones']);

        $response = (new UsuarioResource($user))->toResponse(Request::create('/'));
        $this->assertSame(200, $response->getStatusCode());

        $json = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($json['success']);
        $this->assertSame(200, $json['code']);
        $usuarioData = $json['data']['usuario'];

        $this->assertSame('Sofía Gómez Ruiz', $usuarioData['nombre_completo']);
        $this->assertCount(1, $usuarioData['roles']);
        $this->assertSame('Supervisor', $usuarioData['roles'][0]['name']);
        $this->assertSame('users.view', $usuarioData['roles'][0]['permissions'][0]['slug']);
        // Solo debe incluir la configuración con estado CFG_ACTIVO
        $this->assertCount(1, $usuarioData['configuraciones']);
        $this->assertSame('oscuro', $usuarioData['configuraciones'][0]['valor']);
    }
}
