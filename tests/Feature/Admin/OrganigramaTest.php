<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Exceptions\OrganigramaInmutableException;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Organigrama\MermaidOrganigramaImportService;
use App\Services\Organigrama\OrganigramaService;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\OrganigramaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrganigramaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private string $adminPassword = 'SecretPassword123!';
    private OrganigramaService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrganigramaService::ACTAS_DISK);

        $this->seed(CatalogoSeeder::class);
        $this->seed(OrganigramaSeeder::class);

        $catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

        $this->admin = Usuario::create([
            'usuario' => 'admin.org',
            'nombres' => 'Manuel',
            'apellido_paterno' => 'Aguado',
            'apellido_materno' => 'Test',
            'correo' => 'admin.org@institucion.gob.mx',
            'password' => Hash::make($this->adminPassword),
            'cat_status' => $catActivoId,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $rolAdmin = Role::where('name', 'Super Admin')->firstOrFail();
        $this->admin->roles()->attach($rolAdmin->id);

        $this->service = app(OrganigramaService::class);
    }

    public function test_flujo_borrador_a_version_definitiva_con_acta_y_password(): void
    {
        $this->assertFalse($this->service->existeVersionDefinitiva());
        $this->assertNull($this->service->versionVigente());

        // En modo borrador inicial NO exige contraseña
        $dep = $this->service->guardarDependencia([
            'codigo' => 'DEP-01',
            'siglas' => 'DG',
            'nombre' => 'Dependencia Central',
        ], $this->admin);

        $tipoDirGral = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $tipoDepto = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $tipoStaff = Catalogo::where('catalogo', 'TU_ASESORIA_STAFF')->firstOrFail();
        $puestoDir = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();
        $puestoJefe = PuestoCargo::where('codigo', 'JEFE-DEPTO')->firstOrFail();

        $areaRaiz = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => null,
            'tipo_unidad_id' => $tipoDirGral->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'DG-01',
            'siglas' => 'DG',
            'nombre' => 'Dirección General',
            'titular_usuario_id' => $this->admin->id,
            'titular_puesto_cargo_id' => $puestoDir->id,
        ], $this->admin);

        // Salto de nivel jerárquico: Nivel 3 dependiendo directamente de Nivel 1
        $areaNivel3 = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $areaRaiz->id,
            'tipo_unidad_id' => $tipoDepto->id,
            'nivel_jerarquico' => 3,
            'codigo' => 'DEPTO-TI',
            'siglas' => 'DTI',
            'nombre' => 'Departamento de TI',
            'titular_usuario_id' => $this->admin->id,
            'titular_puesto_cargo_id' => $puestoJefe->id,
        ], $this->admin);

        // Unidad tipo Staff / Asesoría
        $areaStaff = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $areaRaiz->id,
            'tipo_unidad_id' => $tipoStaff->id,
            'nivel_jerarquico' => 2,
            'codigo' => 'STAFF-JUR',
            'siglas' => 'AJ',
            'nombre' => 'Asesoría Jurídica',
        ], $this->admin);

        $borrador = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->assertSame('0.1', $borrador->numero_version);
        $this->assertSame(3, $borrador->nodos()->count());

        // Intento de emisión con contraseña incorrecta debe fallar y quedar auditado
        $actaPdfInvalida = UploadedFile::fake()->create('acta_2026.pdf', 120, 'application/pdf');
        try {
            $this->service->emitirVersionDefinitiva(
                borrador: $borrador,
                datosActa: ['acta_numero' => 'ACTA-01', 'acta_fecha' => '2026-12-08'],
                actaPdf: $actaPdfInvalida,
                actor: $this->admin,
                password: 'WrongPassword!'
            );
            $this->fail('Debió rechazar la emisión por contraseña incorrecta.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        $this->assertDatabaseHas('organigrama_auditoria', [
            'accion' => 'verificacion_password_fallida',
            'usuario_id' => $this->admin->id,
            'password_verificado' => false,
        ]);

        // Emisión válida con Acta PDF + contraseña correcta
        $actaPdf = UploadedFile::fake()->create('acta_oficial_2026.pdf', 200, 'application/pdf');
        $definitiva = $this->service->emitirVersionDefinitiva(
            borrador: $borrador->fresh(),
            datosActa: [
                'acta_numero' => 'ACTA-ORD-2026-01',
                'acta_fecha' => '2026-12-08',
                'observaciones' => 'Aprobada por Consejo Directivo',
            ],
            actaPdf: $actaPdf,
            actor: $this->admin,
            password: $this->adminPassword
        );

        $this->assertSame('1.0', $definitiva->numero_version);
        $this->assertSame(OrganigramaVersion::ESTADO_DEFINITIVA, $definitiva->estado);
        $this->assertTrue($definitiva->es_vigente);
        $this->assertNotNull($definitiva->acta_archivo_path);
        $this->assertSame(64, strlen((string) $definitiva->acta_archivo_sha256));
        $this->assertSame(64, strlen((string) $definitiva->hash_sha256));
        $this->assertIsArray($definitiva->snapshot_json);
        Storage::disk(OrganigramaService::ACTAS_DISK)->assertExists((string) $definitiva->acta_archivo_path);

        // Verificar contrato público de consultas
        $this->assertSame($definitiva->id, $this->service->versionVigente()?->id);
        $this->assertCount(3, $this->service->areasVigentes());

        $arbol = $this->service->obtenerArbolVigente();
        $this->assertCount(1, $arbol);
        $this->assertSame($areaRaiz->id, $arbol[0]['area_id']);
        $this->assertCount(2, $arbol[0]['hijos']);

        // Verificar titular y cadena de mando con salto de nivel (Nivel 3 -> Nivel 1)
        $titular = $this->service->obtenerTitularDeArea($areaNivel3->id);
        $this->assertNotNull($titular);
        $this->assertSame($this->admin->id, $titular['usuario_id']);
        $this->assertSame('Jefe(a) de Departamento', $titular['puesto']);

        $cadena = $this->service->obtenerCadenaDeMando($areaNivel3->id);
        $this->assertCount(2, $cadena);
        $this->assertSame($areaNivel3->id, $cadena[0]['area_id']);
        $this->assertSame(3, $cadena[0]['nivel_jerarquico']);
        $this->assertSame($areaRaiz->id, $cadena[1]['area_id']);
        $this->assertSame(1, $cadena[1]['nivel_jerarquico']);

        // Verificar áreas de usuario
        $areasUsuario = $this->service->obtenerAreasDeUsuario($this->admin->id);
        $this->assertCount(2, $areasUsuario);

        // Verificar que la unidad staff tiene es_staff = true
        $nodosDiagrama = $this->service->obtenerNodosPlanosParaDiagrama($definitiva);
        $staffNode = collect($nodosDiagrama)->firstWhere('area_id', $areaStaff->id);
        $this->assertTrue($staffNode['es_staff']);
    }

    public function test_inmutabilidad_estricta_de_versiones_definitivas_e_historicas(): void
    {
        $definitiva = $this->crearYEmitirVersionInicial();

        // 1. No se puede editar la versión definitiva a nivel de modelo
        $this->expectException(OrganigramaInmutableException::class);
        $definitiva->update(['observaciones' => 'Intento de alteración']);
    }

    public function test_no_se_pueden_modificar_nodos_ni_asignaciones_de_version_definitiva(): void
    {
        $definitiva = $this->crearYEmitirVersionInicial();
        /** @var OrganigramaNodo $nodo */
        $nodo = $definitiva->nodos()->firstOrFail();

        try {
            $nodo->update(['nivel_jerarquico' => 5]);
            $this->fail('Debió bloquear la edición de nodo en versión definitiva.');
        } catch (OrganigramaInmutableException) {
            $this->assertTrue(true);
        }

        /** @var OrganigramaAsignacion $asig */
        $asig = $definitiva->asignaciones()->firstOrFail();
        $this->expectException(OrganigramaInmutableException::class);
        $asig->delete();
    }

    public function test_rechaza_cambios_sin_password_tras_existir_version_definitiva_y_edita_en_borrador_nuevo(): void
    {
        $v1 = $this->crearYEmitirVersionInicial();
        $dep = Dependencia::firstOrFail();
        $tipoUnidad = Catalogo::where('catalogo', 'TU_DIRECCION')->firstOrFail();
        $raiz = Area::firstOrFail();

        // Sin contraseña debe rechazarse
        try {
            $this->service->guardarArea([
                'dependencia_id' => $dep->id,
                'area_padre_id' => $raiz->id,
                'tipo_unidad_id' => $tipoUnidad->id,
                'nivel_jerarquico' => 2,
                'codigo' => 'DIR-FIN',
                'nombre' => 'Dirección de Finanzas',
            ], $this->admin, null, null);
            $this->fail('Debió exigir contraseña tras existir versión definitiva.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        // Con contraseña válida crea borrador 1.1 sin alterar v1.0
        $nuevaArea = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $raiz->id,
            'tipo_unidad_id' => $tipoUnidad->id,
            'nivel_jerarquico' => 2,
            'codigo' => 'DIR-FIN',
            'nombre' => 'Dirección de Finanzas',
        ], $this->admin, null, $this->adminPassword);

        $borrador = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->assertSame('1.1', $borrador->numero_version);
        $this->assertSame(2, $borrador->nodos()->count());

        // v1.0 sigue intacta con 1 solo nodo
        $this->assertSame(1, $v1->fresh()->nodos()->count());
        $this->assertNotNull(Area::find($nuevaArea->id));

        // Emitir borrador 1.1 como v2.0 debe pasar v1.0 a histórica
        $acta2 = UploadedFile::fake()->create('acta_v2.pdf', 150, 'application/pdf');
        $v2 = $this->service->emitirVersionDefinitiva(
            borrador: $borrador,
            datosActa: ['acta_numero' => 'ACTA-2026-02', 'acta_fecha' => '2026-12-09'],
            actaPdf: $acta2,
            actor: $this->admin,
            password: $this->adminPassword
        );

        $this->assertSame('2.0', $v2->numero_version);
        $this->assertTrue($v2->es_vigente);

        $v1Refreshed = $v1->fresh();
        $this->assertSame(OrganigramaVersion::ESTADO_HISTORICA, $v1Refreshed->estado);
        $this->assertFalse($v1Refreshed->es_vigente);

        // Verificar que la auditoría registró password_verificado = true
        $this->assertTrue(
            OrganigramaAuditoria::where('accion', 'area_creada')
                ->where('password_verificado', true)
                ->exists()
        );
    }

    public function test_endpoints_http_del_modulo_responden_correctamente(): void
    {
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class]);

        $this->get(route('admin.organigrama.index'))->assertOk();
        $this->get(route('admin.organigrama.dependencias.index'))->assertOk();
        $this->get(route('admin.organigrama.areas.index'))->assertOk();
        $this->get(route('admin.organigrama.puestos.index'))->assertOk();
        $this->get(route('admin.organigrama.asignaciones.index'))->assertOk();
        $this->getJson(route('admin.organigrama.tree'))->assertOk()->assertJsonStructure(['version', 'nodos', 'requiere_password']);

        // Endpoints JSON de DataTables (búsqueda, paginación e historial)
        $dtStructure = ['data', 'totalCount', 'page', 'pageSize', 'totalPages'];
        $this->getJson(route('admin.organigrama.areas.puestos.data', ['search' => 'Director']))
            ->assertOk()
            ->assertJsonStructure($dtStructure);
        $this->getJson(route('admin.organigrama.areas.dependencias.data'))
            ->assertOk()
            ->assertJsonStructure($dtStructure);
        $this->getJson(route('admin.organigrama.areas.unidades.data'))
            ->assertOk()
            ->assertJsonStructure($dtStructure);
        $this->getJson(route('admin.organigrama.areas.asignaciones.data', ['historial' => 1]))
            ->assertOk()
            ->assertJsonStructure($dtStructure);

        $v1 = $this->crearYEmitirVersionInicial();
        $this->get(route('admin.organigrama.acta', $v1))
            ->assertOk()
            ->assertHeader('X-Acta-SHA256', (string) $v1->acta_archivo_sha256);
    }

    public function test_trazabilidad_historica_de_titulares_y_trayectoria_de_usuario(): void
    {
        $catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');
        $usuario2 = Usuario::create([
            'usuario' => 'titular.nuevo',
            'nombres' => 'Laura',
            'apellido_paterno' => 'Mendoza',
            'correo' => 'laura@ejemplo.com',
            'password' => Hash::make('Password123!'),
            'cat_status' => $catActivoId,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $dep = $this->service->guardarDependencia(['codigo' => 'DEP-H', 'nombre' => 'Dep Historial'], $this->admin);
        $tipoDir = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $tipoDepto = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $puestoDir = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();
        $puestoJefe = PuestoCargo::where('codigo', 'JEFE-DEPTO')->firstOrFail();

        $area1 = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'tipo_unidad_id' => $tipoDir->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'A-01',
            'nombre' => 'Dirección General',
        ], $this->admin);

        $area2 = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $area1->id,
            'tipo_unidad_id' => $tipoDepto->id,
            'nivel_jerarquico' => 2,
            'codigo' => 'A-02',
            'nombre' => 'Departamento Operativo',
        ], $this->admin);

        // 1. Admin inicia como titular de Área 1
        $this->service->guardarAsignacion([
            'area_id' => $area1->id,
            'usuario_id' => $this->admin->id,
            'puesto_cargo_id' => $puestoDir->id,
            'es_titular' => true,
            'fecha_inicio' => '2026-01-01',
        ], $this->admin);

        // 2. Laura releva a Admin como titular de Área 1 (cierra el periodo previo sin borrar es_titular)
        $this->service->guardarAsignacion([
            'area_id' => $area1->id,
            'usuario_id' => $usuario2->id,
            'puesto_cargo_id' => $puestoDir->id,
            'es_titular' => true,
            'fecha_inicio' => '2026-06-01',
        ], $this->admin);

        // 3. Admin pasa a Área 2 y luego concluye (baja lógica no volátil)
        $asigArea2 = $this->service->guardarAsignacion([
            'area_id' => $area2->id,
            'usuario_id' => $this->admin->id,
            'puesto_cargo_id' => $puestoJefe->id,
            'es_titular' => true,
            'fecha_inicio' => '2026-06-01',
        ], $this->admin);

        $this->service->eliminarAsignacion($asigArea2, $this->admin);

        // Historial de titulares de Área 1 debe conservar tanto a Admin como a Laura
        $historialTitulares = $this->service->obtenerHistorialDeArea($area1->id, true);
        $this->assertCount(2, $historialTitulares);
        $this->assertTrue($historialTitulares->contains('usuario_id', $this->admin->id));
        $this->assertTrue($historialTitulares->contains('usuario_id', $usuario2->id));

        // Trayectoria de Admin debe mostrar ambas áreas (Área 1 cerrada + Área 2 con baja lógica)
        $trayectoria = $this->service->obtenerTrayectoriaDeUsuario($this->admin->id);
        $this->assertCount(2, $trayectoria);
        $this->assertTrue($trayectoria->contains('area_id', $area1->id));
        $this->assertTrue($trayectoria->contains('area_id', $area2->id));
        $registroArea2 = $trayectoria->firstWhere('area_id', $area2->id);
        $this->assertNotNull($registroArea2['eliminado_en']);
        $this->assertNotNull($registroArea2['fecha_fin']);
    }

    public function test_importacion_mermaid_prueba_dry_run_y_aplicacion_en_borrador(): void
    {
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class]);

        // Vista y descarga de plantilla
        $this->get(route('admin.organigrama.importacion.index'))
            ->assertOk()
            ->assertSee('Descargar plantilla excel');
        $this->get(route('admin.organigrama.importacion.plantilla'))
            ->assertOk()
            ->assertSee('flowchart TD');
        $this->get(route('admin.organigrama.importacion.plantilla_excel'))
            ->assertOk()
            ->assertDownload('plantilla_organigrama.xlsx');

        /** @var MermaidOrganigramaImportService $importer */
        $importer = app(MermaidOrganigramaImportService::class);
        $plantilla = $importer->plantillaEjemplo()
            . "\n    %% ROL: Director Operativo | Rol creado automáticamente en importación\n"
            . "    %% USUARIO: luis.torres | Luis | Torres | Vega | luis.torres@ejemplo.com | Director Operativo\n"
            . "    %% ASIGNACION: DEV-01 | luis.torres@ejemplo.com | JEFE-DEPTO | titular | 2026-02-01\n";

        // 1. Prueba (Dry-Run) NO debe modificar la base de datos y debe detectar el rol nuevo
        $respDryRun = $this->postJson(route('admin.organigrama.importacion.validar'), [
            'contenido' => $plantilla,
        ])->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('summary.roles_nuevos', 1);

        $previewToken = (string) $respDryRun->json('preview_token');
        $this->assertNotEmpty($previewToken);
        $this->assertSame(0, Dependencia::count());
        $this->assertSame(0, Area::count());
        $this->assertDatabaseMissing('roles', ['name' => 'Director Operativo']);
        $this->assertDatabaseMissing('usuarios', ['correo' => 'ana.garcia@ejemplo.com']);

        // 2. Autorizar y aplicar al borrador (crea el rol nuevo y reutiliza el existente)
        $this->postJson(route('admin.organigrama.importacion.aplicar'), [
            'preview_token' => $previewToken,
        ])->assertOk()->assertJsonPath('borrador_version', '0.1');

        $this->assertDatabaseHas('dependencias', ['codigo' => 'DEP-01']);
        $this->assertDatabaseHas('areas', ['codigo' => 'DG-01']);
        $this->assertDatabaseHas('areas', ['codigo' => 'AJ-01']);
        $this->assertDatabaseHas('areas', ['codigo' => 'DEV-01']);
        $this->assertDatabaseHas('roles', ['name' => 'Director Operativo']);
        $this->assertDatabaseHas('usuarios', ['correo' => 'ana.garcia@ejemplo.com', 'must_change_password' => true]);
        $this->assertDatabaseHas('usuarios', ['correo' => 'luis.torres@ejemplo.com', 'must_change_password' => true]);

        $ana = Usuario::where('correo', 'ana.garcia@ejemplo.com')->firstOrFail();
        $luis = Usuario::where('correo', 'luis.torres@ejemplo.com')->firstOrFail();
        $this->assertTrue($ana->hasRole('Super Admin'));
        $this->assertTrue($luis->hasRole('Director Operativo'));
        $this->assertSame(3, OrganigramaAsignacion::count());

        // 2b. Exportar a Markdown (.md) y validar round-trip (re-importable sin errores)
        $respMd = $this->get(route('admin.organigrama.export.md'))
            ->assertOk()
            ->assertSee('```mermaid')
            ->assertSee('flowchart TD');
        preg_match('/```mermaid\s*(.*?)\s*```/s', (string) $respMd->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? '');
        $roundTrip = $importer->validar((string) ($matches[1] ?? ''));
        $this->assertTrue($roundTrip['valid'], json_encode($roundTrip['errors']));
        $this->assertSame(0, $roundTrip['summary']['errores']);

        // 3. Validación detecta errores con informe y campo 'solution' (cómo solventarlo)
        $mermaidInvalido = <<<'MMD'
