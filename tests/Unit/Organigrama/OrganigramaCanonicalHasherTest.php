<?php

declare(strict_types=1);

namespace Tests\Unit\Organigrama;

use App\Models\Area;
use App\Models\Catalogo;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaCanonicalHasher;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganigramaCanonicalHasherTest extends TestCase
{
    use RefreshDatabase;

    private OrganigramaCanonicalHasher $hasher;
    private int $catActivoId;
    private Catalogo $tipoDirGral;
    private Catalogo $tipoDepto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogoSeeder::class);

        $this->catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

        $padreTipoUnidad = Catalogo::firstOrCreate(
            ['catalogo' => 'TIPO_UNIDAD', 'catalogo_id' => null],
            [
                'etiqueta' => 'Tipo de Unidad Administrativa',
                'activo' => 'true',
                'orden' => 1,
                'valor' => null,
            ]
        );

        $this->tipoDirGral = Catalogo::firstOrCreate(
            ['catalogo' => 'TU_DIRECCION_GENERAL'],
            [
                'catalogo_id' => $padreTipoUnidad->id,
                'etiqueta' => 'Dirección General',
                'valor' => 'normal',
                'activo' => 'true',
                'orden' => 1,
            ]
        );

        $this->tipoDepto = Catalogo::firstOrCreate(
            ['catalogo' => 'TU_DEPARTAMENTO'],
            [
                'catalogo_id' => $padreTipoUnidad->id,
                'etiqueta' => 'Departamento',
                'valor' => 'normal',
                'activo' => 'true',
                'orden' => 2,
            ]
        );

        $this->hasher = app(OrganigramaCanonicalHasher::class);
    }

    public function test_compute_current_hash_devuelve_null_sin_version_definitiva_vigente(): void
    {
        $this->assertNull($this->hasher->computeCurrentHash());
        $this->assertSame([], $this->hasher->resumenVersionesVigentes());

        // Crear un borrador NO debe producir un hash vigente
        OrganigramaVersion::create([
            'uuid' => '11111111-1111-4111-8111-111111111111',
            'numero_version' => '1.0-draft',
            'estado' => OrganigramaVersion::ESTADO_BORRADOR,
            'es_vigente' => false,
        ]);

        $this->assertNull($this->hasher->computeCurrentHash());
        $this->assertSame([], $this->hasher->resumenVersionesVigentes());
    }

    public function test_determinismo_esquema_canonico_orden_strcmp_tipos_estrictos_y_fechas_ymd(): void
    {
        // Insertar dependencias con UUIDs intencionalmente desordenados (b antes que a)
        $depB = Dependencia::create([
            'uuid' => 'bbbbbbbb-0000-4000-8000-000000000002',
            'codigo' => 'DEP-B',
            'siglas' => 'DB/2',
            'nombre' => 'Dirección de Planeación y Evaluación',
            'activo' => true,
        ]);

        $depA = Dependencia::create([
            'uuid' => 'aaaaaaaa-0000-4000-8000-000000000001',
            'codigo' => 'DEP-A',
            'siglas' => null,
            'nombre' => 'Secretaría Técnica / Jurídica',
            'activo' => false,
        ]);

        // Puestos desordenados
        $puestoZ = PuestoCargo::create([
            'uuid' => 'ffffffff-0000-4000-8000-000000000099',
            'codigo' => 'JEFE-TI',
            'nombre' => 'Jefe de Departamento TI',
            'nivel_sugerido' => 3,
            'activo' => true,
        ]);

        $puestoA = PuestoCargo::create([
            'uuid' => '11111111-0000-4000-8000-000000000011',
            'codigo' => 'DIR-GRAL',
            'nombre' => 'Director General',
            'nivel_sugerido' => 1,
            'activo' => true,
        ]);

        // Áreas con UUIDs desordenados
        $areaRaiz = Area::create([
            'uuid' => '99999999-0000-4000-8000-000000000009',
            'dependencia_id' => $depB->id,
            'tipo_unidad_id' => $this->tipoDirGral->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'DG-01',
            'siglas' => 'DG',
            'nombre' => 'Dirección General / Matriz',
            'activo' => true,
        ]);

        $areaHija = Area::create([
            'uuid' => '22222222-0000-4000-8000-000000000002',
            'dependencia_id' => $depB->id,
            'area_padre_id' => $areaRaiz->id,
            'tipo_unidad_id' => $this->tipoDepto->id,
            'nivel_jerarquico' => 2,
            'codigo' => 'DEPTO-01',
            'siglas' => null,
            'nombre' => 'Departamento de Innovación',
            'activo' => true,
        ]);

        $usuario = Usuario::create([
            'uuid' => 'cccccccc-0000-4000-8000-000000000033',
            'usuario' => 'titular.canon',
            'nombres' => 'Ana',
            'apellido_paterno' => 'López',
            'correo' => 'ana.lopez@institucion.gob.mx',
            'password' => Hash::make('Secret123!'),
            'cat_status' => $this->catActivoId,
            'must_change_password' => false,
        ]);

        // Versión histórica (NO debe aparecer en versiones_vigentes)
        OrganigramaVersion::create([
            'uuid' => '00000000-0000-4000-8000-000000000000',
            'dependencia_id' => $depB->id,
            'numero_version' => '0.9',
            'estado' => OrganigramaVersion::ESTADO_HISTORICA,
            'es_vigente' => false,
        ]);

        // Versión definitiva vigente en borrador temporal para poblar nodos y asignaciones
        $versionVigente = OrganigramaVersion::create([
            'uuid' => 'dddddddd-0000-4000-8000-000000000044',
            'dependencia_id' => $depB->id,
            'numero_version' => '1.0',
            'estado' => OrganigramaVersion::ESTADO_BORRADOR,
            'es_vigente' => false,
            'acta_numero' => 'ACTA-2026/01',
            'acta_fecha' => '2026-03-15',
            'acta_archivo_sha256' => str_repeat('a', 64),
        ]);

        OrganigramaNodo::create([
            'organigrama_version_id' => $versionVigente->id,
            'area_id' => $areaRaiz->id,
            'area_padre_id' => null,
            'nivel_jerarquico' => 1,
            'tipo_unidad_id' => $this->tipoDirGral->id,
            'orden' => 1,
        ]);

        OrganigramaNodo::create([
            'organigrama_version_id' => $versionVigente->id,
            'area_id' => $areaHija->id,
            'area_padre_id' => $areaRaiz->id,
            'nivel_jerarquico' => 2,
            'tipo_unidad_id' => $this->tipoDepto->id,
            'orden' => 2,
        ]);

        // Asignaciones activas con UUIDs desordenados
        OrganigramaAsignacion::create([
            'uuid' => 'eeee2222-0000-4000-8000-000000000002',
            'organigrama_version_id' => $versionVigente->id,
            'area_id' => $areaRaiz->id,
            'usuario_id' => $usuario->id,
            'puesto_cargo_id' => $puestoA->id,
            'es_titular' => true,
            'fecha_inicio' => '2026-01-10',
            'fecha_fin' => null,
            'documento_numero' => 'NOMB-001/2026',
            'documento_fecha' => '2026-01-05',
            'documento_archivo_sha256' => str_repeat('b', 64),
            'activo' => true,
        ]);

        OrganigramaAsignacion::create([
            'uuid' => 'eeee1111-0000-4000-8000-000000000001',
            'organigrama_version_id' => $versionVigente->id,
            'area_id' => $areaHija->id,
            'usuario_id' => $usuario->id,
            'puesto_cargo_id' => $puestoZ->id,
            'es_titular' => false,
            'fecha_inicio' => '2026-02-01',
            'fecha_fin' => '2026-12-31',
            'documento_numero' => null,
            'documento_fecha' => null,
            'documento_archivo_sha256' => null,
            'activo' => true,
        ]);

        // Asignación inactiva (NO debe incluirse en asignaciones_activas)
        OrganigramaAsignacion::create([
            'uuid' => 'eeee0000-0000-4000-8000-000000000000',
            'organigrama_version_id' => $versionVigente->id,
            'area_id' => $areaHija->id,
            'usuario_id' => $usuario->id,
            'puesto_cargo_id' => $puestoZ->id,
            'es_titular' => false,
            'activo' => false,
        ]);

        // Promover a definitiva vigente
        $versionVigente->estado = OrganigramaVersion::ESTADO_DEFINITIVA;
        $versionVigente->es_vigente = true;
        $versionVigente->save();

        $canonical = $this->hasher->buildCanonical(false);

        // Esquema y tipos estrictos
        $this->assertSame(1, $canonical['schema_version']);
        $this->assertFalse($canonical['asignaciones_en_vivo']);

        // Dependencias ordenadas ascendentemente por UUID (strcmp)
        $this->assertSame(
            ['aaaaaaaa-0000-4000-8000-000000000001', 'bbbbbbbb-0000-4000-8000-000000000002'],
            array_column($canonical['dependencias'], 'uuid')
        );
        $this->assertFalse($canonical['dependencias'][0]['activo']);
        $this->assertTrue($canonical['dependencias'][1]['activo']);
        $this->assertNull($canonical['dependencias'][0]['siglas']);
        $this->assertSame('DB/2', $canonical['dependencias'][1]['siglas']);

        // Puestos ordenados ascendentemente por UUID (strcmp)
        $this->assertSame(
            ['11111111-0000-4000-8000-000000000011', 'ffffffff-0000-4000-8000-000000000099'],
            array_column($canonical['puestos_cargos'], 'uuid')
        );
        $this->assertSame(1, $canonical['puestos_cargos'][0]['nivel_sugerido']);
        $this->assertSame(3, $canonical['puestos_cargos'][1]['nivel_sugerido']);

        // Solo 1 versión definitiva vigente (la histórica queda fuera)
        $this->assertCount(1, $canonical['versiones_vigentes']);
        $vCanon = $canonical['versiones_vigentes'][0];
        $this->assertSame('dddddddd-0000-4000-8000-000000000044', $vCanon['uuid']);
        $this->assertSame('2026-03-15', $vCanon['acta_fecha']);

        // Nodos ordenados por area_uuid ascendente
        $this->assertSame(
            ['22222222-0000-4000-8000-000000000002', '99999999-0000-4000-8000-000000000009'],
            array_column($vCanon['nodos'], 'area_uuid')
        );
        $this->assertSame('99999999-0000-4000-8000-000000000009', $vCanon['nodos'][0]['padre_area_uuid']);
        $this->assertNull($vCanon['nodos'][1]['padre_area_uuid']);
        $this->assertSame(2, $vCanon['nodos'][0]['nivel_jerarquico']);
        $this->assertSame(2, $vCanon['nodos'][0]['orden']);

        // Asignaciones activas ordenadas por uuid ascendente (inactiva excluida)
        $this->assertSame(
            ['eeee1111-0000-4000-8000-000000000001', 'eeee2222-0000-4000-8000-000000000002'],
            array_column($vCanon['asignaciones_activas'], 'uuid')
        );
        $this->assertSame('2026-02-01', $vCanon['asignaciones_activas'][0]['fecha_inicio']);
        $this->assertSame('2026-12-31', $vCanon['asignaciones_activas'][0]['fecha_fin']);
        $this->assertFalse($vCanon['asignaciones_activas'][0]['es_titular']);
        $this->assertTrue($vCanon['asignaciones_activas'][1]['es_titular']);
        $this->assertSame('2026-01-05', $vCanon['asignaciones_activas'][1]['documento_fecha']);

        // Hash determinista exacto con JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        $expectedHash = hash(
            'sha256',
            json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
        $computed = $this->hasher->hashCanonical($canonical);

        $this->assertSame($expectedHash, $computed);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $computed);

        // computeCurrentHash() coincide con hashCanonical(buildCanonical())
        $currentHash = $this->hasher->computeCurrentHash();
        $this->assertSame($this->hasher->hashCanonical($this->hasher->buildCanonical()), $currentHash);

        // Cambiar asignaciones_en_vivo altera el hash
        $hashEnVivo = $this->hasher->hashCanonical($this->hasher->buildCanonical(true));
        $this->assertNotSame($computed, $hashEnVivo);
    }

    public function test_resumen_versiones_vigentes_devuelve_lista_ordenada_por_uuid(): void
    {
        $dep1 = Dependencia::create([
            'uuid' => '11111111-aaaa-4000-8000-000000000001',
            'codigo' => 'DEP-1',
            'nombre' => 'Dependencia Uno',
            'activo' => true,
        ]);

        $dep2 = Dependencia::create([
            'uuid' => '22222222-bbbb-4000-8000-000000000002',
            'codigo' => 'DEP-2',
            'nombre' => 'Dependencia Dos',
            'activo' => true,
        ]);

        // Crear versión con UUID mayor primero
        OrganigramaVersion::create([
            'uuid' => 'ffffffff-2222-4000-8000-000000000002',
            'dependencia_id' => $dep2->id,
            'numero_version' => '2.0',
            'estado' => OrganigramaVersion::ESTADO_DEFINITIVA,
            'es_vigente' => true,
        ]);

        // Crear versión con UUID menor después
        OrganigramaVersion::create([
            'uuid' => 'aaaaaaaa-1111-4000-8000-000000000001',
            'dependencia_id' => $dep1->id,
            'numero_version' => '1.0',
            'estado' => OrganigramaVersion::ESTADO_DEFINITIVA,
            'es_vigente' => true,
        ]);

        // Versión histórica ignorada
        OrganigramaVersion::create([
            'uuid' => '00000000-0000-4000-8000-000000000000',
            'dependencia_id' => $dep1->id,
            'numero_version' => '0.5',
            'estado' => OrganigramaVersion::ESTADO_HISTORICA,
            'es_vigente' => false,
        ]);

        $resumen = $this->hasher->resumenVersionesVigentes();

        $this->assertSame([
            [
                'uuid' => 'aaaaaaaa-1111-4000-8000-000000000001',
                'dependencia_uuid' => '11111111-aaaa-4000-8000-000000000001',
                'numero_version' => '1.0',
            ],
            [
                'uuid' => 'ffffffff-2222-4000-8000-000000000002',
                'dependencia_uuid' => '22222222-bbbb-4000-8000-000000000002',
                'numero_version' => '2.0',
            ],
        ], $resumen);
    }
}
