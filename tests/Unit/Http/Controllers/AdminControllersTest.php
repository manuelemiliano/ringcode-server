<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Events\ActiveSessionsChanged;
use App\Events\UserConfigUpdated;
use App\Events\UserSessionTerminated;
use App\Http\Controllers\Admin\ActiveSessionController;
use App\Http\Controllers\Admin\ArchitectureController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuditPolicyController;
use App\Http\Controllers\Admin\AuditRetentionController;
use App\Http\Controllers\Admin\CatalogoController;
use App\Http\Controllers\Admin\LegalDocumentController;
use App\Http\Controllers\Admin\LogAccessController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SystemConfigController;
use App\Http\Controllers\Admin\UserController;
use App\Jobs\GenerateFullArchitectureMap;
use App\Jobs\ProcessAuditLog;
use App\Jobs\Sso\NotificarCambioRolAlSso;
use App\Jobs\Sso\RegistrarSuspensionEnSso;
use App\Models\AuditPolicy;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Documento;
use App\Models\Login;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditRetentionService;
use App\Services\Audit\AuditSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Event::fake([ActiveSessionsChanged::class, UserSessionTerminated::class, UserConfigUpdated::class]);
        config()->set('sso.mode', 'local');
    }

    #[Test]
    public function user_controller_gestiona_crud_suspension_sso_reset2fa_y_proteccion_autoeliminacion(): void
    {
        $admin = Usuario::factory()->create();
        Auth::login($admin);

        $activo = Catalogo::firstOrCreate(['catalogo' => 'USR_ACTIVO'], ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $suspendido = Catalogo::create(['catalogo' => 'USR_SUSPENDIDO', 'etiqueta' => 'Suspendido', 'activo' => 'true', 'orden' => 2]);
        $role = Role::create(['name' => 'Operador']);

        $ctrl = new UserController();

        // Store crea usuario y sincroniza roles
        $ctrl->store(Request::create('/admin/users', 'POST', [
            'nombres' => 'Mario',
            'apellido_paterno' => 'Ríos',
            'usuario' => 'mario.rios',
            'correo' => 'mario@ejemplo.com',
            'password' => 'Fuerte#2026!',
            'cat_status' => $activo->id,
            'roles' => [$role->id],
        ]));
        $target = Usuario::where('usuario', 'mario.rios')->firstOrFail();
        $this->assertTrue($target->hasRole('Operador'));

        // Update con suspensión en modo SSO remote cierra sesiones y despacha RegistrarSuspensionEnSso
        config()->set('sso.mode', 'remote');
        $loginRow = Login::create([
            'usuario_id' => $target->id,
            'session_id' => 'sess-target-1',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        $ctrl->update(Request::create("/admin/users/{$target->id}", 'PUT', [
            'nombres' => 'Mario Editado',
            'apellido_paterno' => 'Ríos',
            'usuario' => 'mario.rios',
            'correo' => 'mario@ejemplo.com',
            'cat_status' => $suspendido->id,
            'roles' => [$role->id],
        ]), $target);

        $this->assertFalse($loginRow->fresh()->open);
        Queue::assertPushed(RegistrarSuspensionEnSso::class);
        Event::assertDispatched(UserSessionTerminated::class);
        Event::assertDispatched(UserConfigUpdated::class);

        // reset2FA limpia secretos y cierra sesiones
        $target->update(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()]);
        $ctrl->reset2FA($target);
        $this->assertNull($target->fresh()->two_factor_secret);
        $this->assertNull($target->fresh()->two_factor_confirmed_at);

        // destroy bloquea auto-eliminación y permite eliminar a terceros
        $ctrl->destroy($admin);
        $this->assertNull($admin->fresh()->deleted_at);

        $ctrl->destroy($target);
        $this->assertSoftDeleted('usuarios', ['id' => $target->id]);

        // data() devuelve JSON paginado
        $dataRes = $ctrl->data(Request::create('/admin/users/data', 'GET', ['page' => 1, 'size' => 10]));
        $this->assertSame(200, $dataRes->getStatusCode());
    }

    #[Test]
    public function role_y_permission_controllers_protegen_super_admin_y_gestionan_crud(): void
    {
        config()->set('sso.mode', 'remote');

        $super = Role::create(['name' => 'Super Admin']);
        $perm = Permission::create(['slug' => 'reports.view', 'name' => 'Ver Reportes', 'module' => 'Reportes']);

        $roleCtrl = new RoleController();
        // Protege Super Admin contra edición y eliminación
        $this->assertSame(302, $roleCtrl->edit($super)->getStatusCode());
        $this->assertSame(302, $roleCtrl->destroy($super)->getStatusCode());
        $this->assertDatabaseHas('roles', ['id' => $super->id, 'deleted_at' => null]);

        // Crear rol con permisos notifica al SSO
        $roleCtrl->store(Request::create('/admin/roles', 'POST', [
            'name' => 'Auditor Jr',
            'description' => 'Solo lectura',
            'permissions' => [$perm->id],
        ]));
        $newRole = Role::where('name', 'Auditor Jr')->firstOrFail();
        Queue::assertPushed(NotificarCambioRolAlSso::class);

        // No permite eliminar rol con usuarios asignados
        $user = Usuario::factory()->create();
        $user->roles()->attach($newRole);
        $roleCtrl->destroy($newRole);
        $this->assertNull($newRole->fresh()->deleted_at);

        // Al quitar usuarios sí elimina
        $user->roles()->detach($newRole);
        $roleCtrl->destroy($newRole);
        $this->assertSoftDeleted('roles', ['id' => $newRole->id]);

        $this->assertSame(200, $roleCtrl->data(Request::create('/admin/roles/data', 'GET'))->getStatusCode());

        // PermissionController CRUD
        $permCtrl = new PermissionController();
        $permCtrl->store(Request::create('/admin/permissions', 'POST', [
            'name' => 'Crear Reportes',
            'slug' => 'reports.create',
            'module' => 'Reportes',
            'auditable' => '1',
        ]));
        $createdPerm = Permission::where('slug', 'reports.create')->firstOrFail();
        $this->assertTrue($createdPerm->auditable);

        $permCtrl->update(Request::create("/admin/permissions/{$createdPerm->id}", 'PUT', [
            'name' => 'Crear Reportes V2',
            'slug' => 'reports.create',
            'module' => 'Reportes',
        ]), $createdPerm);
        $this->assertSame('Crear Reportes V2', $createdPerm->fresh()->name);

        $this->assertSame(200, $permCtrl->data(Request::create('/admin/permissions/data', 'GET'))->getStatusCode());
        $permCtrl->destroy($createdPerm);
        $this->assertDatabaseMissing('permissions', ['id' => $createdPerm->id]);
    }

    #[Test]
    public function catalogo_y_legal_document_controllers_validan_integridad_y_flujo_de_versiones(): void
    {
        // CatalogoController
        $catCtrl = new CatalogoController();
        $catCtrl->store(Request::create('/admin/catalogos', 'POST', [
            'etiqueta' => 'Países',
            'catalogo' => 'CAT_PAISES',
            'orden' => 1,
            'activo' => '1',
        ]));
        $padre = Catalogo::where('catalogo', 'CAT_PAISES')->firstOrFail();

        $catCtrl->store(Request::create('/admin/catalogos', 'POST', [
            'parent_id' => $padre->id,
            'etiqueta' => 'México',
            'catalogo' => 'PAIS_MX',
            'orden' => 1,
            'activo' => '1',
        ]));
        $hijo = Catalogo::where('catalogo', 'PAIS_MX')->firstOrFail();

        // No puede borrar padre mientras tenga hijos
        $catCtrl->destroy($padre);
        $this->assertNull($padre->fresh()->deleted_at);

        // Borra hijo y luego padre
        $catCtrl->destroy($hijo);
        $catCtrl->destroy($padre);
        $this->assertSoftDeleted('catalogos', ['id' => $padre->id]);
        $this->assertSame(200, $catCtrl->data(Request::create('/admin/catalogos/data', 'GET'))->getStatusCode());
        $this->assertSame(302, $catCtrl->clearCache()->getStatusCode());

        // LegalDocumentController flujo borrador -> publicar -> nueva versión
        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_POL', 'etiqueta' => 'Política', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'DOC_BORRADOR', 'etiqueta' => 'Borrador', 'activo' => 'true', 'orden' => 2]);
        $pub = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 3]);
        $obs = Catalogo::create(['catalogo' => 'DOC_OBSOLETO', 'etiqueta' => 'Obsoleto', 'activo' => 'true', 'orden' => 4]);
        $role = Role::create(['name' => 'Todos']);

        $legalCtrl = new LegalDocumentController();
        $legalCtrl->store(Request::create('/admin/legal', 'POST', [
            'nombre' => 'Términos de Uso',
            'slug' => 'terminos-de-uso',
            'cat_tipo_documento' => $tipo->id,
            'obligatorio' => '1',
            'roles' => [$role->id],
            'contenido' => '# Versión 1',
        ]));

        $doc = Documento::where('nombre', 'Términos de Uso')->firstOrFail();
        $this->assertSame('1.0', $doc->ultimaVersion->version);

        // Editar borrador permitido
        $this->assertSame('admin.legal.form', $legalCtrl->edit($doc)->name());

        // Publicar borrador
        $legalCtrl->publish($doc);
        $doc->refresh();
        $this->assertSame($pub->id, $doc->ultimaVersion->cat_status);

        // Editar documento publicado redirige (bloqueado)
        $this->assertSame(302, $legalCtrl->edit($doc)->getStatusCode());

        // Crear nueva versión borrador (1.1) y volver a publicar marca 1.0 como obsoleto
        $legalCtrl->createVersion($doc);
        $doc->refresh();
        $this->assertSame('1.1', $doc->ultimaVersion->version);

        $legalCtrl->publish($doc);
        $this->assertDatabaseHas('documento_versiones', ['documento_id' => $doc->id, 'version' => '1.0', 'cat_status' => $obs->id]);
        $this->assertDatabaseHas('documento_versiones', ['documento_id' => $doc->id, 'version' => '1.1', 'cat_status' => $pub->id]);

        $this->assertSame('admin.legal.show', $legalCtrl->show($doc)->name());
        $this->assertSame(200, $legalCtrl->data(Request::create('/admin/legal/data', 'GET'))->getStatusCode());
    }

    #[Test]
    public function system_config_active_session_architecture_y_log_access_controllers_operan_correctamente(): void
    {
        // SystemConfigController: valida integridad de security_pii_fields
        $activoCfg = Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $user = Usuario::factory()->create();
        ConfiguracionUsuario::create([
            'usuario_id' => $user->id,
            'clave' => 'celular',
            'valor' => '5511223344',
            'cat_status' => $activoCfg->id,
        ]);

        ConfiguracionSistema::create(['clave' => 'security_pii_fields', 'valor' => '[]', 'tipo_dato' => 'array', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'system_maintenance_mode', 'valor' => 'false', 'tipo_dato' => 'boolean', 'categoria' => 'Sistema']);

        $cfgCtrl = new SystemConfigController();
        $this->assertSame('admin.config.index', $cfgCtrl->index()->name());

        // Intentar agregar 'celular' a PII cuando ya hay registros existentes debe bloquearse
        $resBlocked = $cfgCtrl->update(Request::create('/admin/config', 'PUT', [
            'security_pii_fields' => 'celular',
            'system_maintenance_mode' => '1',
        ]));
        $this->assertSame(302, $resBlocked->getStatusCode());
        $this->assertSame('[]', ConfiguracionSistema::where('clave', 'security_pii_fields')->value('valor'));

        // Agregar clave nueva sin datos previos sí guarda correctamente
        $cfgCtrl->update(Request::create('/admin/config', 'PUT', [
            'security_pii_fields' => 'curp, rfc',
            'system_maintenance_mode' => '1',
        ]));
        $this->assertSame('["curp","rfc"]', ConfiguracionSistema::where('clave', 'security_pii_fields')->value('valor'));
        $this->assertSame('true', ConfiguracionSistema::where('clave', 'system_maintenance_mode')->value('valor'));
        $this->assertSame(302, $cfgCtrl->clearSystemCache()->getStatusCode());

        // ActiveSessionController
        $login = Login::create([
            'usuario_id' => $user->id,
            'session_id' => 'sess-kill-99',
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Chrome',
            'last_activity' => now(),
            'open' => true,
        ]);
        Redis::shouldReceive('del')->times(3)->andReturn(1);

        $sessCtrl = new ActiveSessionController();
        $this->assertSame('admin.sessions.index', $sessCtrl->index(Request::create('/admin/sessions', 'GET'))->name());
        $sessCtrl->destroy($login->id);
        $this->assertFalse($login->fresh()->open);
        Event::assertDispatched(UserSessionTerminated::class);
        Event::assertDispatched(ActiveSessionsChanged::class);

        // ArchitectureController
        Storage::fake('s3');
        $archCtrl = new ArchitectureController();
        $this->assertSame('admin.architecture.index', $archCtrl->index()->name());
        $this->assertSame(200, $archCtrl->generate()->getStatusCode());
        Queue::assertPushed(GenerateFullArchitectureMap::class);

        // LogAccessController y SystemErrorController
        LoginLog::create([
            'usuario_id' => $user->id,
            'usuario_input' => $user->correo,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'exitoso' => true,
        ]);
        $logCtrl = new LogAccessController();
        $this->assertSame('admin.logs.index', $logCtrl->index(Request::create('/admin/logs', 'GET'))->name());
        $this->assertSame(200, $logCtrl->data(Request::create('/admin/logs/data', 'GET', ['search' => '127.0.0.1']))->getStatusCode());

        $errCtrl = new \App\Http\Controllers\Admin\SystemErrorController();
        $this->assertSame('admin.errors.index', $errCtrl->index()->name());
    }

    #[Test]
    public function audit_controllers_manejan_errores_503_replay_y_sandbox_json_invalido(): void
    {
        $user = Usuario::factory()->create();
        Auth::login($user);

        // AuditController::verifyIntegrity error -> 503 y replayFallback
        $auditCtrl = new AuditController();
        $integrityFail = Mockery::mock(AuditIntegrityService::class);
        $integrityFail->shouldReceive('verifyMongoCollection')->once()->with(1000)->andThrow(new \RuntimeException('Mongo unreachable'));

        $res503 = $auditCtrl->verifyIntegrity(Request::create('/verify', 'POST'), $integrityFail);
        $this->assertSame(503, $res503->getStatusCode());

        $fallbackMock = Mockery::mock(AuditFallbackStorage::class);
        $fallbackMock->shouldReceive('replayPending')->once()->with(500)->andReturn(['replayed' => 3, 'failed' => 0, 'remaining' => 0]);
        $integrityReset = Mockery::mock(AuditIntegrityService::class);
        $integrityReset->shouldReceive('forgetCachedLastHash')->once();

        $resReplay = $auditCtrl->replayFallback($fallbackMock, $integrityReset);
        $this->assertSame(200, $resReplay->getStatusCode());

        // AuditPolicyController::sandbox con JSON inválido -> 422
        $polCtrl = new AuditPolicyController();
        $resBadJson = $polCtrl->sandbox(Request::create('/sandbox', 'POST', [
            'capture_mode' => 'payload_filtered',
            'sample_json' => '{invalid-json',
        ]), new AuditSanitizer());
        $this->assertSame(422, $resBadJson->getStatusCode());

        // AuditRetentionController::preview y executePrune error -> 503
        $retCtrl = new AuditRetentionController();
        $retFail = Mockery::mock(AuditRetentionService::class);
        $retFail->shouldReceive('previewPrune')->once()->andThrow(new \RuntimeException('Preview fail'));
        $retFail->shouldReceive('executePrune')->once()->andThrow(new \RuntimeException('Prune fail'));

        $this->assertSame(503, $retCtrl->preview($retFail)->getStatusCode());
        $this->assertSame(503, $retCtrl->executePrune(Request::create('/prune', 'POST'), $retFail)->getStatusCode());
    }
}
