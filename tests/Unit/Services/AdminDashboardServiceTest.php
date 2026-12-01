<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\DocumentoVersion;
use App\Models\Login;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\AdminDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminDashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        // Aislar MongoDB sin abrir sockets de red
        DB::extend('mongodb', static function (): never {
            throw new \RuntimeException('MongoDB deshabilitado en prueba unitaria');
        });
        DB::purge('mongodb');
    }

    #[Test]
    public function construye_metricas_completas_enmascarando_secretos_y_tolerando_mongo_y_redis_offline(): void
    {
        Redis::shouldReceive('connection')->once()->andThrow(new \RuntimeException('Redis offline'));

        $user = Usuario::factory()->create([
            'must_change_password' => true,
            'two_factor_confirmed_at' => now(),
        ]);

        $role = Role::create(['name' => 'Admin']);
        $perm = Permission::create(['slug' => 'users.view', 'name' => 'Ver', 'module' => 'Usuarios']);
        $role->permissions()->attach($perm);
        $user->roles()->attach($role);

        Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'sess-dash-1',
            'ip_address' => '10.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        LoginLog::create([
            'usuario_id' => $user->id,
            'usuario_input' => $user->correo,
            'ip_address' => '10.0.0.2',
            'user_agent' => 'PHPUnit',
            'exitoso' => false,
            'mensaje_error' => 'Credenciales inválidas',
        ]);

        $docTipo = Catalogo::create(['catalogo' => 'DOC_TIPO_TEST', 'etiqueta' => 'Legal', 'activo' => 'true', 'orden' => 1]);
        $docPub = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 2]);
        $doc = Documento::create([
            'nombre' => 'Términos',
            'slug' => 'terminos',
            'cat_tipo_documento' => $docTipo->id,
            'obligatorio' => true,
        ]);
        $ver = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => 'Contenido',
            'cat_status' => $docPub->id,
            'fecha_publicacion' => now(),
        ]);
        DocumentoAceptacion::create([
            'usuario_id' => $user->id,
            'documento_version_id' => $ver->id,
            'aceptado_en' => now(),
            'ip_address' => '10.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        ConfiguracionSistema::create([
            'clave' => 'backup_remote_password',
            'valor' => 'ultra-secreto',
            'tipo_dato' => 'string',
            'categoria' => 'Backups',
        ]);
        ConfiguracionSistema::create([
            'clave' => 'security_password_min_length',
            'valor' => '12',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);

        $service = new AdminDashboardService();
        $data = $service->getDashboardData($user);

        $this->assertSame(1, $data['kpis']['users_total']);
        $this->assertSame(1, $data['kpis']['users_active']);
        $this->assertSame(1, $data['kpis']['users_2fa']);
        $this->assertSame(1, $data['kpis']['users_must_change_password']);
        $this->assertSame(1, $data['kpis']['roles_total']);
        $this->assertSame(1, $data['kpis']['permissions_total']);
        $this->assertSame(1, $data['kpis']['active_sessions']);
        $this->assertSame(1, $data['kpis']['failed_logins_24h']);
        $this->assertSame(1, $data['kpis']['legal_total']);
        $this->assertSame(1, $data['kpis']['legal_published']);
        $this->assertSame(1, $data['kpis']['legal_mandatory']);
        $this->assertSame(1, $data['kpis']['legal_acceptances']);

        $this->assertFalse($data['auditChart']['connected']);
        $this->assertCount(7, $data['auditChart']['labels']);
        $this->assertNotNull($data['lastLogin']['system']);
        $this->assertNotNull($data['lastLogin']['currentUser']);

        // Secreto enmascarado en frameworkConfig, pero security_password_min_length visible
        $backupsGroup = $data['frameworkConfig']['Backups'] ?? [];
        $this->assertSame('Configurada', $backupsGroup[0]['valor'] ?? null);
        $secGroup = $data['frameworkConfig']['Seguridad'] ?? [];
        $this->assertSame('12', $secGroup[0]['valor'] ?? null);

        $this->assertNotEmpty($data['serverRequirements']);
        $this->assertNotEmpty($data['servicesHealth']);
        $this->assertNotEmpty($data['readmeParams']);
    }
}
