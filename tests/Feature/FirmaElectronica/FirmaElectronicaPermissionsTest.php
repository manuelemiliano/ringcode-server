<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Http\Middleware\CheckActiveSession;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use Database\Seeders\AclFullPermissionsSeeder;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_de_permisos_es_idempotente_y_registra_modulo_firma_electronica(): void
    {
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
        $this->seed(FirmaElectronicaPermissionsSeeder::class);

        $expectedSlugs = array_keys(FirmaElectronicaPermissionsSeeder::definitions());
        $this->assertCount(9, $expectedSlugs);

        $permissions = Permission::query()
            ->where('module', 'Firma Electrónica')
            ->get();

        $this->assertCount(9, $permissions);

        foreach ($expectedSlugs as $slug) {
            $perm = $permissions->firstWhere('slug', $slug);
            $this->assertInstanceOf(Permission::class, $perm);
            $this->assertTrue((bool) $perm->auditable);
        }

        $superAdmin = Role::query()->where('name', 'Super Admin')->firstOrFail();
        foreach ($permissions as $permission) {
            $this->assertTrue($superAdmin->permissions()->where('permissions.id', $permission->id)->exists());
        }
    }

    public function test_acl_full_permissions_seeder_incluye_permisos_de_firma_electronica(): void
    {
        $this->seed(AclFullPermissionsSeeder::class);

        $expectedSlugs = array_keys(FirmaElectronicaPermissionsSeeder::definitions());
        foreach ($expectedSlugs as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'module' => 'Firma Electrónica',
                'auditable' => true,
            ]);
        }
    }

    public function test_usuario_verifica_permiso_de_firma_electronica(): void
    {
        $this->seed(FirmaElectronicaPermissionsSeeder::class);

        $usuario = Usuario::factory()->create();
        $this->assertFalse($usuario->tienePermisoFirma('firma_electronica.sign'));

        $permiso = Permission::query()->where('slug', 'firma_electronica.sign')->firstOrFail();
        $rol = Role::query()->create([
            'name' => 'Firmante Test',
            'description' => 'Rol de prueba para firma',
        ]);
        $rol->permissions()->attach($permiso->id);
        $usuario->roles()->attach($rol->id);

        $usuario->refresh();
        $this->assertTrue($usuario->tienePermisoFirma('firma_electronica.sign'));
        $this->assertFalse($usuario->tienePermisoFirma('firma_electronica.config.edit'));
    }

    public function test_matriz_completa_de_los_nueve_permisos_sobre_vistas_y_endpoints(): void
    {
        Storage::fake('s3');
        $this->withoutMiddleware([CheckActiveSession::class]);
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
        config()->set('firma_electronica.policies.require_rfc_match', false);
        config()->set('firma_electronica.policies.require_curp_match', false);
        config()->set('firma_electronica.policies.verify_ca_chain', false);

        $sinPermisos = Usuario::factory()->create();

        $material = OpenSslTestCertificateFactory::createSelfSigned();
        /** @var FirmaCertificadoUsuarioService $boveda */
        $boveda = app(FirmaCertificadoUsuarioService::class);
        $certProp = $boveda->registrarCertificado($sinPermisos, $material['cert_der']);

        $matriz = [
            'firma_electronica.certificados.view' => [
                'method' => 'GET',
                'url' => route('firma-electronica.mis-certificados.index'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.certificados.manage' => [
                'method' => 'POST',
                'url' => route('firma-electronica.mis-certificados.store'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.certificados.verify' => [
                'method' => 'POST',
                'url' => route('firma-electronica.mis-certificados.verify', $certProp),
                'payload' => [],
                'owner' => $certProp,
            ],
            'firma_electronica.sign' => [
                'method' => 'POST',
                'url' => route('firma-electronica.preview'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.verify' => [
                'method' => 'POST',
                'url' => route('firma-electronica.verify'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.config.view' => [
                'method' => 'GET',
                'url' => route('admin.firma-electronica.config.index'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.config.edit' => [
                'method' => 'PUT',
                'url' => route('admin.firma-electronica.config.update'),
                'payload' => [],
                'owner' => null,
            ],
            'firma_electronica.config.test' => [
                'method' => 'POST',
                'url' => route('admin.firma-electronica.config.test'),
                'payload' => ['target' => 'minio'],
                'owner' => null,
            ],
            'firma_electronica.registros.view' => [
                'method' => 'GET',
                'url' => route('admin.firma-electronica.registros.index'),
                'payload' => [],
                'owner' => null,
            ],
        ];

        foreach ($matriz as $slug => $case) {
            // Sin permiso -> 403
            $this->actingAs($sinPermisos)
                ->json($case['method'], $case['url'], $case['payload'])
                ->assertForbidden();

            // Con el permiso específico -> nunca 403
            $autorizado = Usuario::factory()->create();
            $perm = Permission::query()->where('slug', $slug)->firstOrFail();
            $rol = Role::query()->create(['name' => 'Rol-'.$slug.'-'.uniqid()]);
            $rol->permissions()->sync([$perm->id]);
            $autorizado->roles()->sync([$rol->id]);

            $url = $case['url'];
            if ($case['owner'] instanceof FirmaElectronicaCertificadoUsuario) {
                $certAutorizado = $boveda->registrarCertificado($autorizado, $material['cert_der']);
                $url = route('firma-electronica.mis-certificados.verify', $certAutorizado);
            }

            $response = $this->actingAs($autorizado)
                ->json($case['method'], $url, $case['payload']);

            $this->assertNotSame(403, $response->getStatusCode(), "El permiso {$slug} no debe retornar 403 cuando está asignado.");
        }
    }
}
