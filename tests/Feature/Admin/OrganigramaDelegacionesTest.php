<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaDelegacion;
use App\Models\OrganigramaVersion;
use App\Models\Permission;
use App\Models\PuestoCargo;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaService;
use Database\Seeders\OrganigramaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganigramaDelegacionesTest extends TestCase
{
    use RefreshDatabase;

    private OrganigramaService $service;
    private Usuario $admin;
    private string $adminPwd = 'SecretAdmin123!';
    private int $catActivoId;

    private Usuario $titularLog;
    private Usuario $adscritoLog;
    private Usuario $otroAdscrito;
    private Usuario $titularHermana;

    private Area $aDir;
    private Area $aSubLog;
    private Area $aDist;
    private Area $aAlm;
    private Area $aSubRh;

    private Permission $permVer;
    private Permission $permResponder;
    private Permission $permAdminNoDelegable;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        $catPadre = Catalogo::create([
            'catalogo' => 'ESTATUS_USUARIO',
            'etiqueta' => 'Estatus Usuario',
            'activo' => 'true',
        ]);
        $catActivo = Catalogo::create([
            'catalogo' => 'USR_ACTIVO',
            'etiqueta' => 'Activo',
            'catalogo_padre_id' => $catPadre->id,
            'activo' => 'true',
        ]);
        $this->catActivoId = $catActivo->id;

        $catCfgPadre = Catalogo::create([
            'catalogo' => 'ESTATUS_CONFIG_USR',
            'etiqueta' => 'Estatus Config',
            'activo' => 'true',
        ]);
        Catalogo::create([
            'catalogo' => 'CFG_ACTIVO',
            'etiqueta' => 'Activo',
            'catalogo_padre_id' => $catCfgPadre->id,
            'activo' => 'true',
        ]);

        $this->seed(OrganigramaSeeder::class);

        $this->admin = $this->crearUsuario('admin.del', 'Admin', 'admindel@test.local', $this->adminPwd);
        $rolAdmin = Role::create(['name' => 'Super Admin Deleg', 'description' => 'Admin']);
        $rolAdmin->permissions()->sync(Permission::pluck('id')->all());
        $this->admin->roles()->attach($rolAdmin->id);

        $this->service = app(OrganigramaService::class);

        // Permisos delegables de prueba (simulan un módulo/package como Correspondencia)
        $this->permVer = Permission::create([
            'slug' => 'correspondencia.ver',
            'name' => 'Ver correspondencia',
            'module' => 'Correspondencia',
            'es_delegable' => true,
        ]);
        $this->permResponder = Permission::create([
            'slug' => 'correspondencia.responder',
            'name' => 'Responder correspondencia',
            'module' => 'Correspondencia',
            'es_delegable' => true,
        ]);
        $this->permAdminNoDelegable = Permission::create([
            'slug' => 'sistema.critico',
            'name' => 'Permiso crítico no delegable',
            'module' => 'Sistema',
            'es_delegable' => false,
        ]);

        $permMiOrg = Permission::where('slug', 'organigrama.mi_estructura.view')->firstOrFail();

        $rolTitular = Role::create(['name' => 'Titular Logística', 'description' => 'Titular']);
        $rolTitular->permissions()->sync([
            $permMiOrg->id,
            $this->permVer->id,
            $this->permResponder->id,
            $this->permAdminNoDelegable->id,
        ]);

        $rolAdscrito = Role::create(['name' => 'Adscrito Operativo', 'description' => 'Adscrito']);
        $rolAdscrito->permissions()->sync([$permMiOrg->id]);

        $this->titularLog = $this->crearUsuario('tit.log', 'TitularLog', 'tit.log@test.local');
        $this->titularLog->roles()->attach($rolTitular->id);

        $this->adscritoLog = $this->crearUsuario('ads.log', 'AdscritoLog', 'ads.log@test.local');
        $this->adscritoLog->roles()->attach($rolAdscrito->id);

        $this->otroAdscrito = $this->crearUsuario('ads.rh', 'AdscritoRH', 'ads.rh@test.local');
        $this->otroAdscrito->roles()->attach($rolAdscrito->id);

        $this->titularHermana = $this->crearUsuario('tit.rh', 'TitularRH', 'tit.rh@test.local');
        $this->titularHermana->roles()->attach($rolTitular->id);

        // Estructura oficial v1.0
        $dep = $this->service->guardarDependencia(['codigo' => 'DEP-D', 'nombre' => 'Operaciones'], $this->admin);
        $tDir = Catalogo::where('catalogo', 'TU_DIRECCION')->firstOrFail();
        $tSub = Catalogo::where('catalogo', 'TU_SUBDIRECCION')->firstOrFail();
        $tDep = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $pSub = PuestoCargo::where('codigo', 'SUBDIR')->firstOrFail();
        $pAna = PuestoCargo::where('codigo', 'ANALISTA')->firstOrFail();

        $this->aDir = $this->crearArea($dep->id, null, $tDir->id, 2, 'DIR-OPS', null, null);
        $this->aSubLog = $this->crearArea($dep->id, $this->aDir->id, $tSub->id, 3, 'SUB-LOG', $this->titularLog->id, $pSub->id);
        $this->aDist = $this->crearArea($dep->id, $this->aSubLog->id, $tDep->id, 4, 'DIST', null, null);
        $this->aAlm = $this->crearArea($dep->id, $this->aSubLog->id, $tDep->id, 4, 'ALM', null, null);
        $this->aSubRh = $this->crearArea($dep->id, $this->aDir->id, $tSub->id, 3, 'SUB-RH', $this->titularHermana->id, $pSub->id);

        $this->service->guardarAsignacion([
            'area_id' => $this->aSubLog->id,
            'usuario_id' => $this->adscritoLog->id,
            'puesto_cargo_id' => $pAna->id,
            'es_titular' => false,
        ], $this->admin);

        $this->service->guardarAsignacion([
            'area_id' => $this->aSubRh->id,
            'usuario_id' => $this->otroAdscrito->id,
            'puesto_cargo_id' => $pAna->id,
            'es_titular' => false,
        ], $this->admin);

        $borrador = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->service->emitirVersionDefinitiva(
            $borrador,
            ['acta_numero' => 'ACTA-DEL-01', 'acta_fecha' => '2026-12-09'],
            UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf'),
            $this->admin,
            $this->adminPwd
        );
    }

    public function test_titular_puede_delegar_alcance_y_permisos_a_adscrito(): void
    {
        // Antes de delegar: adscrito solo ve su área (SUB-LOG), no ve DIST ni ALM, ni tiene permisos
        $this->assertEqualsCanonicalizing(
            [$this->aSubLog->id],
            $this->service->obtenerAreasVisiblesParaUsuario($this->adscritoLog)
        );
        $this->assertFalse($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.responder', $this->aAlm->id));

        // Titular consulta su equipo vía HTTP
        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->getJson(route('admin.organigrama.mi_equipo', $this->aSubLog))
            ->assertOk()
            ->assertJsonPath('area.id', $this->aSubLog->id)
            ->assertJsonCount(1, 'equipo')
            ->assertJsonPath('equipo.0.usuario_id', $this->adscritoLog->id);

        // Titular otorga delegación sobre toda la rama
        $resp = $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->adscritoLog->id,
                'heredar_subarbol' => true,
                'areas_especificas_ids' => [],
                'permisos' => ['correspondencia.ver', 'correspondencia.responder'],
                'observaciones' => 'Apoyo operativo Logística',
            ])
            ->assertOk();

        $delegacionId = (int) $resp->json('delegacion.id');
        $this->assertGreaterThan(0, $delegacionId);

        // Adscrito ahora ve toda la rama y puede operar en ALM y DIST
        $this->assertEqualsCanonicalizing(
            [$this->aSubLog->id, $this->aDist->id, $this->aAlm->id],
            $this->service->obtenerAreasVisiblesParaUsuario($this->adscritoLog)
        );
        $this->assertTrue($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.responder', $this->aAlm->id));
        $this->assertTrue($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aDist->id));
        // Nunca ve área hermana
        $this->assertFalse($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aSubRh->id));

        // Auditoría registrada
        $this->assertTrue(
            OrganigramaAuditoria::where('accion', 'delegacion_otorgada')
                ->where('entidad_id', $delegacionId)
                ->exists()
        );
    }

    public function test_no_titular_no_puede_delegar_ni_ver_equipo(): void
    {
        $this->actingAs($this->adscritoLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->getJson(route('admin.organigrama.mi_equipo', $this->aSubLog))
            ->assertForbidden();

        $this->actingAs($this->titularHermana)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->adscritoLog->id,
                'heredar_subarbol' => true,
                'permisos' => ['correspondencia.ver'],
            ])
            ->assertForbidden();
    }

    public function test_bloquea_escalacion_de_privilegios_y_fuera_de_rama(): void
    {
        // 1. Intento de delegar permiso con es_delegable = false
        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->adscritoLog->id,
                'heredar_subarbol' => true,
                'permisos' => ['sistema.critico'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['permisos']);

        // 2. Intento de delegar un permiso delegable que el titular NO posee
        Permission::create([
            'slug' => 'finanzas.aprobar',
            'name' => 'Aprobar finanzas',
            'module' => 'Finanzas',
            'es_delegable' => true,
        ]);

        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->adscritoLog->id,
                'heredar_subarbol' => true,
                'permisos' => ['finanzas.aprobar'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['permisos']);

        // 3. Intento de delegar a usuario de área hermana
        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->otroAdscrito->id,
                'heredar_subarbol' => true,
                'permisos' => ['correspondencia.ver'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['usuario_delegado_id']);

        // 4. Intento de incluir área fuera de la rama del titular
        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $this->aSubLog->id,
                'usuario_delegado_id' => $this->adscritoLog->id,
                'heredar_subarbol' => true,
                'areas_especificas_ids' => [$this->aSubRh->id],
                'permisos' => ['correspondencia.ver'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['areas_especificas_ids']);
    }

    public function test_vigencia_temporal_revocacion_manual_y_reestructura_v2(): void
    {
        // 1. Vigencia vencida no otorga acceso
        $del = $this->service->guardarDelegacion($this->titularLog, [
            'area_origen_id' => $this->aSubLog->id,
            'usuario_delegado_id' => $this->adscritoLog->id,
            'heredar_subarbol' => true,
            'permisos' => ['correspondencia.ver'],
            'vigente_desde' => Carbon::today()->subDays(10)->toDateString(),
            'vigente_hasta' => Carbon::yesterday()->toDateString(),
        ]);

        $this->assertFalse($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aAlm->id));

        // 2. Reactivar vigencia y restringir a área específica ALM
        $del = $this->service->guardarDelegacion($this->titularLog, [
            'area_origen_id' => $this->aSubLog->id,
            'usuario_delegado_id' => $this->adscritoLog->id,
            'heredar_subarbol' => true,
            'areas_especificas_ids' => [$this->aAlm->id],
            'permisos' => ['correspondencia.ver'],
            'vigente_desde' => Carbon::today()->toDateString(),
            'vigente_hasta' => Carbon::today()->addDays(15)->toDateString(),
        ]);

        $this->assertTrue($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aAlm->id));
        $this->assertFalse($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aDist->id));

        // 3. Reestructura v2.0 mueve ALM a SUB-RH: el delegado pierde acceso automático a ALM
        $tDep = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $this->service->guardarArea([
            'dependencia_id' => $this->aAlm->dependencia_id,
            'area_padre_id' => $this->aSubRh->id,
            'tipo_unidad_id' => $tDep->id,
            'nivel_jerarquico' => 4,
            'codigo' => 'ALM',
            'nombre' => $this->aAlm->nombre,
        ], $this->admin, $this->aAlm, $this->adminPwd);

        $borrador2 = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->service->emitirVersionDefinitiva(
            $borrador2,
            ['acta_numero' => 'ACTA-DEL-02', 'acta_fecha' => '2026-12-10'],
            UploadedFile::fake()->create('acta2.pdf', 100, 'application/pdf'),
            $this->admin,
            $this->adminPwd
        );

        $this->assertFalse($this->service->usuarioPuedeEnArea($this->adscritoLog, 'correspondencia.ver', $this->aAlm->id));

        // 4. Revocación manual vía HTTP + auditoría
        $this->actingAs($this->titularLog)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->deleteJson(route('admin.organigrama.delegaciones.destroy', $del))
            ->assertOk();

        $this->assertSoftDeleted('organigrama_delegaciones', ['id' => $del->id]);
        $this->assertTrue(
            OrganigramaAuditoria::where('accion', 'delegacion_revocada')
                ->where('entidad_id', $del->id)
                ->exists()
        );
    }

    public function test_encargado_de_despacho_traslado_definitivo_e_intercambio_atomico_de_titulares(): void
    {
        $pSub = PuestoCargo::where('codigo', 'SUBDIR')->firstOrFail();

        // Activar Modo Flexible (cambios de personal en vivo sobre v1.0)
        $this->service->actualizarModoAsignaciones(true, $this->admin, $this->adminPwd);

        // 1. Encargado de despacho: titularLog asume también SUB-RH manteniendo SUB-LOG
        $this->service->guardarAsignacion([
            'area_id' => $this->aSubRh->id,
            'usuario_id' => $this->titularLog->id,
            'puesto_cargo_id' => $pSub->id,
            'es_titular' => true,
            'cerrar_titularidad_anterior' => false,
        ], $this->admin, null, $this->adminPwd);

        $this->assertEqualsCanonicalizing(
            [$this->aSubLog->id, $this->aDist->id, $this->aAlm->id, $this->aSubRh->id],
            $this->service->obtenerAreasVisiblesParaUsuario($this->titularLog)
        );

        // 2. Traslado definitivo: titularHermana toma SUB-RH cerrando titularidad de SUB-LOG? Primero devolvemos SUB-RH a titularHermana y probamos traslado de titularLog a SUB-RH cerrando SUB-LOG
        $this->service->guardarAsignacion([
            'area_id' => $this->aSubRh->id,
            'usuario_id' => $this->titularHermana->id,
            'puesto_cargo_id' => $pSub->id,
            'es_titular' => true,
            'cerrar_titularidad_anterior' => true,
        ], $this->admin, null, $this->adminPwd);

        // 3. Intercambio atómico (enroque) vía HTTP entre SUB-LOG (titularLog) y SUB-RH (titularHermana)
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->post(route('admin.organigrama.areas.asignaciones.swap'), [
                'area_a_id' => $this->aSubLog->id,
                'area_b_id' => $this->aSubRh->id,
                'password' => $this->adminPwd,
            ])
            ->assertRedirect(route('admin.organigrama.asignaciones.index'));

        // Ahora titularLog encabeza SUB-RH y titularHermana encabeza SUB-LOG (+ DIST + ALM)
        $this->assertEqualsCanonicalizing(
            [$this->aSubRh->id],
            $this->service->obtenerAreasVisiblesParaUsuario($this->titularLog)
        );
        $this->assertEqualsCanonicalizing(
            [$this->aSubLog->id, $this->aDist->id, $this->aAlm->id],
            $this->service->obtenerAreasVisiblesParaUsuario($this->titularHermana)
        );

        $this->assertTrue(
            OrganigramaAuditoria::where('accion', 'titulares_intercambiados')->exists()
        );
    }

    public function test_modo_flexible_actualiza_titular_desde_visor_sin_crear_borrador_ni_pedir_acta(): void
    {
        $this->service->actualizarModoAsignaciones(true, $this->admin, $this->adminPwd);
        $pSub = PuestoCargo::where('codigo', 'SUBDIR')->firstOrFail();

        $nodo = \App\Models\OrganigramaNodo::where('area_id', $this->aSubLog->id)->firstOrFail();

        // 1. Solo cambia titular_usuario_id -> aplica en vivo sobre v1.0 sin crear borrador
        $respVivo = $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.nodos.save'), [
                'area_id' => $this->aSubLog->id,
                'dependencia_id' => $this->aSubLog->dependencia_id,
                'area_padre_id' => $nodo->area_padre_id,
                'tipo_unidad_id' => $nodo->tipo_unidad_id,
                'nivel_jerarquico' => $nodo->nivel_jerarquico,
                'codigo' => $this->aSubLog->codigo,
                'siglas' => $this->aSubLog->siglas,
                'nombre' => $this->aSubLog->nombre,
                'titular_usuario_id' => $this->titularHermana->id,
                'titular_puesto_cargo_id' => $pSub->id,
                'password' => $this->adminPwd,
            ])
            ->assertOk()
            ->assertJsonPath('en_vivo', true);

        $this->assertNull($respVivo->json('borrador_id'));
        $this->assertEquals(0, OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->count());

        // 2. Cambia nombre (cambio estructural) -> sí crea borrador que requerirá Acta PDF
        $respEst = $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.nodos.save'), [
                'area_id' => $this->aSubLog->id,
                'dependencia_id' => $this->aSubLog->dependencia_id,
                'area_padre_id' => $nodo->area_padre_id,
                'tipo_unidad_id' => $nodo->tipo_unidad_id,
                'nivel_jerarquico' => $nodo->nivel_jerarquico,
                'codigo' => $this->aSubLog->codigo,
                'siglas' => $this->aSubLog->siglas,
                'nombre' => 'Subdirección de Logística Renombrada',
                'titular_usuario_id' => $this->titularHermana->id,
                'titular_puesto_cargo_id' => $pSub->id,
                'password' => $this->adminPwd,
            ])
            ->assertOk();

        $this->assertNotNull($respEst->json('borrador_id'));
        $this->assertEquals(1, OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->count());
    }

    private function crearUsuario(string $username, string $nombre, string $correo, string $pwd = 'Pass12345!'): Usuario
    {
        return Usuario::create([
            'usuario' => $username,
            'nombres' => $nombre,
            'apellido_paterno' => 'Prueba',
            'correo' => $correo,
            'password' => Hash::make($pwd),
            'cat_status' => $this->catActivoId,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
    }

    private function crearArea(
        int $depId,
        ?int $padreId,
        int $tipoId,
        int $nivel,
        string $codigo,
        ?int $titularId,
        ?int $puestoId
    ): Area {
        return $this->service->guardarArea([
            'dependencia_id' => $depId,
            'area_padre_id' => $padreId,
            'tipo_unidad_id' => $tipoId,
            'nivel_jerarquico' => $nivel,
            'codigo' => $codigo,
            'nombre' => "Area {$codigo}",
            'titular_usuario_id' => $titularId,
            'titular_puesto_cargo_id' => $puestoId,
        ], $this->admin);
    }
}
