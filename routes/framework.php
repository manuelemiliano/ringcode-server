<?php

// routes/framework.php
use App\Http\Controllers\Admin\ActiveSessionController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuditPolicyController;
use App\Http\Controllers\Admin\AuditRetentionController;
use App\Http\Controllers\Admin\CatalogoController;
use App\Http\Controllers\Admin\LegalDocumentController;
use App\Http\Controllers\Admin\LogAccessController;
use App\Http\Controllers\Admin\ParametrizacionController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ReverbController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SystemConfigController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\ExpiredPasswordController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\LegalAcceptanceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResetPasswordController;
use App\Http\Controllers\System\LockScreenController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Profile\DataExportController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Profile\ApiTokenController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Middleware\Api\VerifyWebhookSignature;
use App\Http\Controllers\Admin\SystemErrorController;
use App\Http\Controllers\Admin\ArchitectureController;
use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\FirmaElectronicaConfigController;
use App\Http\Controllers\Admin\FirmaElectronicaRegistroController;
use App\Http\Controllers\Admin\Organigrama\OrganigramaAreasController;
use App\Http\Controllers\Admin\Organigrama\OrganigramaController;
use App\Http\Controllers\Admin\Organigrama\OrganigramaImportacionController;
use App\Http\Controllers\FirmaElectronica\FirmaElectronicaController;
use App\Http\Controllers\FirmaElectronica\MiCertificadoFirmaController;





// Protegidas por Auth
Route::middleware(['auth'])->group(function () {


    // Ruta GET: Muestra el formulario
    // IMPORTANTE: El nombre DEBE ser 'password.confirm' porque así lo busca el middleware
    Route::get('/confirmar-password', [ConfirmPasswordController::class, 'show'])
        ->name('password.confirm');

    // Ruta POST: Procesa el formulario
    Route::post('/confirmar-password', [ConfirmPasswordController::class, 'store'])
        ->name('password.confirm.store');

    // 2FA Setup y Gestión
    // Setup (Perfil)
    Route::get('/2fa/setup', [TwoFactorController::class, 'showSetup'])->name('2fa.setup');
    Route::post('/2fa/enable', [TwoFactorController::class, 'enable'])->name('2fa.enable');
    Route::get('/2fa/recovery-codes', [TwoFactorController::class, 'showCodes'])->name('2fa.show_codes');
    Route::get('/2fa/recovery-login', [TwoFactorController::class, 'showRecoveryForm'])->name('2fa.recovery');
    Route::post('/2fa/recovery-login', [TwoFactorController::class, 'loginWithRecovery'])->name('2fa.recovery.post');
    Route::post('/2fa/regenerate', [TwoFactorController::class, 'regenerateCodes'])->name('2fa.regenerate');
    Route::get('/2fa/reconfigure', [TwoFactorController::class, 'reconfigure'])->name('2fa.reconfigure');
    Route::get('/2fa/verify', [TwoFactorController::class, 'showChallenge'])->name('2fa.challenge');
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])->name('2fa.verify');
    Route::delete('/2fa/disable', [TwoFactorController::class, 'disable'])->name('2fa.disable');

    // Rutas de Expiración (Protegidas por Auth, pero SIN el middleware de expiración para evitar bucles)
    Route::get('/password/expired', [ExpiredPasswordController::class, 'show'])->name('password.expired');
    Route::post('/password/expired', [ExpiredPasswordController::class, 'update'])->name('password.expired.update');

    // Rutas Públicas (para el Middleware de Bloqueo) pero protegidas por Auth
    Route::get('/bloqueo', [LockScreenController::class, 'show'])
        ->middleware(['no-cache', 'check.session'])
        ->name('system.lock.show');
    Route::post('/bloqueo', [LockScreenController::class, 'unlock'])
        ->middleware(['no-cache', 'check.session'])
        ->name('system.lock.unlock');
    // Rutas AJAX para gestión de bloqueo por inactividad y keep-alive validado en servidor
    Route::post('/api/system/lock', [LockScreenController::class, 'lock'])->name('api.system.lock');
    Route::post('/api/system/keep-alive', [LockScreenController::class, 'keepAlive'])->name('api.system.keep_alive');

    // Rutas de Cambio Forzoso (Dentro de Auth pero fuera del middleware de bloqueo)
    Route::get('/password/change-required', [ForcePasswordChangeController::class, 'show'])->name('password.force.show');
    Route::post('/password/change-required', [ForcePasswordChangeController::class, 'update'])->name('password.force.update');
});

