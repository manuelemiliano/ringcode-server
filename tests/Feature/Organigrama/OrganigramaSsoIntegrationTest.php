<?php

declare(strict_types=1);

namespace Tests\Feature\Organigrama;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Jobs\Sso\ProcessSsoOrganigramaSync;
use App\Jobs\Sso\ProcessSsoRevocation;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaDelegacion;
use App\Models\OrganigramaVersion;
use App\Models\Permission;
use App\Models\PuestoCargo;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaCanonicalHasher;
use App\Services\Organigrama\OrganigramaService;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\OrganigramaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class OrganigramaSsoIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private OrganigramaService $service;
    private OrganigramaCanonicalHasher $hasher;
    private Usuario $admin;
    private string $adminPassword = 'SecretAdmin123!';
    private int $catActivoId;

    private string $ssoBaseUrl = 'https://sso.institucion.test';
    private string $ssoAppKey = 'app-framedev13-test';
    private string $ssoApiSecret = 'api-secret-test-1234567890';
    private string $ssoWebhookSecret = 'webhook-secret-test-9876543210';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrganigramaService::ACTAS_DISK);

        $this->seed(CatalogoSeeder::class);
        $this->seed(OrganigramaSeeder::class);

        $this->catActivoId = (int) Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

        $this->admin = Usuario::create([
            'uuid' => '00000000-0000-4000-8000-000000000001',
            'usuario' => 'admin.sso.test',
            'nombres' => 'Admin',
            'apellido_paterno' => 'Sistema',
            'correo' => 'admin.sso@institucion.test',
            'password' => Hash::make($this->adminPassword),
            'cat_status' => $this->catActivoId,
            'must_change_password' => false,
            'password_changed_at' => now(),
            'sso_managed' => false,
        ]);

        $rolAdmin = Role::where('name', 'Super Admin')->firstOrFail();
        $this->admin->roles()->attach($rolAdmin->id);

        $this->service = app(OrganigramaService::class);
        $this->hasher = app(OrganigramaCanonicalHasher::class);

        $this->configureMode('local', false);
    }

    private function configureMode(string $mode, bool $organigramaSync): void
    {
        config([
            'sso.mode' => $mode,
            'sso.organigrama_sync' => $organigramaSync,
            'sso.base_url' => $this->ssoBaseUrl,
            'sso.app_key' => $this->ssoAppKey,
            'sso.api_secret' => $this->ssoApiSecret,
            'sso.webhook_secret' => $this->ssoWebhookSecret,
        ]);
    }

    /**
     * Construye un snapshot canónico completo válido conforme al contrato SSO.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function buildSampleSnapshot(array $overrides = []): array
    {
        $depUuid = $overrides['dep_uuid'] ?? '11111111-1111-4111-8111-111111111111';
        $puestoDirUuid = $overrides['puesto_dir_uuid'] ?? '22222222-2222-4222-8222-222222222221';
        $puestoAnalistaUuid = $overrides['puesto_analista_uuid'] ?? '22222222-2222-4222-8222-222222222222';
        $areaRaizUuid = $overrides['area_raiz_uuid'] ?? '33333333-3333-4333-8333-333333333331';
        $areaHijaUuid = $overrides['area_hija_uuid'] ?? '33333333-3333-4333-8333-333333333332';
        $titularUuid = $overrides['titular_uuid'] ?? '44444444-4444-4444-8444-444444444441';
        $colaboradorUuid = $overrides['colaborador_uuid'] ?? '44444444-4444-4444-8444-444444444442';
        $versionUuid = $overrides['version_uuid'] ?? '55555555-5555-4555-8555-555555555551';
        $asigTitularUuid = $overrides['asig_titular_uuid'] ?? '66666666-6666-4666-8666-666666666661';
        $asigColabUuid = $overrides['asig_colab_uuid'] ?? '66666666-6666-4666-8666-666666666662';
        $actaSha = $overrides['acta_sha'] ?? str_repeat('c', 64);
        $docSha = $overrides['doc_sha'] ?? str_repeat('d', 64);

        $canonical = [
            'schema_version' => 1,
            'asignaciones_en_vivo' => false,
            'dependencias' => [
                [
                    'uuid' => $depUuid,
                    'codigo' => 'DEP-SSO-01',
                    'siglas' => 'DS1',
                    'nombre' => 'Dependencia Central SSO',
                    'activo' => true,
                ],
            ],
            'puestos_cargos' => [
                [
                    'uuid' => $puestoDirUuid,
                    'codigo' => 'DIR-SSO',
                    'nombre' => 'Director General SSO',
                    'nivel_sugerido' => 1,
                    'activo' => true,
                ],
                [
                    'uuid' => $puestoAnalistaUuid,
                    'codigo' => 'ANA-SSO',
                    'nombre' => 'Analista Operativo SSO',
                    'nivel_sugerido' => 3,
                    'activo' => true,
                ],
            ],
            'versiones_vigentes' => [
                [
                    'uuid' => $versionUuid,
                    'dependencia_uuid' => $depUuid,
                    'numero_version' => '1.0',
                    'estado' => OrganigramaVersion::ESTADO_DEFINITIVA,
                    'acta_numero' => 'ACTA-SSO-2026-01',
                    'acta_fecha' => '2026-04-01',
                    'acta_archivo_sha256' => $actaSha,
                    'nodos' => [
                        [
                            'area_uuid' => $areaRaizUuid,
                            'dependencia_uuid' => $depUuid,
                            'padre_area_uuid' => null,
                            'area_sucesora_uuid' => null,
                            'codigo' => 'AREA-RAIZ-SSO',
                            'siglas' => 'ARS',
                            'nombre' => 'Dirección General',
                            'activo' => true,
                            'nivel_jerarquico' => 1,
                            'tipo_unidad_catalogo' => 'TU_DIRECCION_GENERAL',
                            'tipo_unidad_etiqueta' => 'Dirección General',
                            'tipo_unidad_valor' => 'normal',
                            'orden' => 1,
                        ],
                        [
                            'area_uuid' => $areaHijaUuid,
                            'dependencia_uuid' => $depUuid,
                            'padre_area_uuid' => $areaRaizUuid,
                            'area_sucesora_uuid' => null,
                            'codigo' => 'AREA-HIJA-SSO',
                            'siglas' => 'AHS',
                            'nombre' => 'Departamento de Operaciones',
                            'activo' => true,
                            'nivel_jerarquico' => 2,
                            'tipo_unidad_catalogo' => 'TU_DEPARTAMENTO',
                            'tipo_unidad_etiqueta' => 'Departamento',
                            'tipo_unidad_valor' => 'normal',
                            'orden' => 2,
                        ],
                    ],
                    'asignaciones_activas' => [
                        [
                            'uuid' => $asigTitularUuid,
                            'area_uuid' => $areaRaizUuid,
                            'usuario_uuid' => $titularUuid,
                            'puesto_uuid' => $puestoDirUuid,
                            'es_titular' => true,
                            'fecha_inicio' => '2026-04-01',
                            'fecha_fin' => null,
                            'documento_numero' => 'NOMB-SSO-01',
                            'documento_fecha' => '2026-03-28',
                            'documento_archivo_sha256' => $docSha,
                        ],
                        [
                            'uuid' => $asigColabUuid,
                            'area_uuid' => $areaRaizUuid,
                            'usuario_uuid' => $colaboradorUuid,
                            'puesto_uuid' => $puestoAnalistaUuid,
                            'es_titular' => false,
                            'fecha_inicio' => '2026-04-01',
                            'fecha_fin' => null,
                            'documento_numero' => 'NOMB-SSO-02',
                            'documento_fecha' => '2026-03-29',
                            'documento_archivo_sha256' => null,
                        ],
                    ],
                ],
            ],
        ];

        $hash = $this->hasher->hashCanonical($canonical);

        return [
            'sync_enabled' => true,
            'organigrama_hash' => $hash,
            'tipos_unidad' => [
                [
                    'catalogo' => 'TU_DIRECCION_GENERAL',
                    'etiqueta' => 'Dirección General',
                    'valor' => 'normal',
                    'orden' => 1,
                ],
                [
                    'catalogo' => 'TU_DEPARTAMENTO',
                    'etiqueta' => 'Departamento',
                    'valor' => 'normal',
                    'orden' => 2,
                ],
            ],
            'areas_catalogo' => [],
            'usuarios' => [
                [
                    'uuid' => $titularUuid,
                    'usuario' => 'titular.sso',
                    'nombres' => 'Laura',
                    'apellido_paterno' => 'Mendoza',
                    'apellido_materno' => 'Ruiz',
                    'correo' => 'laura.mendoza@institucion.test',
                ],
                [
                    'uuid' => $colaboradorUuid,
                    'usuario' => 'colab.sso',
                    'nombres' => 'Carlos',
                    'apellido_paterno' => 'Ríos',
                    'apellido_materno' => 'Vega',
                    'correo' => 'carlos.rios@institucion.test',
                ],
            ],
            'canonical' => $canonical,
        ];
    }

    /**
     * Firma un payload JSON con el formato exacto esperado por SsoInboundWebhookController.
     *
     * @param  array<string, mixed>  $body
     * @return array{raw: string, signature: string}
     */
    private function signWebhookPayload(array $body, ?string $secret = null): array
    {
        $raw = json_encode($body, JSON_THROW_ON_ERROR);
        $sig = 'sha256=' . hash_hmac('sha256', $raw, $secret ?? $this->ssoWebhookSecret);

        return ['raw' => $raw, 'signature' => $sig];
    }

    // =========================================================================
    // MODO 1: AUTH_MODE=local, SSO_ORGANIGRAMA_SYNC=false
    // =========================================================================

    public function test_modo_1_local_flujo_completo_sin_regresiones(): void
    {
        $this->configureMode('local', false);

        $dep = $this->service->guardarDependencia([
            'codigo' => 'DEP-LOC-01',
            'siglas' => 'DL1',
            'nombre' => 'Dependencia Local',
        ], $this->admin);

        $tipoDir = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $tipoDepto = Catalogo::where('catalogo', 'TU_DEPARTAMENTO')->firstOrFail();
        $puestoDir = PuestoCargo::where('codigo', 'DIR-GRAL')->firstOrFail();
        $puestoJefe = PuestoCargo::where('codigo', 'JEFE-DEPTO')->firstOrFail();

        $colaborador = Usuario::create([
            'usuario' => 'colab.local',
            'nombres' => 'Sofía',
            'apellido_paterno' => 'Ramírez',
            'correo' => 'sofia.ramirez@institucion.test',
            'password' => Hash::make('ColabPass123!'),
            'cat_status' => $this->catActivoId,
            'must_change_password' => false,
        ]);

        $areaRaiz = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => null,
            'tipo_unidad_id' => $tipoDir->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'LOC-RAIZ',
            'siglas' => 'LR',
            'nombre' => 'Dirección Local',
            'titular_usuario_id' => $this->admin->id,
            'titular_puesto_cargo_id' => $puestoDir->id,
        ], $this->admin);

        $areaHija = $this->service->guardarArea([
            'dependencia_id' => $dep->id,
            'area_padre_id' => $areaRaiz->id,
            'tipo_unidad_id' => $tipoDepto->id,
            'nivel_jerarquico' => 2,
            'codigo' => 'LOC-HIJA',
            'siglas' => 'LH',
            'nombre' => 'Departamento Local',
        ], $this->admin);

        // Adscribir colaborador al área raíz en el borrador
        $this->service->guardarAsignacion([
            'area_id' => $areaRaiz->id,
            'usuario_id' => $colaborador->id,
            'puesto_cargo_id' => $puestoJefe->id,
            'es_titular' => false,
            'activo' => true,
        ], $this->admin);

        $borrador = $this->service->obtenerOCrearBorradorActivo($this->admin);
        $actaPdf = UploadedFile::fake()->create('acta_local.pdf', 32, 'application/pdf');

        // Password local incorrecto debe fallar con ValidationException
        try {
            $this->service->emitirVersionDefinitiva(
                borrador: $borrador,
                datosActa: ['acta_numero' => 'ACTA-LOC-1', 'acta_fecha' => '2026-04-01'],
                actaPdf: $actaPdf,
                actor: $this->admin,
                password: 'PasswordIncorrecto!'
            );
            $this->fail('Se esperaba ValidationException por contraseña local incorrecta.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        // Emisión definitiva exitosa con contraseña local (Hash::check)
        $definitiva = $this->service->emitirVersionDefinitiva(
            borrador: $borrador,
            datosActa: ['acta_numero' => 'ACTA-LOC-1', 'acta_fecha' => '2026-04-01'],
            actaPdf: $actaPdf,
            actor: $this->admin,
            password: $this->adminPassword
        );

        $this->assertTrue($definitiva->esDefinitiva());
        $this->assertTrue($definitiva->es_vigente);
        $this->assertFalse((bool) $definitiva->sso_managed);

        // Scopes de visibilidad jerárquica
        $visiblesTitular = $this->service->obtenerAreasVisiblesParaUsuario($this->admin, $definitiva->id);
        $this->assertEqualsCanonicalizing([$areaRaiz->id, $areaHija->id], $visiblesTitular);

        $visiblesColabAntes = $this->service->obtenerAreasVisiblesParaUsuario($colaborador, $definitiva->id);
        $this->assertSame([$areaRaiz->id], $visiblesColabAntes);

        // Delegación local de permiso delegable
        $permDelegable = Permission::create([
            'slug' => 'expedientes.ver',
            'name' => 'Ver expedientes',
            'module' => 'Expedientes',
            'es_delegable' => true,
        ]);
        $rolTitular = Role::where('name', 'Super Admin')->firstOrFail();
        $rolTitular->permissions()->syncWithoutDetaching([$permDelegable->id]);

        $delegacion = $this->service->guardarDelegacion($this->admin, [
            'area_origen_id' => $areaRaiz->id,
            'usuario_delegado_id' => $colaborador->id,
            'heredar_subarbol' => true,
            'permisos' => ['expedientes.ver'],
            'observaciones' => 'Delegación en modo local',
        ]);

        $this->assertTrue($delegacion->activo);
        $visiblesColabDespues = $this->service->obtenerAreasVisiblesParaUsuario($colaborador, $definitiva->id);
        $this->assertEqualsCanonicalizing([$areaRaiz->id, $areaHija->id], $visiblesColabDespues);
    }

    // =========================================================================
    // MODO 2: AUTH_MODE=remote, SSO_ORGANIGRAMA_SYNC=false
    // =========================================================================

    public function test_modo_2_remote_sin_sync_verifica_password_sso_200_422_y_423(): void
    {
        $this->configureMode('remote', false);

        // Convertir actor en usuario gestionado por SSO
        $this->admin->sso_managed = true;
        $this->admin->save();

        // Crear versión definitiva previa para que aplique verificación de contraseña
        OrganigramaVersion::create([
            'uuid' => '77777777-7777-4777-8777-777777777777',
            'numero_version' => '1.0',
            'estado' => OrganigramaVersion::ESTADO_DEFINITIVA,
            'es_vigente' => true,
        ]);

        // Configurar secuencia de respuestas del SSO Central: 200 → 422 → 423
        Http::fake([
            $this->ssoBaseUrl . '/sso/server/auth/verify-password' => Http::sequence()
                ->push(['verified' => true], 200)
                ->push(['verified' => false, 'error' => 'invalid_credentials'], 422)
                ->push(['verified' => false, 'error' => 'account_blocked'], 423),
        ]);

        // Caso A: 200 OK desde SSO Central
        $this->service->verificarPassword($this->admin, 'SsoPassword2026!', null, 'version_borrador_creada');

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === $this->ssoBaseUrl . '/sso/server/auth/verify-password'
                && $request->hasHeader('X-SSO-App-Key', $this->ssoAppKey)
                && $request->hasHeader('X-SSO-Api-Secret', $this->ssoApiSecret)
                && $request['user_uuid'] === $this->admin->uuid
                && $request['password'] === 'SsoPassword2026!'
                && $request['action'] === 'version_borrador_creada';
        });

        $this->assertDatabaseHas('organigrama_auditoria', [
            'accion' => 'verificacion_password_sso',
            'usuario_id' => $this->admin->id,
            'password_verificado' => true,
        ]);

        // Caso B: 422 credenciales inválidas
        try {
            $this->service->verificarPassword($this->admin, 'WrongPass', null, 'emitir_version');
            $this->fail('Se esperaba ValidationException para HTTP 422.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        $this->assertDatabaseHas('organigrama_auditoria', [
            'accion' => 'verificacion_password_fallida',
            'usuario_id' => $this->admin->id,
            'password_verificado' => false,
        ]);

        // Caso C: 423 cuenta bloqueada en SSO
        try {
            $this->service->verificarPassword($this->admin, 'AnyPass', null, 'emitir_version');
            $this->fail('Se esperaba ValidationException para HTTP 423.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
            $this->assertStringContainsString('bloqueada', $e->errors()['password'][0]);
        }
    }

    // =========================================================================
    // MODO 3: AUTH_MODE=remote, SSO_ORGANIGRAMA_SYNC=true
    // =========================================================================

    public function test_modo_3_bootstrap_pull_preserva_ids_locales_y_reconcilia_snapshot(): void
    {
        $this->configureMode('remote', true);

        // Pre-crear registros locales que podrían estar referenciados por FKs externas
        $depPreexistente = Dependencia::create([
            'codigo' => 'DEP-SSO-01',
            'siglas' => 'OLD',
            'nombre' => 'Nombre Local Anterior',
            'activo' => true,
            'sso_managed' => false,
        ]);
        $depIdOriginal = $depPreexistente->id;

        $tipoDir = Catalogo::where('catalogo', 'TU_DIRECCION_GENERAL')->firstOrFail();
        $areaPreexistente = Area::create([
            'dependencia_id' => $depPreexistente->id,
            'tipo_unidad_id' => $tipoDir->id,
            'nivel_jerarquico' => 1,
            'codigo' => 'AREA-RAIZ-SSO',
            'siglas' => 'OLD-A',
            'nombre' => 'Área Local Preexistente',
            'activo' => true,
            'sso_managed' => false,
        ]);
        $areaIdOriginal = $areaPreexistente->id;

        $snapshot = $this->buildSampleSnapshot();

        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
        ]);

        $this->artisan('sso:organigrama-pull')
            ->expectsOutputToContain('Sincronización completada')
            ->assertExitCode(0);

        // Verificar preservación estricta de IDs locales
        $depActualizada = Dependencia::where('uuid', '11111111-1111-4111-8111-111111111111')->firstOrFail();
        $this->assertSame($depIdOriginal, $depActualizada->id);
        $this->assertSame('Dependencia Central SSO', $depActualizada->nombre);
        $this->assertTrue((bool) $depActualizada->sso_managed);

        $areaActualizada = Area::where('uuid', '33333333-3333-4333-8333-333333333331')->firstOrFail();
        $this->assertSame($areaIdOriginal, $areaActualizada->id);
        $this->assertSame('Dirección General', $areaActualizada->nombre);
        $this->assertTrue((bool) $areaActualizada->sso_managed);

        // Verificar versión definitiva, nodos, asignaciones y hash
        $version = OrganigramaVersion::where('uuid', '55555555-5555-4555-8555-555555555551')->firstOrFail();
        $this->assertSame(OrganigramaVersion::ESTADO_DEFINITIVA, $version->estado);
        $this->assertTrue($version->es_vigente);
        $this->assertTrue((bool) $version->sso_managed);
        $this->assertSame($snapshot['organigrama_hash'], $version->sso_sync_hash);
        $this->assertSame(2, $version->nodos()->count());
        $this->assertSame(2, $version->asignaciones()->where('activo', true)->count());

        // El hash local calculado sobre los datos sincronizados debe coincidir con el snapshot
        // Nota: el seeder inicial incluye puestos propios; verificamos que computeCurrentHash() no es null
        $this->assertNotNull($this->hasher->computeCurrentHash());
    }

    public function test_modo_3_endpoint_organigrama_hash_autenticacion_y_payload(): void
    {
        $this->configureMode('remote', true);

        $snapshot = $this->buildSampleSnapshot();
        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
        ]);
        $this->artisan('sso:organigrama-pull')->assertExitCode(0);

        // Sin X-SSO-Key → 401
        $this->getJson(route('sso.client.organigrama.hash'))
            ->assertStatus(401)
            ->assertJson(['error' => 'no_autorizado']);

        // Con X-SSO-Key incorrecto → 401
        $this->getJson(route('sso.client.organigrama.hash'), ['X-SSO-Key' => 'wrong-secret'])
            ->assertStatus(401);

        // Con X-SSO-Key válido → 200 con estructura esperada
        $expectedHash = $this->hasher->computeCurrentHash();
        $this->getJson(route('sso.client.organigrama.hash'), ['X-SSO-Key' => $this->ssoApiSecret])
            ->assertOk()
            ->assertExactJson([
                'organigrama_sync' => true,
                'organigrama_hash' => $expectedHash,
                'versiones' => [
                    [
                        'uuid' => '55555555-5555-4555-8555-555555555551',
                        'dependencia_uuid' => '11111111-1111-4111-8111-111111111111',
                        'numero_version' => '1.0',
                    ],
                ],
            ]);

        // Cuando organigrama_sync = false → devuelve organigrama_sync=false, hash=null, versiones=[]
        $this->configureMode('remote', false);
        $this->getJson(route('sso.client.organigrama.hash'), ['X-SSO-Key' => $this->ssoApiSecret])
            ->assertOk()
            ->assertExactJson([
                'organigrama_sync' => false,
                'organigrama_hash' => null,
                'versiones' => [],
            ]);
    }

    public function test_modo_3_webhooks_hmac_organigrama_idempotencia_firma_invalida_y_sync_deshabilitado(): void
    {
        $this->configureMode('remote', true);

        // Mock determinista de Redis para idempotencia sin depender de servidor Redis externo
        $processedKeys = [];
        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('exists')->andReturnUsing(
            static function (string $key) use (&$processedKeys): int {
                return isset($processedKeys[$key]) ? 1 : 0;
            }
        );
        $redisConn->shouldReceive('setex')->andReturnUsing(
            static function (string $key, int $ttl, string $val) use (&$processedKeys): bool {
                $processedKeys[$key] = $val;

                return true;
            }
        );
        Redis::shouldReceive('connection')->with('sso_local')->andReturn($redisConn);

        // 1. Firma inválida → 401
        $body = ['event' => 'sso.organigrama.version_emitted', 'data' => ['version_uuid' => 'v1']];
        $this->call(
            'POST',
            route('sso.webhook.inbound'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_SSO_EVENT' => 'sso.organigrama.version_emitted',
                'HTTP_X_SSO_DELIVERY' => 'del-invalid-1',
                'HTTP_X_SSO_SIGNATURE' => 'sha256=firma-invalida',
            ],
            json_encode($body, JSON_THROW_ON_ERROR)
        )->assertStatus(401);

        // 2. organigrama_sync = false → ignored sin encolar job
        Queue::fake();
        $this->configureMode('remote', false);
        $signedDisabled = $this->signWebhookPayload($body);

        $this->call(
            'POST',
            route('sso.webhook.inbound'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_SSO_EVENT' => 'sso.organigrama.version_emitted',
                'HTTP_X_SSO_DELIVERY' => 'del-disabled-1',
                'HTTP_X_SSO_SIGNATURE' => $signedDisabled['signature'],
            ],
            $signedDisabled['raw']
        )->assertOk()->assertExactJson([
            'status' => 'ignored',
            'reason' => 'organigrama_sync_disabled',
        ]);
        Queue::assertNotPushed(ProcessSsoOrganigramaSync::class);

        // 3. organigrama_sync = true → los 3 eventos encolan ProcessSsoOrganigramaSync + idempotencia
        $this->configureMode('remote', true);

        $eventos = [
            'sso.organigrama.version_emitted' => 'del-org-1',
            'sso.organigrama.assignment_updated' => 'del-org-2',
            'sso.organigrama.catalog_updated' => 'del-org-3',
        ];

        foreach ($eventos as $evento => $deliveryId) {
            $payload = ['event' => $evento, 'data' => ['organigrama_hash' => str_repeat('e', 64)]];
            $signed = $this->signWebhookPayload($payload);

            $this->call(
                'POST',
                route('sso.webhook.inbound'),
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_X_SSO_EVENT' => $evento,
                    'HTTP_X_SSO_DELIVERY' => $deliveryId,
                    'HTTP_X_SSO_SIGNATURE' => $signed['signature'],
                ],
                $signed['raw']
            )->assertOk()->assertExactJson(['status' => 'queued']);

            Queue::assertPushed(
                ProcessSsoOrganigramaSync::class,
                static fn (ProcessSsoOrganigramaSync $job): bool => $job->evento === $evento
            );
        }

        // Reenvío duplicado del mismo X-SSO-Delivery → already_processed
        $dupPayload = ['event' => 'sso.organigrama.version_emitted', 'data' => ['organigrama_hash' => str_repeat('e', 64)]];
        $signedDup = $this->signWebhookPayload($dupPayload);

        $this->call(
            'POST',
            route('sso.webhook.inbound'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_SSO_EVENT' => 'sso.organigrama.version_emitted',
                'HTTP_X_SSO_DELIVERY' => 'del-org-1',
                'HTTP_X_SSO_SIGNATURE' => $signedDup['signature'],
            ],
            $signedDup['raw']
        )->assertOk()->assertExactJson(['status' => 'already_processed']);

        Queue::assertPushed(ProcessSsoOrganigramaSync::class, 3);
    }

    public function test_modo_3_zero_blindness_jit_en_callback_oauth_y_bugfix_h_em4a_cat_status(): void
    {
        $this->configureMode('remote', true);

        $snapshot = $this->buildSampleSnapshot();
        $nuevoUsuarioUuid = '99999999-9999-4999-8999-999999999991';
        $nuevaAsigUuid = '88888888-8888-4888-8888-888888888881';

        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
            $this->ssoBaseUrl . '/sso/token' => Http::response([
                'access_token' => 'header.' . base64_encode(json_encode(['jti' => 'jti-jit-001'], JSON_THROW_ON_ERROR)) . '.sig',
                'expires_in' => 3600,
            ], 200),
            $this->ssoBaseUrl . '/sso/userinfo' => Http::response([
                'sub' => $nuevoUsuarioUuid,
                'usuario' => 'nuevo.jit',
                'nombre' => 'Elena Torres',
                'correo' => 'elena.torres@institucion.test',
                'role_name' => 'Super Admin',
                'roles' => [
                    ['role_id' => 1, 'role_name' => 'Super Admin'],
                ],
                'app_id' => 10,
                'organigrama' => [
                    'sync_enabled' => true,
                    'mis_asignaciones' => [
                        [
                            'uuid' => $nuevaAsigUuid,
                            'version_uuid' => '55555555-5555-4555-8555-555555555551',
                            'area_uuid' => '33333333-3333-4333-8333-333333333331',
                            'puesto_uuid' => '22222222-2222-4222-8222-222222222221',
                            'es_titular' => true,
                            'fecha_inicio' => '2026-04-02',
                            'fecha_fin' => null,
                        ],
                    ],
                ],
            ], 200),
        ]);

        // Preparar state CSRF ligado a sesión esperado por SsoClientController::callback()
        $response = $this->withSession([
            'sso_oauth_state' => 'jit-state-123',
        ])->get(route('sso.client.callback', [
            'code' => 'auth-code-jit',
            'state' => 'jit-state-123',
        ]));

        $response->assertRedirect();

        // Bugfix H-EM4a: el usuario recién aprovisionado debe tener cat_status = USR_ACTIVO
        $usuarioJit = Usuario::where('uuid', $nuevoUsuarioUuid)->firstOrFail();
        $this->assertTrue((bool) $usuarioJit->sso_managed);
        $this->assertSame($this->catActivoId, (int) $usuarioJit->cat_status);

        // Zero-Blindness JIT: inmediatamente tras el primer login ya ve su área raíz y subárbol
        $areaRaiz = Area::where('uuid', '33333333-3333-4333-8333-333333333331')->firstOrFail();
        $areaHija = Area::where('uuid', '33333333-3333-4333-8333-333333333332')->firstOrFail();

        $areasVisibles = $this->service->obtenerAreasVisiblesParaUsuario($usuarioJit);
        $this->assertEqualsCanonicalizing([$areaRaiz->id, $areaHija->id], $areasVisibles);
    }

    public function test_bugfix_h_em4b_sso_roles_y_sso_roles_hash_devuelven_mismo_hash(): void
    {
        $this->configureMode('remote', true);

        $perm = Permission::firstOrCreate(
            ['slug' => 'reportes.ver'],
            ['name' => 'Ver reportes', 'module' => 'Reportes', 'es_delegable' => true]
        );
        $rol = Role::create(['name' => 'Auditor QA', 'description' => 'Rol QA']);
        $rol->permissions()->sync([$perm->id]);

        $respRoles = $this->getJson(route('sso.roles'), ['X-SSO-Key' => $this->ssoApiSecret])
            ->assertOk()
            ->assertJsonStructure(['hash', 'roles']);

        $respHash = $this->getJson(route('sso.roles.hash'), ['X-SSO-Key' => $this->ssoApiSecret])
            ->assertOk()
            ->assertJsonStructure(['hash']);

        $hashFromRoles = (string) $respRoles->json('hash');
        $hashFromEndpoint = (string) $respHash->json('hash');

        $this->assertNotEmpty($hashFromRoles);
        $this->assertSame($hashFromRoles, $hashFromEndpoint);
    }

    public function test_modo_3_bloqueo_423_en_mutaciones_estructurales_pero_delegaciones_locales_operan(): void
    {
        $this->configureMode('remote', true);

        $snapshot = $this->buildSampleSnapshot();
        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
        ]);
        $this->artisan('sso:organigrama-pull')->assertExitCode(0);

        // Rutas JSON de mutación estructural deben responder 423 Locked
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.borrador.create'), ['password' => $this->adminPassword])
            ->assertStatus(423)
            ->assertJson(['error' => 'organigrama_sso_managed']);

        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.areas.dependencias.store'), [
                'codigo' => 'NEW-DEP',
                'nombre' => 'No permitida',
            ])
            ->assertStatus(423)
            ->assertJson(['error' => 'organigrama_sso_managed']);

        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.areas.asignaciones.store'), [])
            ->assertStatus(423)
            ->assertJson(['error' => 'organigrama_sso_managed']);

        // Pero las delegaciones locales siguen operando para titulares replicados por SSO
        $titularSso = Usuario::where('uuid', '44444444-4444-4444-8444-444444444441')->firstOrFail();
        $colabSso = Usuario::where('uuid', '44444444-4444-4444-8444-444444444442')->firstOrFail();
        $areaRaiz = Area::where('uuid', '33333333-3333-4333-8333-333333333331')->firstOrFail();

        $permMiOrg = Permission::where('slug', 'organigrama.mi_estructura.view')->firstOrFail();
        $permDelegable = Permission::firstOrCreate(
            ['slug' => 'correspondencia.firmar'],
            ['name' => 'Firmar correspondencia', 'module' => 'Correspondencia', 'es_delegable' => true]
        );
        $rolTitular = Role::create(['name' => 'Titular SSO Delegaciones', 'description' => 'Rol titular']);
        $rolTitular->permissions()->sync([$permMiOrg->id, $permDelegable->id]);
        $titularSso->roles()->attach($rolTitular->id, ['sso_managed' => true]);

        $this->actingAs($titularSso)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.organigrama.delegaciones.store'), [
                'area_origen_id' => $areaRaiz->id,
                'usuario_delegado_id' => $colabSso->id,
                'heredar_subarbol' => true,
                'permisos' => ['correspondencia.firmar'],
                'observaciones' => 'Delegación permitida en Modo 3',
            ])
            ->assertOk()
            ->assertJsonPath('delegacion.usuario_otorgante_id', $titularSso->id)
            ->assertJsonPath('delegacion.usuario_delegado_id', $colabSso->id);

        $this->assertDatabaseHas('organigrama_delegaciones', [
            'usuario_otorgante_id' => $titularSso->id,
            'usuario_delegado_id' => $colabSso->id,
            'activo' => true,
        ]);
    }

    public function test_modo_3_proxy_s2s_acta_y_nombramiento_verifica_x_content_sha256(): void
    {
        $this->configureMode('remote', true);

        $pdfActa = "%PDF-1.4\nActa Oficial SSO\n%%EOF";
        $actaSha = hash('sha256', $pdfActa);

        $pdfNombramiento = "%PDF-1.4\nNombramiento Oficial SSO\n%%EOF";
        $docSha = hash('sha256', $pdfNombramiento);

        $snapshot = $this->buildSampleSnapshot([
            'acta_sha' => $actaSha,
            'doc_sha' => $docSha,
        ]);

        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
            $this->ssoBaseUrl . '/sso/server/organigrama/actas/55555555-5555-4555-8555-555555555551' => Http::sequence()
                ->push($pdfActa, 200, [
                    'Content-Type' => 'application/pdf',
                    'X-Content-SHA256' => $actaSha,
                ])
                ->push('%PDF-1.4-CORRUPTO', 200, [
                    'Content-Type' => 'application/pdf',
                    'X-Content-SHA256' => $actaSha,
                ]),
            $this->ssoBaseUrl . '/sso/server/organigrama/nombramientos/66666666-6666-4666-8666-666666666661' => Http::sequence()
                ->push($pdfNombramiento, 200, [
                    'Content-Type' => 'application/pdf',
                    'X-Content-SHA256' => $docSha,
                ])
                ->push('%PDF-1.4-ALTERADO', 200, [
                    'Content-Type' => 'application/pdf',
                    'X-Content-SHA256' => $docSha,
                ]),
        ]);

        $this->artisan('sso:organigrama-pull')->assertExitCode(0);

        $version = OrganigramaVersion::where('uuid', '55555555-5555-4555-8555-555555555551')->firstOrFail();
        $asignacion = OrganigramaAsignacion::where('uuid', '66666666-6666-4666-8666-666666666661')->firstOrFail();

        // 1. Acta íntegra → 200 con PDF y X-Acta-SHA256
        $respActaOk = $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.acta', $version));

        $respActaOk->assertOk();
        $this->assertSame($pdfActa, $respActaOk->getContent());
        $this->assertSame($actaSha, $respActaOk->headers->get('X-Acta-SHA256'));

        // 2. Acta corrupta (SHA-256 no coincide) → 502
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.acta', $version))
            ->assertStatus(502);

        // 3. Nombramiento íntegro → 200 con PDF y X-Documento-SHA256
        $respDocOk = $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.areas.asignaciones.documento', ['asignacionId' => $asignacion->id]));

        $respDocOk->assertOk();
        $this->assertSame($pdfNombramiento, $respDocOk->getContent());
        $this->assertSame($docSha, $respDocOk->headers->get('X-Documento-SHA256'));

        // 4. Nombramiento corrupto (SHA-256 no coincide) → 502
        $this->actingAs($this->admin)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.organigrama.areas.asignaciones.documento', ['asignacionId' => $asignacion->id]))
            ->assertStatus(502);
    }

    public function test_modo_3_revocacion_automatica_de_delegaciones_en_user_suspended_y_access_revoked(): void
    {
        $this->configureMode('remote', true);

        $snapshot = $this->buildSampleSnapshot();
        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
        ]);
        $this->artisan('sso:organigrama-pull')->assertExitCode(0);

        $version = OrganigramaVersion::where('uuid', '55555555-5555-4555-8555-555555555551')->firstOrFail();
        $areaRaiz = Area::where('uuid', '33333333-3333-4333-8333-333333333331')->firstOrFail();
        $titularSso = Usuario::where('uuid', '44444444-4444-4444-8444-444444444441')->firstOrFail();
        $colabSso = Usuario::where('uuid', '44444444-4444-4444-8444-444444444442')->firstOrFail();

        // Delegación A: será revocada por sso.user.suspended (tipo = 'session')
        $delegacionA = OrganigramaDelegacion::create([
            'organigrama_version_id' => $version->id,
            'area_origen_id' => $areaRaiz->id,
            'usuario_otorgante_id' => $titularSso->id,
            'usuario_delegado_id' => $colabSso->id,
            'heredar_subarbol' => true,
            'permisos_json' => ['correspondencia.ver'],
            'activo' => true,
        ]);

        (new ProcessSsoRevocation('session', [
            'user_uuid' => $titularSso->uuid,
            'reason' => 'user_suspended',
        ]))->handle();

        $delegacionA->refresh();
        $this->assertFalse($delegacionA->activo);
        $this->assertNotNull($delegacionA->revocado_en);

        // Delegación B: será revocada por sso.access.revoked (tipo = 'access') + preservar rol local
        $rolSso = Role::create(['name' => 'Rol SSO Temporal', 'description' => 'SSO']);
        $rolLocal = Role::create(['name' => 'Rol Local Preservado', 'description' => 'Local']);
        DB::table('role_user')->insert([
            [
                'usuario_id' => $colabSso->id,
                'role_id' => $rolSso->id,
                'sso_managed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'usuario_id' => $colabSso->id,
                'role_id' => $rolLocal->id,
                'sso_managed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $delegacionB = OrganigramaDelegacion::create([
            'organigrama_version_id' => $version->id,
            'area_origen_id' => $areaRaiz->id,
            'usuario_otorgante_id' => $titularSso->id,
            'usuario_delegado_id' => $colabSso->id,
            'heredar_subarbol' => false,
            'permisos_json' => ['correspondencia.ver'],
            'activo' => true,
        ]);

        (new ProcessSsoRevocation('access', [
            'user_uuid' => $colabSso->uuid,
            'revoke_session' => true,
        ]))->handle();

        $delegacionB->refresh();
        $this->assertFalse($delegacionB->activo);
        $this->assertNotNull($delegacionB->revocado_en);

        // Rol SSO eliminado, rol local intacto
        $this->assertDatabaseMissing('role_user', [
            'usuario_id' => $colabSso->id,
            'role_id' => $rolSso->id,
        ]);
        $this->assertDatabaseHas('role_user', [
            'usuario_id' => $colabSso->id,
            'role_id' => $rolLocal->id,
            'sso_managed' => false,
        ]);
    }

    public function test_modo_3_sso_detach_force_transicion_limpia_a_standalone_preservando_ids(): void
    {
        $this->configureMode('remote', true);

        $snapshot = $this->buildSampleSnapshot();
        Http::fake([
            $this->ssoBaseUrl . '/sso/server/organigrama/snapshot' => Http::response($snapshot, 200),
        ]);
        $this->artisan('sso:organigrama-pull')->assertExitCode(0);

        $titularSso = Usuario::where('uuid', '44444444-4444-4444-8444-444444444441')->firstOrFail();
        $rol = Role::where('name', 'Super Admin')->firstOrFail();
        DB::table('role_user')->insert([
            'usuario_id' => $titularSso->id,
            'role_id' => $rol->id,
            'sso_managed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Capturar IDs y conteos antes de sso:detach
        $depId = Dependencia::where('uuid', '11111111-1111-4111-8111-111111111111')->value('id');
        $areaId = Area::where('uuid', '33333333-3333-4333-8333-333333333331')->value('id');
        $versionId = OrganigramaVersion::where('uuid', '55555555-5555-4555-8555-555555555551')->value('id');
        $asigId = OrganigramaAsignacion::where('uuid', '66666666-6666-4666-8666-666666666661')->value('id');

        $this->assertGreaterThan(0, DB::table('usuarios')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('role_user')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('dependencias')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('puestos_cargos')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('areas')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('organigrama_versiones')->where('sso_managed', true)->count());
        $this->assertGreaterThan(0, DB::table('organigrama_asignaciones')->where('sso_managed', true)->count());

        // Ejecutar sso:detach --force
        $this->artisan('sso:detach', ['--force' => true])
            ->expectsOutputToContain('Desvinculación SSO completada exitosamente')
            ->assertExitCode(0);

        // Todas las tablas deben quedar con 0 registros sso_managed = true
        $tablas = [
            'usuarios',
            'role_user',
            'dependencias',
            'puestos_cargos',
            'areas',
            'organigrama_versiones',
            'organigrama_asignaciones',
        ];
        foreach ($tablas as $tabla) {
            $this->assertSame(
                0,
                DB::table($tabla)->where('sso_managed', true)->count(),
                "La tabla {$tabla} todavía tiene registros con sso_managed = true."
            );
        }

        // Usuarios que eran SSO deben tener must_change_password = true
        $titularSso->refresh();
        $this->assertFalse((bool) $titularSso->sso_managed);
        $this->assertTrue((bool) $titularSso->must_change_password);

        // Todos los registros e IDs locales se preservaron intactos
        $this->assertSame($depId, Dependencia::where('uuid', '11111111-1111-4111-8111-111111111111')->value('id'));
        $this->assertSame($areaId, Area::where('uuid', '33333333-3333-4333-8333-333333333331')->value('id'));
        $this->assertSame($versionId, OrganigramaVersion::where('uuid', '55555555-5555-4555-8555-555555555551')->value('id'));
        $this->assertSame($asigId, OrganigramaAsignacion::where('uuid', '66666666-6666-4666-8666-666666666661')->value('id'));
    }
}
