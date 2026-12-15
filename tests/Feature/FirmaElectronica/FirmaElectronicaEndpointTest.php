<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Http\Middleware\CheckActiveSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaAuthorizationResolver;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        $this->withoutMiddleware([CheckActiveSession::class]);
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
        config()->set('firma_electronica.policies.require_rfc_match', false);
        config()->set('firma_electronica.policies.require_curp_match', false);
        config()->set('firma_electronica.policies.verify_ca_chain', false);
    }

    public function test_previsualizar_y_firmar_con_certificado_al_vuelo_y_en_minio(): void
    {
        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign', 'firma_electronica.verify']);
        $material = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'CARLOS RUIZ',
            rfc: 'RUIC880303DEF',
        );

        // 1. Previsualizar .cer
        $cerPreview = UploadedFile::fake()->createWithContent('carlos.cer', $material['cert_der']);
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.preview'), ['certificado' => $cerPreview])
            ->assertOk()
            ->assertJsonPath('rfc', 'RUIC880303DEF')
            ->assertJsonPath('nombre_comun', 'CARLOS RUIZ');

        // 2. Firmar con .cer al vuelo
        $cerSign = UploadedFile::fake()->createWithContent('carlos.cer', $material['cert_der']);
        $keySign = UploadedFile::fake()->createWithContent('carlos.key', $material['key_der_pkcs8_encrypted']);

        $respVuelo = $this->actingAs($usuario)
            ->postJson(route('firma-electronica.sign'), [
                'contexto' => 'framework.endpoint',
                'cadena_original' => '||framework.endpoint|1|ok||',
                'certificado' => $cerSign,
                'llave_privada' => $keySign,
                'contrasena_llave' => $material['passphrase'],
            ]);

        $respVuelo->assertOk()
            ->assertJsonPath('rfc', 'RUIC880303DEF')
            ->assertJsonStructure(['uuid', 'registro_id', 'firmado_en', 'certificado_serie', 'hash_documento']);

        $uuid = (string) $respVuelo->json('uuid');

        // 3. Verificar por UUID
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.verify'), ['uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('valida', true)
            ->assertJsonPath('rfc', 'RUIC880303DEF');

        // 4. Firmar usando certificado guardado en MinIO
        /** @var FirmaCertificadoUsuarioService $vaultService */
        $vaultService = app(FirmaCertificadoUsuarioService::class);
        $certGuardado = $vaultService->registrarCertificado($usuario, $material['cert_der'], 'Mi Cer MinIO');

        $keySign2 = UploadedFile::fake()->createWithContent('carlos.key', $material['key_der_pkcs8_encrypted']);
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.sign'), [
                'contexto' => 'framework.endpoint',
                'cadena_original' => '||framework.endpoint|2|minio||',
                'certificado_usuario_uuid' => $certGuardado->uuid,
                'llave_privada' => $keySign2,
                'contrasena_llave' => $material['passphrase'],
            ])
            ->assertOk()
            ->assertJsonPath('certificado_serie', $certGuardado->certificado_serie);
    }

    public function test_errores_422_y_403_en_endpoints_de_firma(): void
    {
        $sinPermiso = $this->crearUsuarioConPermisos([]);
        $this->actingAs($sinPermiso)
            ->postJson(route('firma-electronica.sign'), ['contexto' => 'framework.test', 'cadena_original' => 'x'])
            ->assertForbidden();

        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign']);
        $material = OpenSslTestCertificateFactory::createSelfSigned();

        // Contraseña incorrecta -> 422
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.sign'), [
                'contexto' => 'framework.test',
                'cadena_original' => '||test||',
                'certificado' => UploadedFile::fake()->createWithContent('c.cer', $material['cert_der']),
                'llave_privada' => UploadedFile::fake()->createWithContent('k.key', $material['key_der_pkcs8_encrypted']),
                'contrasena_llave' => 'wrong-pass',
            ])
            ->assertStatus(422)
            ->assertJsonPath('codigo', 'llave_incorrecta');

        // Authorizer de contexto rechaza -> 403
        app(FirmaAuthorizationResolver::class)->registerAuthorizer('contexto.restringido', static fn (): bool => false);

        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.sign'), [
                'contexto' => 'contexto.restringido',
                'cadena_original' => '||test||',
                'certificado' => UploadedFile::fake()->createWithContent('c.cer', $material['cert_der']),
                'llave_privada' => UploadedFile::fake()->createWithContent('k.key', $material['key_der_pkcs8_encrypted']),
                'contrasena_llave' => $material['passphrase'],
            ])
            ->assertForbidden();
    }

    public function test_componente_blade_firma_electronica_modal_renderiza_limpiamente(): void
    {
        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign']);
        $material = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'MODA900101XYZ');

        /** @var FirmaCertificadoUsuarioService $vaultService */
        $vaultService = app(FirmaCertificadoUsuarioService::class);
        $cert = $vaultService->registrarCertificado($usuario, $material['cert_der'], 'Cert Modal');

        $this->actingAs($usuario);

        $html = Blade::render(
            '<x-shared.firma-electronica-modal contexto="simpledoc.oficio" firmable-type="oficio" firmable-id="42" hash-preview="abc123" cadena-original="||oficio|42||" />',
        );

        $this->assertStringContainsString('data-firma-modal="true"', $html);
        $this->assertStringContainsString('simpledoc.oficio', $html);
        $this->assertStringContainsString($cert->uuid, $html);
        $this->assertStringContainsString('Cert Modal', $html);
    }

    /**
     * @param list<string> $slugs
     */
    private function crearUsuarioConPermisos(array $slugs): Usuario
    {
        $usuario = Usuario::factory()->create();
        $role = Role::query()->create([
            'name' => 'Role-'.uniqid(),
            'description' => 'Rol de prueba',
        ]);

        $permIds = Permission::query()->whereIn('slug', $slugs)->pluck('id')->all();
        $role->permissions()->sync($permIds);
        $usuario->roles()->sync([$role->id]);

        return $usuario->fresh() ?? $usuario;
    }
}