// La ruta principal pública (`public.index`) se registra de forma diferida y extensible
// en AppServiceProvider mediante App\Services\Routing\PublicSiteRegistry para que
// packages de terceros o `routes/app.php` puedan extenderla o reemplazarla sin modificar
// este archivo del framework.

// recuperar contraseña
// Mostrar formulario
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->middleware('guest')
    ->name('password.request');
// Procesar envío
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware(['guest', 'auditar:solicitud_reset_password'])
    ->name('password.email');
// Mostrar formulario de cambio (Viene del link del correo)
Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->middleware('guest')
    ->name('password.reset');

// Procesar el cambio
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware(['guest', 'auditar:cambio_password_exitoso'])
    ->name('password.update');

// Renovación silenciosa de token CSRF (evita 419 en /login tras inactividad prolongada)
Route::get('/csrf-token', function () {
    return response()->json([
        'token' => csrf_token(),
    ]);
})->middleware(['no-cache', 'throttle:30,1'])->name('csrf.refresh');

// Rutas de Autenticación
Route::get('/login', [AuthController::class, 'showLogin'])
    ->middleware(['guest', 'no-cache'])
    ->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware(['guest', 'auditar:intento_login']) // <--- AGREGAR ESTO
    ->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware(['auth', 'auditar:cierre_sesion']) // <--- AGREGAR ESTO
    ->name('logout');

// Rutas de Cumplimiento Legal (Accesso restringido pero permitidas por el middleware de bloqueo)
Route::middleware(['auth', 'no-cache', 'auditar', 'check.session'])->group(function () {

    Route::get('/legal/pendiente', [LegalAcceptanceController::class, 'show'])
        ->name('legal.show_pending');

    Route::post('/legal/{id}/aceptar', [LegalAcceptanceController::class, 'accept'])
        ->name('legal.accept');
});

