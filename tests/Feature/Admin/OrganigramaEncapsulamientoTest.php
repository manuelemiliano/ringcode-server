<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Contracts\OrganigramaActor;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\OrganigramaVersion;
use App\Models\Permission;
use App\Models\PuestoCargo;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaService;
use App\Traits\AppliesOrganigramaScope;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\OrganigramaSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganigramaEncapsulamientoTest extends TestCase
{
    use RefreshDatabase;

    private OrganigramaService $service;
    private Usuario $admin;
    private string $adminPwd = 'AdminSecret123!';
    private int $catActivoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(OrganigramaService::class);
        Storage::fake($this->service->actasDisk());

        $this->seed(CatalogoSeeder::class);
        $this->seed(OrganigramaSeeder::class);

        $this->catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');
        $this->admin = $this->crearUsuario('admin.scope', 'Admin', 'admin.scope@test.local', $this->adminPwd);
        $rolAdmin = Role::where('name', 'Super Admin')->firstOrFail();
        $this->admin->roles()->attach($rolAdmin->id);

        Schema::create('test_documentos_scope', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('area_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('titulo');
            $table->timestamps();
        });
    }

    public function test_aislamiento_horizontal_herencia_vertical_staff_y_scope_eloquent(): void
    {
        $dep = $this->service->guardarDependencia(['codigo' => 'DEP-S', 'nombre' => 'Dep Scope'], $this->admin);
        $tDG = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $tDir = Catalogo::where('catalogo', 'TU_DIRECCION')->firstOrFail();
        $tSub = Catalogo::where('catalogo', 'TU_SUBDIRECCION')->firstOrFail();
        $tDep = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $tStaff = Catalogo::where('catalogo', 'TU_ASESORIA_STAFF')->firstOrFail();

        $pDG = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();
        $pDir = PuestoCargo::where('codigo', 'DIR-AREA')->firstOrFail();
        $pSub = PuestoCargo::where('codigo', 'SUBDIR')->firstOrFail();
        $pJefe = PuestoCargo::where('codigo', 'JEFE-DEPTO')->firstOrFail();
        $pAsesor = PuestoCargo::where('codigo', 'ASESOR')->firstOrFail();
        $pAnalista = PuestoCargo::where('codigo', 'ANALISTA')->firstOrFail();

        // Usuarios sin bypass global (rol operativo normal)
        $uDG = $this->crearUsuario('u.dg', 'DirGral', 'dg@test.local');
        $uStaff = $this->crearUsuario('u.staff', 'Asesor', 'staff@test.local');
        $uDir = $this->crearUsuario('u.dir', 'Director', 'dir@test.local');
        $uSub1 = $this->crearUsuario('u.sub1', 'Sub1', 'sub1@test.local');
        $uSub2 = $this->crearUsuario('u.sub2', 'Sub2', 'sub2@test.local');
        $uAnalistaSub1 = $this->crearUsuario('u.ana1', 'Analista1', 'ana1@test.local');
        $uDep1A = $this->crearUsuario('u.dep1a', 'Jefe1A', 'dep1a@test.local');

        // Estructura:
        // DG (N1) -> Staff (N2, staff), Dir (N2), DepDirecto (N4, salto de nivel)
        // Dir (N2) -> Sub1 (N3), Sub2 (N3)
        // Sub1 (N3) -> Dep1A (N4), Dep1B (N4, vacante)
        // Sub2 (N3) -> Dep2A (N4)
        $aDG = $this->crearArea($dep->id, null, $tDG->id, 1, 'DG', $uDG->id, $pDG->id);
        $aStaff = $this->crearArea($dep->id, $aDG->id, $tStaff->id, 2, 'STAFF', $uStaff->id, $pAsesor->id);
        $aDir = $this->crearArea($dep->id, $aDG->id, $tDir->id, 2, 'DIR', $uDir->id, $pDir->id);
        $aSalto = $this->crearArea($dep->id, $aDG->id, $tDep->id, 4, 'SALTO', null, null);
        $aSub1 = $this->crearArea($dep->id, $aDir->id, $tSub->id, 3, 'SUB1', $uSub1->id, $pSub->id);
        $aSub2 = $this->crearArea($dep->id, $aDir->id, $tSub->id, 3, 'SUB2', $uSub2->id, $pSub->id);
        $aDep1A = $this->crearArea($dep->id, $aSub1->id, $tDep->id, 4, 'DEP1A', $uDep1A->id, $pJefe->id);
        $aDep1B = $this->crearArea($dep->id, $aSub1->id, $tDep->id, 4, 'DEP1B', null, null); // vacante
        $aDep2A = $this->crearArea($dep->id, $aSub2->id, $tDep->id, 4, 'DEP2A', null, null);

        // Analista adscrito (NO titular) en Sub1
        $this->service->guardarAsignacion([
            'area_id' => $aSub1->id,
            'usuario_id' => $uAnalistaSub1->id,
            'puesto_cargo_id' => $pAnalista->id,
            'es_titular' => false,
        ], $this->admin);

        // Emitir v1.0
        $borrador = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->service->emitirVersionDefinitiva(
            $borrador,
            ['acta_numero' => 'ACTA-SCOPE-01', 'acta_fecha' => '2026-12-08'],
            UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf'),
            $this->admin,
            $this->adminPwd
        );

        // Crear un documento en cada área
        $docDG = TestDocumentoScope::create(['area_id' => $aDG->id, 'titulo' => 'Doc DG']);
        $docStaff = TestDocumentoScope::create(['area_id' => $aStaff->id, 'titulo' => 'Doc Staff']);
        $docSalto = TestDocumentoScope::create(['area_id' => $aSalto->id, 'titulo' => 'Doc Salto N4']);
        $docSub1 = TestDocumentoScope::create(['area_id' => $aSub1->id, 'titulo' => 'Doc Sub1', 'created_by' => $uAnalistaSub1->id]);
        $docDep1A = TestDocumentoScope::create(['area_id' => $aDep1A->id, 'titulo' => 'Doc Dep1A']);
        $docDep1B = TestDocumentoScope::create(['area_id' => $aDep1B->id, 'titulo' => 'Doc Dep1B Vacante']);
        $docSub2 = TestDocumentoScope::create(['area_id' => $aSub2->id, 'titulo' => 'Doc Sub2']);
        $docDep2A = TestDocumentoScope::create(['area_id' => $aDep2A->id, 'titulo' => 'Doc Dep2A']);

        // 1. Director General ve TODAS las áreas (incluyendo Staff, vacantes y salto de nivel N4)
        $this->assertCount(8, TestDocumentoScope::visiblePara($uDG)->get());
        $this->assertTrue($docSalto->esVisiblePara($uDG));

        // 2. Subdirección 1 ve Sub1 + Dep1A + Dep1B (vacante), pero NO ve Sub2, Dep2A, Staff ni DG
        $docsSub1 = TestDocumentoScope::visiblePara($uSub1)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$docSub1->id, $docDep1A->id, $docDep1B->id], $docsSub1);
        $this->assertFalse($docSub2->esVisiblePara($uSub1));
        $this->assertFalse($docDep2A->esVisiblePara($uSub1));
        $this->assertFalse($docDG->esVisiblePara($uSub1));

        // 3. Subdirección 2 ve Sub2 + Dep2A, y NO ve nada de Sub1 (aislamiento horizontal)
        $docsSub2 = TestDocumentoScope::visiblePara($uSub2)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$docSub2->id, $docDep2A->id], $docsSub2);
        $this->assertFalse($docSub1->esVisiblePara($uSub2));
        $this->assertFalse($docDep1A->esVisiblePara($uSub2));

        // 4. Unidad Staff solo ve su propia unidad (NO ve direcciones ni subdirecciones hermanas)
        $docsStaff = TestDocumentoScope::visiblePara($uStaff)->pluck('id')->all();
        $this->assertSame([$docStaff->id], $docsStaff);
        $this->assertFalse($docSub1->esVisiblePara($uStaff));

        // 5. Personal adscrito (no titular) en Sub1 solo ve Sub1, NO hereda Dep1A ni Dep1B
        $docsAnalista = TestDocumentoScope::visiblePara($uAnalistaSub1)->pluck('id')->all();
        $this->assertSame([$docSub1->id], $docsAnalista);
        $this->assertFalse($docDep1A->esVisiblePara($uAnalistaSub1));

        // 6. Super Admin con permiso 'organigrama.scope.all' tiene alcance global
        $this->assertCount(8, TestDocumentoScope::visiblePara($this->admin)->get());

        // 7. Jerarquía de mando (usuarioEsSuperiorDe)
        $this->assertTrue($this->service->usuarioEsSuperiorDe($uDG->id, $uSub1->id));
        $this->assertTrue($this->service->usuarioEsSuperiorDe($uSub1->id, $uDep1A->id));
        $this->assertTrue($this->service->usuarioEsSuperiorDe($uSub1->id, $uAnalistaSub1->id));
        $this->assertFalse($this->service->usuarioEsSuperiorDe($uSub1->id, $uSub2->id));
        $this->assertFalse($this->service->usuarioEsSuperiorDe($uDep1A->id, $uSub1->id));

        // 8. Reestructura v1.0 -> v2.0: mover Dep1A de Sub1 hacia Sub2 migra la visibilidad automáticamente
        $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $aSub2->id,
            'tipo_unidad_id' => $tDep->id,
            'nivel_jerarquico' => 4,
            'codigo' => 'DEP1A',
            'nombre' => 'Area DEP1A',
        ], $this->admin, $aDep1A, $this->adminPwd);

        $borrador2 = OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->firstOrFail();
        $this->service->emitirVersionDefinitiva(
            $borrador2,
            ['acta_numero' => 'ACTA-SCOPE-02', 'acta_fecha' => '2026-12-09'],
            UploadedFile::fake()->create('acta2.pdf', 100, 'application/pdf'),
            $this->admin,
            $this->adminPwd
        );

        $this->assertFalse($docDep1A->esVisiblePara($uSub1));
        $this->assertTrue($docDep1A->esVisiblePara($uSub2));

        // 9. Contrato OrganigramaActor (usuario de paquete externo con BD independiente)
        $actorExternoSub2 = new TestActorExterno(
            id: 'EXT-900',
            asignaciones: [['area_id' => $aSub2->id, 'es_titular' => true]],
            global: false
        );
        $docsExterno = TestDocumentoScope::visiblePara($actorExternoSub2)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$docSub2->id, $docDep2A->id, $docDep1A->id], $docsExterno);
        $this->assertFalse($docSub1->esVisiblePara($actorExternoSub2));

        // 10. Vista "Mi organigrama" (solo lectura encapsulada a la facción del usuario)
        $rolSoloMiOrg = Role::create(['name' => 'Solo Mi Organigrama', 'description' => 'Prueba encapsulamiento']);
        $permMiOrg = Permission::where('slug', 'organigrama.mi_estructura.view')->firstOrFail();
        $rolSoloMiOrg->permissions()->attach($permMiOrg->id);
        $uSub1->roles()->attach($rolSoloMiOrg->id);
        $uSub2->roles()->attach($rolSoloMiOrg->id);
        $uSub1->refresh();
        $uSub2->refresh();

        // Sub1 (tras v2.0 solo tiene Sub1 + Dep1B, NO Dep1A ni Sub2 ni DG)
        $this->actingAs($uSub1)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.mi_estructura'))
            ->assertOk()
            ->assertSee('Mi Organigrama');

        $respSub1 = $this->actingAs($uSub1)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->getJson(route('admin.organigrama.mi_tree'))
            ->assertOk();

        $idsSub1 = collect($respSub1->json('nodos'))->pluck('area_id')->all();
        $this->assertEqualsCanonicalizing([$aSub1->id, $aDep1B->id], $idsSub1);
        // Sub1 debe aparecer re-enraizada (parentId = null) en su vista personal
        $nodoSub1 = collect($respSub1->json('nodos'))->firstWhere('area_id', $aSub1->id);
        $this->assertNull($nodoSub1['parentId']);

        // Exportación MD personal NO debe filtrar áreas de Sub2 ni DG
        $this->actingAs($uSub1)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.mi_export_md'))
            ->assertOk()
            ->assertSee('SUB1')
            ->assertDontSee('SUB2')
            ->assertDontSee('Area DG');

        // Sub2 ve Sub2 + Dep2A + Dep1A (en v2.0), y NO ve Sub1
        $respSub2 = $this->actingAs($uSub2)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->getJson(route('admin.organigrama.mi_tree'))
            ->assertOk();
        $idsSub2 = collect($respSub2->json('nodos'))->pluck('area_id')->all();
        $this->assertEqualsCanonicalizing([$aSub2->id, $aDep2A->id, $aDep1A->id], $idsSub2);

        // 11. Switch "Organigrama completo" en Mi organigrama (información pública de solo lectura)
        $respSub1Completo = $this->actingAs($uSub1)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->getJson(route('admin.organigrama.mi_tree', ['alcance' => 'completo']))
            ->assertOk();
        $idsCompleto = collect($respSub1Completo->json('nodos'))->pluck('area_id')->all();
        $this->assertEqualsCanonicalizing(
            [$aDG->id, $aStaff->id, $aDir->id, $aSalto->id, $aSub1->id, $aDep1A->id, $aDep1B->id, $aSub2->id, $aDep2A->id],
            $idsCompleto
        );
        $this->assertEqualsCanonicalizing(
            [$aSub1->id, $aDep1B->id],
            $respSub1Completo->json('areas_propias_ids')
        );

        // Exportación MD en alcance=completo incluye todo el organigrama oficial
        $this->actingAs($uSub1)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.mi_export_md', ['alcance' => 'completo']))
            ->assertOk()
            ->assertSee('SUB1')
            ->assertSee('SUB2')
            ->assertSee('Area DG');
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

class TestDocumentoScope extends Model
{
    use AppliesOrganigramaScope;

    protected $table = 'test_documentos_scope';
    protected $fillable = ['area_id', 'created_by', 'titulo'];
}

class TestActorExterno implements OrganigramaActor
{
    /**
     * @param  array<int, array{area_id: int, es_titular: bool}>  $asignaciones
     */
    public function __construct(
        private readonly int|string $id,
        private readonly array $asignaciones,
        private readonly bool $global = false
    ) {
    }

    public function organigramaActorId(): int|string
    {
        return $this->id;
    }

    public function organigramaAsignacionesActivas(?int $versionId = null): array
    {
        return $this->asignaciones;
    }

    public function tieneAlcanceGlobalOrganigrama(?string $permisoBypass = 'organigrama.scope.all'): bool
    {
        return $this->global;
    }
}