flowchart TD
    subgraph DEP_ERR["DEP-ERR | Err"]
        A["A-1 | A | Area A | N1 | TIPO_INEXISTENTE"]
        B["B-1 | B | Area B | N2 | TU_DIRECCION"]
    end
    A --> B
    B --> A
MMD;
        $respInvalid = $this->postJson(route('admin.organigrama.importacion.validar'), [
            'contenido' => $mermaidInvalido,
        ])->assertOk()->assertJsonPath('valid', false);

        $firstError = $respInvalid->json('errors.0');
        $this->assertArrayHasKey('solution', $firstError);
        $this->assertNotEmpty($firstError['solution']);
    }

    public function test_opcion_c_modo_estricto_exige_nombramiento_pdf_y_modo_flexible_actualiza_en_vivo(): void
    {
        $v1 = $this->crearYEmitirVersionInicial();
        $area = Area::firstOrFail();
        $puesto = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();
        $catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

        $nuevoTitular = Usuario::create([
            'usuario' => 'nuevo.titular',
            'nombres' => 'Sofía',
            'apellido_paterno' => 'Ramírez',
            'correo' => 'sofia@ejemplo.com',
            'password' => Hash::make('Password123!'),
            'cat_status' => $catActivoId,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        // 1. MODO ESTRICTO (default): sin documento PDF de nombramiento debe rechazarse
        $this->assertFalse($this->service->asignacionesEnVivoHabilitadas());
        try {
            $this->service->guardarAsignacion([
                'area_id' => $area->id,
                'usuario_id' => $nuevoTitular->id,
                'puesto_cargo_id' => $puesto->id,
                'es_titular' => true,
            ], $this->admin, null, $this->adminPassword, null);
            $this->fail('En modo estricto debió exigir documento PDF de nombramiento.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('documento_pdf', $e->errors());
        }

        // Con Nombramiento PDF en S3 se guarda en borrador v1.1 sin alterar v1.0
        $nombramientoPdf = UploadedFile::fake()->create('nombramiento_sofia.pdf', 120, 'application/pdf');
        $asigEstricta = $this->service->guardarAsignacion([
            'area_id' => $area->id,
            'usuario_id' => $nuevoTitular->id,
            'puesto_cargo_id' => $puesto->id,
            'es_titular' => true,
            'documento_numero' => 'NOMB-2026-01',
            'documento_fecha' => '2026-12-08',
        ], $this->admin, null, $this->adminPassword, $nombramientoPdf);

        $this->assertNotSame($v1->id, $asigEstricta->organigrama_version_id);
        $this->assertNotNull($asigEstricta->documento_archivo_path);
        $this->assertSame(64, strlen((string) $asigEstricta->documento_archivo_sha256));
        Storage::disk($this->service->actasDisk())->assertExists((string) $asigEstricta->documento_archivo_path);

        // Descarga del nombramiento PDF desde S3
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.areas.asignaciones.documento', ['asignacionId' => $asigEstricta->id]))
            ->assertOk()
            ->assertHeader('X-Documento-SHA256', (string) $asigEstricta->documento_archivo_sha256);

        // 2. MODO FLEXIBLE: activar y cambiar titular EN VIVO sobre v1.0 sin exigir nombramiento PDF
        $this->service->actualizarModoAsignaciones(true, $this->admin, $this->adminPassword);
        $this->assertTrue($this->service->asignacionesEnVivoHabilitadas());

        $asigEnVivo = $this->service->guardarAsignacion([
            'area_id' => $area->id,
            'usuario_id' => $nuevoTitular->id,
            'puesto_cargo_id' => $puesto->id,
            'es_titular' => true,
        ], $this->admin, null, $this->adminPassword, null);

        $this->assertSame($v1->id, $asigEnVivo->organigrama_version_id);
        $titularActual = $this->service->obtenerTitularDeArea($area->id);
        $this->assertNotNull($titularActual);
        $this->assertSame($nuevoTitular->id, $titularActual['usuario_id']);
    }

    private function crearYEmitirVersionInicial(): OrganigramaVersion
    {
        $dep = $this->service->guardarDependencia([
            'codigo' => 'DEP-INIT',
            'siglas' => 'DI',
            'nombre' => 'Dependencia Inicial',
        ], $this->admin);

        $tipoDirGral = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $puestoDir = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();

        $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => null,
            'tipo_unidad_id' => $tipoDirGral->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'DG-INIT',
            'siglas' => 'DG',
            'nombre' => 'Dirección General Inicial',
            'titular_usuario_id' => $this->admin->id,
            'titular_puesto_cargo_id' => $puestoDir->id,
        ], $this->admin);

        $borrador = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $actaPdf = UploadedFile::fake()->create('acta_inicial.pdf', 100, 'application/pdf');

        return $this->service->emitirVersionDefinitiva(
            borrador: $borrador,
            datosActa: ['acta_numero' => 'ACTA-INIT-01', 'acta_fecha' => '2026-12-08'],
            actaPdf: $actaPdf,
            actor: $this->admin,
            password: $this->adminPassword
        );
    }
}