// Rutas Protegidas (Administración)
Route::middleware(['auth', 'no-cache', 'auditar', 'check.session', 'password.force', 'password.expired', 'session.lock','2fa.check'])->group(function () {

    // Dashboard
    Route::get('/administracion', [AdministracionController::class, 'index'])->name('administracion.index');


    // Vista principal del panel de arquitectura
    Route::get('/admin/architecture', [ArchitectureController::class, 'index'])
        ->middleware('can:architecture.view')
        ->name('architecture.index');

    // Acción para disparar el script a través de Horizon
    Route::post('/admin/architecture/generate', [ArchitectureController::class, 'generate'])
        ->middleware('can:architecture.view')
        ->name('architecture.generate');

    // Dashboard de WebSockets (Laravel Reverb)
    Route::prefix('admin/reverb')->name('admin.reverb.')->controller(ReverbController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:reverb.view')->name('index');
        Route::get('/metrics', 'metrics')->middleware('can:reverb.view')->name('metrics');
        Route::get('/channel', 'channel')->middleware('can:reverb.view')->name('channel');
        Route::post('/ping', 'ping')->middleware(['can:reverb.manage', 'auditar:reverb_ping_diagnostico'])->name('ping');
        Route::post('/restart', 'restart')->middleware(['can:reverb.manage', 'auditar:reverb_reinicio'])->name('restart');
    });


    Route::prefix('errores-sistema')->name('admin.errors.')->controller(SystemErrorController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:system.errors')->name('index');
        Route::get('/api', 'data')->middleware('can:system.errors')->name('data');
    }); 

    Route::prefix('legal')->name('admin.legal.')->controller(LegalDocumentController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:legal.view')->name('index');
        Route::get('/api', 'data')->middleware('can:legal.view')->name('data');

        Route::get('/crear', 'create')->middleware('can:legal.create')->name('create');
        Route::post('/', 'store')->middleware('can:legal.create')->name('store');

        Route::get('/{legal}', 'show')->middleware('can:legal.view')->name('show');

        // 1. PUBLICAR (Acción crítica)
        Route::post('/{legal}/publicar', 'publish')
            ->middleware('can:legal.publish')
            ->name('publish');

        // 2. EDITAR (Formulario)
        Route::get('/{legal}/editar', 'edit')
            ->middleware('can:legal.edit')
            ->name('edit');

        // 3. ACTUALIZAR (Guardar cambios)
        Route::put('/{legal}', 'update')
            ->middleware('can:legal.edit')
            ->name('update');

        // Eliminar (Ya estaba en el plan, asegurémonos de tenerla)
        Route::delete('/{legal}', 'destroy')
            ->middleware('can:legal.delete')
            ->name('destroy');

        // Generar nuevo borrador a partir del publicado
        Route::post('/{legal}/nueva-version', 'createVersion')
            ->middleware('can:legal.create')
            ->name('new_version');
    });

    // Configuración del Sistema
    Route::get('/configuracion', [SystemConfigController::class, 'index'])
        ->middleware('can:system.config')
        ->name('admin.config.index');
    Route::put('/configuracion', [SystemConfigController::class, 'update'])
        ->middleware('can:system.config')
        ->name('admin.config.update'); // Nota: Auditoría registrará "admin.config.update"
    Route::post('/configuracion/cache', [SystemConfigController::class, 'clearSystemCache'])
    ->middleware('can:system.config') // Mismo permiso que editar config
    ->name('admin.config.cache');    

    // Parametrización (identidad gráfica y características configurables)
    Route::prefix('parametrizacion')->name('admin.parametrizacion.')->controller(ParametrizacionController::class)->group(function () {
        Route::get('/logotipos', 'logos')
            ->middleware('can:parametrizacion.view')
            ->name('logos.index');
        Route::post('/logotipos/{slot}', 'updateLogo')
            ->middleware('can:parametrizacion.logos.edit')
            ->whereIn('slot', ['light', 'dark'])
            ->name('logos.update');
        Route::delete('/logotipos/{slot}', 'resetLogo')
            ->middleware('can:parametrizacion.logos.edit')
            ->whereIn('slot', ['light', 'dark'])
            ->name('logos.reset');

        Route::get('/portada-login', 'loginCover')
            ->middleware('can:parametrizacion.view')
            ->name('login-cover.index');
        Route::post('/portada-login/{slot}', 'updateLoginCover')
            ->middleware('can:parametrizacion.login_cover.edit')
            ->whereIn('slot', ['light', 'dark'])
            ->name('login-cover.update');
        Route::delete('/portada-login/{slot}', 'resetLoginCover')
            ->middleware('can:parametrizacion.login_cover.edit')
            ->whereIn('slot', ['light', 'dark'])
            ->name('login-cover.reset');
    });

    // Auditorías en MongoDB (rutas legadas preservadas)
    Route::controller(AuditController::class)->prefix('auditoria')->name('admin.auditoria.')->group(function () {
        Route::get('/', 'index')->middleware('can:audit.search')->name('index');
        Route::get('/api', 'data')->middleware('can:audit.search')->name('data');
    });

    // Módulo Completo de Auditoría Universal (/administracion/auditoria/*)
    Route::prefix('administracion/auditoria')->name('admin.auditoria.')->group(function () {
        // 1. Tablero Ejecutivo y Salud de Auditoría
        Route::get('/dashboard', [AuditController::class, 'dashboard'])
            ->middleware('can:audit.view')
            ->name('dashboard');
        Route::post('/dashboard/verify-integrity', [AuditController::class, 'verifyIntegrity'])
            ->middleware('can:audit.view')
            ->name('dashboard.verify_integrity');
        Route::post('/dashboard/replay-fallback', [AuditController::class, 'replayFallback'])
            ->middleware('can:audit.view')
            ->name('dashboard.replay_fallback');

        // 2. Explorador Forense Unificado & 3. Inspector de Evento y Comparador Diff
        Route::get('/bitacora', [AuditController::class, 'index'])
            ->middleware('can:audit.search')
            ->name('bitacora');
        Route::get('/bitacora/data', [AuditController::class, 'data'])
            ->middleware('can:audit.search')
            ->name('bitacora.data');
        Route::get('/bitacora/exportar', [AuditController::class, 'export'])
            ->middleware('can:audit.search')
            ->name('bitacora.export');
        Route::get('/bitacora/{id}/json', [AuditController::class, 'inspectJson'])
            ->middleware('can:audit.search')
            ->name('show.json');
        Route::get('/bitacora/{id}', [AuditController::class, 'show'])
            ->middleware('can:audit.search')
            ->name('show');

        // 4. Gestor de Políticas de Auditoría (CRUD + Buscador AJAX + Sandbox)
        Route::prefix('politicas')->name('politicas.')->controller(AuditPolicyController::class)->middleware('can:audit.policies.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/api', 'data')->name('data');
            Route::get('/permisos-auditables', 'searchPermissions')->name('permissions.search');
            Route::post('/sandbox', 'sandbox')->name('sandbox');
            Route::get('/crear', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{policy}/editar', 'edit')->name('edit');
            Route::put('/{policy}', 'update')->name('update');
            Route::patch('/{policy}/toggle', 'toggleActive')->name('toggle');
            Route::delete('/{policy}', 'destroy')->name('destroy');
        });

        // 5. Gobierno de Retención y Legal Hold
        Route::prefix('retencion')->name('retencion.')->controller(AuditRetentionController::class)->middleware('can:audit.retention.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/preview', 'preview')->name('preview');
            Route::post('/legal-hold', 'toggleLegalHold')->name('legal_hold');
            Route::post('/purgar', 'executePrune')->name('prune');
        });
    });

    // Alias API propuesto en documentación (/api/administracion/auditoria/data)
    Route::get('/api/administracion/auditoria/data', [AuditController::class, 'data'])
        ->middleware('can:audit.search')
        ->name('admin.auditoria.api.data');

    // Timeline de Auditoría de Usuario
    Route::controller(AuditController::class)->prefix('admin/auditoria')->name('admin.auditoria.')->group(function () {
        Route::get('/timeline/{userId}', 'userTimeline')->middleware('can:audit.search')->name('timeline');
    });

    // Módulo de Catálogos
    Route::controller(CatalogoController::class)->prefix('catalogos')->name('admin.catalogos.')->group(function () {
        // API DataTables
        Route::get('/api/{parent_id?}', 'data')->middleware('can:catalogos.view')->name('data');
        // Limpiar Caché Manual
        Route::post('/cache/clear', 'clearCache')->middleware('can:catalogos.cache')->name('cache.clear');
        // CRUD Estándar
        Route::get('/', 'index')->middleware('can:catalogos.view')->name('index');
        Route::post('/', 'store')->middleware('can:catalogos.create')->name('store');
        Route::put('/{catalogo}', 'update')->middleware('can:catalogos.edit')->name('update');
        Route::delete('/{catalogo}', 'destroy')->middleware('can:catalogos.delete')->name('destroy');
    });

    // Gestión de Roles
    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('can:roles.view')
        ->name('admin.roles.index');
    Route::get('/api/roles', [RoleController::class, 'data'])
        ->middleware('can:roles.view') // Misma seguridad que la vista
        ->name('admin.roles.data');
    // Crear
    Route::get('/roles/crear', [RoleController::class, 'create'])
        ->middleware('can:roles.create')
        ->name('admin.roles.create');
    Route::post('/roles', [RoleController::class, 'store'])
        ->middleware('can:roles.create')
        ->name('admin.roles.store');
    // Editar
    Route::get('/roles/{role}/editar', [RoleController::class, 'edit'])
        ->middleware('can:roles.edit')
        ->name('admin.roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])
        ->middleware('can:roles.edit')
        ->name('admin.roles.update');
    // Eliminar
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('can:roles.delete')
        ->name('admin.roles.destroy');

    // GRUPO DE PERMISOS
    Route::prefix('permisos')->name('admin.permissions.')->controller(PermissionController::class)->group(function () {
        // 1. VISUALIZACIÓN
        Route::get('/', 'index')
            ->middleware('can:permissions.view')
            ->name('index');
        Route::get('/api', 'data')
            ->middleware('can:permissions.view')
            ->name('data');
        // 2. CREACIÓN (Auditoría: permissions.create)
        Route::get('/crear', 'create')
            ->middleware('can:permissions.create')
            ->name('create');
        Route::post('/', 'store')
            ->middleware('can:permissions.create')
            ->name('store');
        // 3. EDICIÓN (Auditoría: permissions.edit)
        // Usamos {permission} para que coincida con el controlador
        Route::get('/{permission}/editar', 'edit')
            ->middleware('can:permissions.edit')
            ->name('edit');

        Route::put('/{permission}', 'update')
            ->middleware('can:permissions.edit')
            ->name('update');
        // 4. ELIMINACIÓN (Auditoría: permissions.delete)
        Route::delete('/{permission}', 'destroy')
            ->middleware('can:permissions.delete')
            ->name('destroy');
    });

    // GRUPO DE USUARIOS
    Route::prefix('usuarios')->name('admin.users.')->controller(UserController::class)->group(function () {

        // 1. VISUALIZACIÓN (Index y API)
        Route::get('/', 'index')
            ->middleware('can:users.view')
            ->name('index');
        Route::get('/api', 'data')
            ->middleware('can:users.view')
            ->name('data');
        // 2. CREACIÓN (Formulario y Guardado)
        // Aquí es donde fallaba la auditoría: Ahora asignamos explícitamente users.create
        Route::get('/crear', 'create')
            ->middleware('can:users.create')
            ->name('create');
        Route::post('/', 'store')
            ->middleware('can:users.create') // <--- ¡AQUÍ! Esto dispara el Log "users.create"
            ->name('store');
        // 3. EDICIÓN
        Route::get('/{user}/editar', 'edit')
            ->middleware('can:users.edit')
            ->name('edit');
        Route::put('/{user}', 'update')
            ->middleware('can:users.edit') // Dispara Log "users.edit"
            ->name('update');
        // 4. ELIMINACIÓN
        Route::delete('/{user}', 'destroy')
            ->middleware('can:users.delete') // Dispara Log "users.delete"
            ->name('destroy');
        // 2FA RESET
         Route::post('/{user}/reset-2fa', 'reset2FA')
            ->middleware('can:users.edit') // Protegido por el mismo permiso de editar
            ->name('reset2fa'); // El nombre completo será 'admin.users.reset2fa'
    });

    // Registro de accesos
    Route::get('/logs-accesos', [LogAccessController::class, 'index'])
        ->middleware('can:audit.view') // Asume que tienes este permiso
        ->name('admin.logs.index');
    Route::get('/api/logs-accesos', [LogAccessController::class, 'data'])
        ->middleware(['auth'])
        ->name('admin.logs.data');

    // Gestión de Sesiones
    Route::get('/sesiones-activas', [ActiveSessionController::class, 'index'])
        ->middleware('can:sessions.manage')
        ->name('admin.sessions.index');
    Route::delete('/sesiones-activas/{id}', [ActiveSessionController::class, 'destroy'])
        ->middleware('can:sessions.manage') // Mismo permiso
        ->name('admin.sessions.destroy');

    // Database Backup — los manifiestos y dumps viven exclusivamente en MinIO.
    Route::prefix('database-backup')->name('admin.backups.')->controller(DatabaseBackupController::class)->group(function () {
        Route::get('/', 'index')
            ->middleware('can:backup.view')
            ->name('index');
        Route::post('/', 'store')
            ->middleware('can:backup.create')
            ->name('store');
        Route::post('/{backup}/restore', 'restore')
            ->middleware(['can:backup.restore', 'password.confirm'])
            ->whereUuid('backup')
            ->name('restore');
        Route::post('/{backup}/preflight', 'preflight')
            ->middleware('can:backup.restore')
            ->whereUuid('backup')
            ->name('preflight');
        Route::delete('/{backup}', 'destroy')
            ->middleware(['can:backup.delete', 'password.confirm'])
            ->whereUuid('backup')
            ->name('destroy');
    });

    // ORGANIGRAMA INSTITUCIONAL, ÁREAS, PUESTOS Y ADSCRIPCIÓN DE USUARIOS
    Route::prefix('organigrama')->name('admin.organigrama.')->group(function () {
        // 1. Organigrama institucional (diagrama d3-org-chart + versionado + actas)
        Route::get('/', [OrganigramaController::class, 'index'])
            ->middleware('can:organigrama.view')
            ->name('index');
        Route::get('/api/arbol', [OrganigramaController::class, 'treeData'])
            ->middleware('can:organigrama.view')
            ->name('tree');
        Route::get('/api/auditoria', [OrganigramaController::class, 'auditoria'])
            ->middleware('can:organigrama.view')
            ->name('auditoria');
        Route::post('/borrador', [OrganigramaController::class, 'crearBorrador'])
            ->middleware(['can:organigrama.edit', 'organigrama.editable'])
            ->name('borrador.create');
        Route::post('/nodos', [OrganigramaController::class, 'guardarNodo'])
            ->middleware(['can:organigrama.edit', 'organigrama.editable'])
            ->name('nodos.save');
        Route::delete('/nodos/{area}', [OrganigramaController::class, 'eliminarNodo'])
            ->middleware(['can:organigrama.edit', 'organigrama.editable'])
            ->name('nodos.destroy');
        Route::post('/emitir', [OrganigramaController::class, 'emitir'])
            ->middleware(['can:organigrama.emit', 'organigrama.editable'])
            ->name('emitir');
        Route::get('/versiones/{version}/acta', [OrganigramaController::class, 'descargarActa'])
            ->middleware('can:organigrama.view')
            ->name('acta');
        Route::get('/exportar/md', [OrganigramaController::class, 'exportarMd'])
            ->middleware('can:organigrama.view')
            ->name('export.md');

        // 1b. Mi Organigrama (vista ilustrativa de solo lectura encapsulada al alcance jerárquico del usuario)
        Route::get('/mi-estructura', [OrganigramaController::class, 'miEstructura'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('mi_estructura');
        Route::get('/api/mi-arbol', [OrganigramaController::class, 'miTreeData'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('mi_tree');
        Route::get('/exportar/mi-md', [OrganigramaController::class, 'exportarMiMd'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('mi_export_md');
        Route::get('/mi-organigrama/equipo/{area}', [OrganigramaController::class, 'miEquipo'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('mi_equipo');
        Route::post('/mi-organigrama/delegaciones', [OrganigramaController::class, 'guardarDelegacion'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('delegaciones.store');
        Route::delete('/mi-organigrama/delegaciones/{delegacion}', [OrganigramaController::class, 'revocarDelegacion'])
            ->middleware('can:organigrama.mi_estructura.view')
            ->name('delegaciones.destroy');

        // 2. Vistas dedicadas: Dependencias, Áreas, Puestos, Asignaciones e Importación
        Route::get('/dependencias', [OrganigramaAreasController::class, 'dependenciasIndex'])
            ->middleware('can:organigrama.areas.manage')
            ->name('dependencias.index');
        Route::get('/puestos', [OrganigramaAreasController::class, 'puestosIndex'])
            ->middleware('can:organigrama.areas.manage')
            ->name('puestos.index');
        Route::get('/asignaciones', [OrganigramaAreasController::class, 'asignacionesIndex'])
            ->middleware('can:organigrama.areas.manage')
            ->name('asignaciones.index');

        Route::prefix('importacion')->name('importacion.')->controller(OrganigramaImportacionController::class)->group(function () {
            Route::get('/', 'index')
                ->middleware('can:organigrama.edit')
                ->name('index');
            Route::post('/validar', 'validar')
                ->middleware(['can:organigrama.edit', 'organigrama.editable'])
                ->name('validar');
            Route::post('/aplicar', 'aplicar')
                ->middleware(['can:organigrama.edit', 'organigrama.editable'])
                ->name('aplicar');
            Route::get('/plantilla', 'descargarPlantilla')
                ->middleware('can:organigrama.edit')
                ->name('plantilla');
            Route::get('/plantilla-excel', 'descargarPlantillaExcel')
                ->middleware('can:organigrama.edit')
                ->name('plantilla_excel');
            Route::get('/demo', 'descargarDemo')
                ->middleware('can:organigrama.edit')
                ->name('demo');
        });

        // 3. Áreas y endpoints CRUD/DataTable de Dependencias, Áreas, Puestos y Asignaciones
        Route::prefix('areas')->name('areas.')->controller(OrganigramaAreasController::class)->group(function () {
            Route::get('/', 'index')
                ->middleware('can:organigrama.areas.manage')
                ->name('index');
            Route::get('/api/dependencias', 'dataDependencias')
                ->middleware('can:organigrama.areas.manage')
                ->name('dependencias.data');
            Route::get('/api/unidades', 'dataAreas')
                ->middleware('can:organigrama.areas.manage')
                ->name('unidades.data');
            Route::get('/api/puestos', 'dataPuestos')
                ->middleware('can:organigrama.areas.manage')
                ->name('puestos.data');
            Route::get('/api/asignaciones', 'dataAsignaciones')
                ->middleware('can:organigrama.areas.manage')
                ->name('asignaciones.data');
            Route::post('/dependencias', 'storeDependencia')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('dependencias.store');
            Route::put('/dependencias/{dependencia}', 'updateDependencia')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('dependencias.update');
            Route::delete('/dependencias/{dependencia}', 'destroyDependencia')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('dependencias.destroy');

            Route::post('/unidades', 'storeArea')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('unidades.store');
            Route::put('/unidades/{area}', 'updateArea')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('unidades.update');
            Route::delete('/unidades/{area}', 'destroyArea')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('unidades.destroy');

            Route::post('/puestos', 'storePuesto')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('puestos.store');
            Route::put('/puestos/{puesto}', 'updatePuesto')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('puestos.update');
            Route::delete('/puestos/{puesto}', 'destroyPuesto')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('puestos.destroy');

            Route::post('/asignaciones', 'storeAsignacion')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('asignaciones.store');
            Route::post('/asignaciones/intercambiar', 'intercambiarTitulares')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('asignaciones.swap');
            Route::put('/asignaciones/{asignacion}', 'updateAsignacion')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('asignaciones.update');
            Route::delete('/asignaciones/{asignacion}', 'destroyAsignacion')
                ->middleware(['can:organigrama.areas.manage', 'organigrama.editable'])
                ->name('asignaciones.destroy');
            Route::get('/asignaciones/{asignacionId}/documento', 'descargarDocumentoAsignacion')
                ->middleware('can:organigrama.view')
                ->name('asignaciones.documento');
            Route::post('/modo-asignaciones', 'actualizarModoAsignaciones')
                ->middleware(['can:system.config', 'organigrama.editable'])
                ->name('modo-asignaciones.update');
        });
    });

    // Vista Principal
    Route::get('/perfil', [ProfileController::class, 'edit'])
        ->middleware('can:edicion.perfil') // Mismo permiso
        ->name('profile.edit');

    // Procesadores por Sección
    Route::put('/perfil/basic', [ProfileController::class, 'updateBasic'])
        ->middleware('can:edicion.perfil')
        ->name('profile.update.basic');
    Route::put('/perfil/additional', [ProfileController::class, 'updateAdditional'])
        ->middleware('can:edicion.perfil')
        ->name('profile.update.additional');
    Route::put('/perfil/email', [ProfileController::class, 'updateEmail'])
        ->middleware('can:edicion.perfil')
        ->name('profile.update.email');
    Route::put('/perfil/password', [ProfileController::class, 'updatePassword'])
        ->middleware('can:edicion.perfil')
        ->name('profile.update.password');
    Route::put('/perfil/preferences', [ProfileController::class, 'updatePreferences'])
        ->middleware('can:edicion.perfil')
        ->name('profile.update.preferences');
    // Ruta de Exportación (Protegida con confirmación de contraseña)
    Route::get('/perfil/exportar-datos', [DataExportController::class, 'download'])
        ->middleware('password.confirm') 
        ->name('profile.export_data');
    // 1. Solicitud (Requiere confirmación de password)
    Route::get('/perfil/solicitar-datos', [DataExportController::class, 'requestExport'])
        ->middleware('password.confirm')
        ->name('profile.export_request');
    // 2. Descarga (Ruta firmada, no requiere password.confirm de nuevo, pero sí auth)
    Route::get('/perfil/descargar/{filename}', [DataExportController::class, 'downloadFile'])
        ->name('profile.export_download')
        ->middleware('signed');
    // Gestión de API Keys
    Route::post('/perfil/api-tokens', [ApiTokenController::class, 'store'])
        ->middleware('can:api.tokens.manage')
        ->name('profile.api_tokens.store');
    Route::delete('/perfil/api-tokens/{id}', [ApiTokenController::class, 'destroy'])
        ->middleware('can:api.tokens.manage')
        ->name('profile.api_tokens.destroy');

    // Módulo Transversal de Firma Electrónica (FEA / FAE)
    if (config('firma_electronica.routes.enabled', true)) {
        Route::prefix('admin/firma-electronica')->name('admin.firma-electronica.')->group(function () {
            Route::get('/configuracion', [FirmaElectronicaConfigController::class, 'index'])
                ->middleware('can:firma_electronica.config.view')
                ->name('config.index');
            Route::put('/configuracion', [FirmaElectronicaConfigController::class, 'update'])
                ->middleware('can:firma_electronica.config.edit')
                ->name('config.update');
            Route::post('/configuracion/ca-bundle', [FirmaElectronicaConfigController::class, 'storeCaBundle'])
                ->middleware('can:firma_electronica.config.edit')
                ->name('config.ca-bundle.store');
            Route::delete('/configuracion/ca-bundle', [FirmaElectronicaConfigController::class, 'destroyCaBundle'])
                ->middleware('can:firma_electronica.config.edit')
                ->name('config.ca-bundle.destroy');
            Route::post('/configuracion/probar-conexion', [FirmaElectronicaConfigController::class, 'probarConexion'])
                ->middleware('can:firma_electronica.config.test')
                ->name('config.test');

            Route::get('/registros', [FirmaElectronicaRegistroController::class, 'index'])
                ->middleware('can:firma_electronica.registros.view')
                ->name('registros.index');
            Route::post('/registros/{uuid}/verificar', [FirmaElectronicaRegistroController::class, 'verificar'])
                ->middleware('can:firma_electronica.registros.view')
                ->name('registros.verify');
        });

        Route::prefix('perfil/firma-electronica')
            ->name('firma-electronica.mis-certificados.')
            ->controller(MiCertificadoFirmaController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('can:firma_electronica.certificados.view')
                    ->name('index');
                Route::post('/certificados', 'store')
                    ->middleware('can:firma_electronica.certificados.manage')
                    ->name('store');
                Route::patch('/certificados/{certificado:uuid}/predeterminado', 'setDefault')
                    ->middleware('can:firma_electronica.certificados.manage')
                    ->name('default');
                Route::post('/certificados/{certificado:uuid}/verificar', 'verify')
                    ->middleware('can:firma_electronica.certificados.verify')
                    ->name('verify');
                Route::post('/certificados/{certificado:uuid}/probar-llave', 'testKey')
                    ->middleware('can:firma_electronica.certificados.verify')
                    ->name('test-key');
                Route::delete('/certificados/{certificado:uuid}', 'destroy')
                    ->middleware('can:firma_electronica.certificados.manage')
                    ->name('destroy');
            });

        $firmaPrefix = is_string(config('firma_electronica.routes.prefix'))
            ? trim((string) config('firma_electronica.routes.prefix'), '/')
            : 'firma-electronica';

        Route::prefix($firmaPrefix !== '' ? $firmaPrefix : 'firma-electronica')
            ->name('firma-electronica.')
            ->middleware('throttle:15,1')
            ->controller(FirmaElectronicaController::class)
            ->group(function () {
                Route::post('/previsualizar-certificado', 'previsualizarCertificado')
                    ->middleware('can:firma_electronica.sign')
                    ->name('preview');
                Route::post('/firmar', 'firmar')
                    ->middleware('can:firma_electronica.sign')
                    ->name('sign');
                Route::post('/verificar', 'verificar')
                    ->middleware('can:firma_electronica.verify')
                    ->name('verify');
            });
    }
});

Route::prefix('v1')->group(function () {
    
    // Endpoint para recibir notificaciones externas
    Route::post('/webhooks/receiver', [WebhookController::class, 'handle'])
        ->middleware([
            VerifyWebhookSignature::class, // 1. Verificar firma HMCA
            'auditar:webhook_received'     // 2. Guardar payload crudo en Mongo
        ])
        ->name('api.webhooks.receiver');

});

Route::fallback(function () {
    // Al entrar aquí, el middleware 'web' ya corrió, así que Auth funciona.
    return response()->view('errors.404', [], 404);
});
