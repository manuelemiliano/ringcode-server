<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Models\AuditLog;
use App\Models\AuditPolicy;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\DocumentoVersion;
use App\Models\Login;
use App\Models\LoginLog;
use App\Models\LostPassword;
use App\Models\PasswordHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SsoSession;
use App\Models\SystemErrorLog;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreModelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function catalogo_get_opciones_filtra_activos_ordena_y_cachea(): void
    {
        $this->assertTrue(Catalogo::getOpciones('NO_EXISTE')->isEmpty());

        $padre = Catalogo::create([
            'catalogo' => 'SYS_ROLES_DEMO',
            'etiqueta' => 'Demo',
            'activo' => 'true',
            'orden' => 1,
        ]);

        Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'ITEM_2',
            'etiqueta' => 'Segundo',
            'valor' => '2',
            'activo' => 'true',
            'orden' => 2,
        ]);
        Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'ITEM_1',
            'etiqueta' => 'Primero',
            'valor' => '1',
            'activo' => 'true',
            'orden' => 1,
        ]);
        Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'ITEM_OFF',
            'etiqueta' => 'Inactivo',
            'valor' => '0',
            'activo' => 'false',
            'orden' => 0,
        ]);

        $opciones = Catalogo::getOpciones('SYS_ROLES_DEMO');
        $this->assertCount(2, $opciones);
        $this->assertSame('Primero', $opciones[0]->etiqueta);
        $this->assertSame('Segundo', $opciones[1]->etiqueta);
        $this->assertSame($padre->id, $padre->hijos()->first()->padre->id);
    }

    #[Test]
    public function configuracion_sistema_get_valor_castea_tipos_y_soporta_defaults_y_json_invalido(): void
    {
        $this->assertSame('fallback', ConfiguracionSistema::getValor('clave_inexistente', 'fallback'));

        ConfiguracionSistema::create(['clave' => 'flag_true', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'flag_one', 'valor' => '1', 'tipo_dato' => 'boolean', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'flag_false', 'valor' => 'false', 'tipo_dato' => 'boolean', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'num_val', 'valor' => '42', 'tipo_dato' => 'number', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'arr_ok', 'valor' => '["a","b"]', 'tipo_dato' => 'array', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'arr_bad', 'valor' => '{invalid', 'tipo_dato' => 'array', 'categoria' => 'Test']);
        ConfiguracionSistema::create(['clave' => 'str_val', 'valor' => 'hola', 'tipo_dato' => 'string', 'categoria' => 'Test']);
        Cache::flush();

        $this->assertTrue(ConfiguracionSistema::getValor('flag_true'));
        $this->assertTrue(ConfiguracionSistema::getValor('flag_one'));
        $this->assertFalse(ConfiguracionSistema::getValor('flag_false'));
        $this->assertSame(42, ConfiguracionSistema::getValor('num_val'));
        $this->assertSame(['a', 'b'], ConfiguracionSistema::getValor('arr_ok'));
        $this->assertSame([], ConfiguracionSistema::getValor('arr_bad'));
        $this->assertSame('hola', ConfiguracionSistema::getValor('str_val'));
    }

    #[Test]
    public function role_y_permission_gestionan_relaciones_y_has_permission(): void
    {
        $role = Role::create(['name' => 'Editor', 'description' => 'Edita contenido']);
        $perm = Permission::create(['slug' => 'docs.edit', 'name' => 'Editar Docs', 'module' => 'Legal', 'auditable' => true]);
        $user = Usuario::factory()->create();

        $role->permissions()->attach($perm);
        $role->usuarios()->attach($user);

        $this->assertTrue($role->hasPermission('docs.edit'));
        $this->assertFalse($role->hasPermission('docs.delete'));
        $this->assertTrue($perm->auditable);
        $this->assertCount(1, $perm->roles);
        $this->assertCount(1, $role->usuarios);
    }

    #[Test]
    public function documento_versiones_y_aceptaciones_resuelven_version_actual_y_ultima(): void
    {
        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_A', 'etiqueta' => 'Legal', 'activo' => 'true', 'orden' => 1]);
        $borrador = Catalogo::create(['catalogo' => 'DOC_BORRADOR', 'etiqueta' => 'Borrador', 'activo' => 'true', 'orden' => 2]);
        $publicado = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 3]);

        $doc = Documento::create([
            'nombre' => 'Contrato',
            'slug' => 'contrato',
            'cat_tipo_documento' => $tipo->id,
            'obligatorio' => true,
        ]);

        $v1 = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => 'v1',
            'cat_status' => $publicado->id,
            'fecha_publicacion' => now()->subDay(),
        ]);

        $v2 = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.1',
            'contenido' => 'v2 borrador',
            'cat_status' => $borrador->id,
        ]);

        $user = Usuario::factory()->create();
        $aceptacion = DocumentoAceptacion::create([
            'usuario_id' => $user->id,
            'documento_version_id' => $v1->id,
            'aceptado_en' => now(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertTrue($doc->obligatorio);
        $this->assertSame($v1->id, $doc->versionActual->id);
        $this->assertSame($v2->id, $doc->ultimaVersion->id);
        $this->assertSame($tipo->id, $doc->tipo->id);
        $this->assertCount(2, $doc->versiones);
        $this->assertSame($doc->id, $v1->documento->id);
        $this->assertSame($publicado->id, $v1->estatus->id);
        $this->assertCount(1, $v1->aceptaciones);
        $this->assertSame($user->id, $aceptacion->usuario->id);
        $this->assertSame($v1->id, $aceptacion->version->id);
    }

    #[Test]
    public function audit_policy_scopes_y_relaciones_funcionan_correctamente(): void
    {
        $creator = Usuario::factory()->create();
        $perm = Permission::create(['slug' => 'roles.edit', 'name' => 'Editar Roles', 'module' => 'Roles']);

        $pPerm = AuditPolicy::factory()->forPermission('roles.edit')->create([
            'capture_mode' => AuditCaptureMode::DiffAntesDespues,
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
        AuditPolicy::factory()->forModule('Roles')->inactive()->create();
        AuditPolicy::factory()->forEvent('auditar:sso')->create();
        AuditPolicy::factory()->globalScope()->create();

        $this->assertSame(AuditPolicyScope::Permission, $pPerm->scope_type);
        $this->assertSame(AuditCaptureMode::DiffAntesDespues, $pPerm->capture_mode);
        $this->assertSame($perm->id, $pPerm->permission->id);
        $this->assertSame($creator->id, $pPerm->creator->id);
        $this->assertSame($creator->id, $pPerm->updater->id);

        $this->assertSame(3, AuditPolicy::active()->count());
        $this->assertSame(1, AuditPolicy::forPermission('roles.edit')->count());
        $this->assertSame(1, AuditPolicy::forModule('Roles')->count());
        $this->assertSame(1, AuditPolicy::forEvent('auditar:sso')->count());
        $this->assertSame(1, AuditPolicy::globalScope()->count());
    }

    #[Test]
    public function sso_session_gestiona_scopes_busqueda_actividad_cierre_y_blacklist_redis(): void
    {
        $user = Usuario::factory()->create(['uuid' => 'sub-uuid-001']);

        $activa = SsoSession::create([
            'jti' => 'jti-activa-1',
            'access_token' => 'jwt-secreto-123',
            'usuario_id' => $user->id,
            'usuario_sub' => 'sub-uuid-001',
            'role_name' => 'Admin',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        // Sesión expirada no debe aparecer en activas()
        SsoSession::create([
            'jti' => 'jti-expirada-2',
            'access_token' => 'jwt-expirado',
            'usuario_id' => $user->id,
            'usuario_sub' => 'sub-uuid-001',
            'activa' => true,
            'token_expires_at' => now()->subMinute(),
        ]);

        $this->assertSame('jwt-secreto-123', $activa->fresh()->access_token);
        $this->assertSame($activa->id, SsoSession::buscarPorJti('jti-activa-1')?->id);
        $this->assertNull(SsoSession::buscarPorJti('jti-expirada-2'));
        $this->assertSame($activa->id, SsoSession::buscarActivaDeUsuario('sub-uuid-001')?->id);
        $this->assertSame($user->id, $activa->usuario->id);

        $activa->tocarActividad();
        $this->assertNotNull($activa->fresh()->last_activity_at);

        // Mock Redis al cerrar sesión (blacklist)
        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('setex')
            ->once()
            ->with('sso:blacklist:jti-activa-1', Mockery::type('int'), '1');
        Redis::shouldReceive('connection')->once()->with('sso_local')->andReturn($redisConn);

        SsoSession::cerrarTodasDeUsuario('sub-uuid-001', 'webhook_revoked');

        $closed = $activa->fresh();
        $this->assertFalse($closed->activa);
        $this->assertSame('webhook_revoked', $closed->cerrada_razon);
        $this->assertNotNull($closed->cerrada_at);
    }

    #[Test]
    public function sso_session_cerrar_tolera_fallo_de_redis_sin_lanzar_excepcion(): void
    {
        $sesion = SsoSession::create([
            'jti' => 'jti-redis-fail',
            'access_token' => 'jwt-val',
            'usuario_sub' => 'sub-uuid-002',
            'activa' => true,
            'token_expires_at' => null,
        ]);

        Redis::shouldReceive('connection')->once()->with('sso_local')->andThrow(new \RuntimeException('Redis down'));

        $sesion->cerrar('logout_local');
        $this->assertFalse($sesion->fresh()->activa);
        $this->assertSame('logout_local', $sesion->fresh()->cerrada_razon);
    }

    #[Test]
    public function modelos_auxiliares_y_mongodb_tienen_casts_y_conexiones_esperadas(): void
    {
        $user = Usuario::factory()->create();
        $cat = Catalogo::create(['catalogo' => 'LP_PENDIENTE', 'etiqueta' => 'Pendiente', 'activo' => 'true', 'orden' => 1]);

        $login = Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'sess-01',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);
        $this->assertTrue($login->open);
        $this->assertSame($user->id, $login->usuario->id);

        $loginLog = LoginLog::create([
            'usuario_id' => $user->id,
            'usuario_input' => $user->correo,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => true,
        ]);
        $this->assertTrue($loginLog->exitoso);
        $this->assertSame($user->id, $loginLog->usuario->id);

        $lost = LostPassword::create([
            'usuario_id' => $user->id,
            'token' => 'tok-123',
            'cat_status' => $cat->id,
        ]);
        $this->assertSame($user->id, $lost->usuario->id);
        $this->assertSame($cat->id, $lost->estatus->id);

        $cfg = ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'tema',
            'valor' => 'oscuro',
            'cat_status' => $cat->id,
        ]);
        $this->assertSame($user->id, $cfg->usuario->id);
        $this->assertSame($cat->id, $cfg->estatus->id);

        $history = PasswordHistory::create(['usuario_id' => $user->id, 'password' => 'hash']);
        $this->assertSame($user->id, $history->usuario->id);

        $auditLog = new AuditLog();
        $this->assertSame('mongodb', $auditLog->getConnectionName());
        $this->assertSame('audit_logs', $auditLog->getTable());

        $errorLog = new SystemErrorLog();
        $this->assertSame('mongodb', $errorLog->getConnectionName());
        $this->assertSame('system_errors', $errorLog->getTable());
    }
}
