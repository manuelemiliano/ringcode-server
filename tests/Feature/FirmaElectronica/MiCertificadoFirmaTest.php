<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Http\Middleware\CheckActiveSession;
use App\Models\Catalogo;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class MiCertificadoFirmaTest extends TestCase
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

    public function test_usuario_sin_permisos_recibe_403_en_mis_certificados(): void
    {
        $usuario = $this->crearUsuarioConPermisos([]);

        $this->actingAs($usuario)
            ->get(route('firma-electronica.mis-certificados.index'))
            ->assertForbidden();
    }

    public function test_ciclo_completo_de_boveda_personal_en_minio_y_prueba_efimera_de_llave(): void
    {
        $usuario = $this->crearUsuarioConPermisos([
            'firma_electronica.certificados.view',
            'firma_electronica.certificados.manage',
            'firma_electronica.certificados.verify',
        ]);

        $material = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'MARIA LOPEZ',
            rfc: 'LOPM900202XYZ',
        );

        $cerFile = UploadedFile::fake()->createWithContent('maria.cer', $material['cert_der']);

        $this->actingAs($usuario)
            ->post(route('firma-electronica.mis-certificados.store'), [
                'certificado' => $cerFile,
                'alias' => 'e.firma Personal',
                'es_predeterminado' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        /** @var FirmaElectronicaCertificadoUsuario $cert */
        $cert = FirmaElectronicaCertificadoUsuario::query()->where('usuario_id', $usuario->id)->firstOrFail();
        Storage::disk('s3')->assertExists($cert->storage_path);

        $this->actingAs($usuario)
            ->get(route('firma-electronica.mis-certificados.index'))
            ->assertOk()
            ->assertSee('e.firma Personal')
            ->assertSee('LOPM900202XYZ');

        // Verificar vigencia y estado CA
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.mis-certificados.verify', $cert))
            ->assertOk()
            ->assertJsonPath('vigente', true);

        // Prueba efímera de llave privada correcta
        $keyFileOk = UploadedFile::fake()->createWithContent('maria.key', $material['key_der_pkcs8_encrypted']);
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.mis-certificados.test-key', $cert), [
                'llave_privada' => $keyFileOk,
                'contrasena_llave' => $material['passphrase'],
            ])
            ->assertOk()
            ->assertJsonPath('valida', true);

        // Prueba efímera con contraseña incorrecta
        $keyFileBad = UploadedFile::fake()->createWithContent('maria.key', $material['key_der_pkcs8_encrypted']);
        $this->actingAs($usuario)
            ->postJson(route('firma-electronica.mis-certificados.test-key', $cert), [
                'llave_privada' => $keyFileBad,
                'contrasena_llave' => 'contrasena-erronea',
            ])
            ->assertStatus(422)
            ->assertJsonPath('valida', false);

        // Eliminar certificado y confirmar borrado físico en MinIO
        $this->actingAs($usuario)
            ->delete(route('firma-electronica.mis-certificados.destroy', $cert))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('s3')->assertMissing($cert->storage_path);
        $this->assertSoftDeleted('firma_electronica_certificados_usuario', ['id' => $cert->id]);
    }

    public function test_aislamiento_estricto_impide_a_otro_usuario_operar_certificado_ajeno(): void
    {
        $permisos = [
            'firma_electronica.certificados.view',
            'firma_electronica.certificados.manage',
            'firma_electronica.certificados.verify',
        ];
        $usuarioA = $this->crearUsuarioConPermisos($permisos);
        $usuarioB = $this->crearUsuarioConPermisos($permisos);

        $material = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'AAAA800101AAA');
        $cerFile = UploadedFile::fake()->createWithContent('a.cer', $material['cert_der']);

        $this->actingAs($usuarioA)
            ->post(route('firma-electronica.mis-certificados.store'), ['certificado' => $cerFile])
            ->assertRedirect();

        /** @var FirmaElectronicaCertificadoUsuario $certA */
        $certA = FirmaElectronicaCertificadoUsuario::query()->where('usuario_id', $usuarioA->id)->firstOrFail();

        $this->actingAs($usuarioB)
            ->postJson(route('firma-electronica.mis-certificados.verify', $certA))
            ->assertForbidden();

        $this->actingAs($usuarioB)
            ->patch(route('firma-electronica.mis-certificados.default', $certA))
            ->assertForbidden();

        $this->actingAs($usuarioB)
            ->delete(route('firma-electronica.mis-certificados.destroy', $certA))
            ->assertForbidden();

        $keyB = UploadedFile::fake()->createWithContent('a.key', $material['key_der_pkcs8_encrypted']);
        $this->actingAs($usuarioB)
            ->postJson(route('firma-electronica.mis-certificados.test-key', $certA), [
                'llave_privada' => $keyB,
                'contrasena_llave' => $material['passphrase'],
            ])
            ->assertForbidden();
    }

    public function test_usuario_sin_rfc_puede_capturarlo_en_el_formulario_y_se_registra_en_configuracion_usuarios(): void
    {
        Catalogo::query()->firstOrCreate(
            ['catalogo' => 'CFG_ACTIVO'],
            ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]
        );
        Catalogo::query()->firstOrCreate(
            ['catalogo' => 'CFG_HISTORICO'],
            ['etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]
        );

        config()->set('firma_electronica.policies.require_rfc_match', true);

        $usuario = $this->crearUsuarioConPermisos([
            'firma_electronica.certificados.view',
            'firma_electronica.certificados.manage',
        ]);

        $material = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'JUAN PEREZ',
            rfc: 'PERJ850101ABC',
        );

        // Sin RFC cuando require_rfc_match = true debe fallar validación
        $cerSinRfc = UploadedFile::fake()->createWithContent('juan.cer', $material['cert_der']);
        $this->actingAs($usuario)
            ->post(route('firma-electronica.mis-certificados.store'), [
                'certificado' => $cerSinRfc,
            ])
            ->assertSessionHasErrors('rfc');

        // Con RFC que no coincide con el certificado debe fallar y no guardar el RFC en configuracion_usuarios
        $cerMismatch = UploadedFile::fake()->createWithContent('juan.cer', $material['cert_der']);
        $this->actingAs($usuario)
            ->post(route('firma-electronica.mis-certificados.store'), [
                'certificado' => $cerMismatch,
                'rfc' => 'OTRO900101XYZ',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($usuario->fresh()?->firmaActorRfc());
        $this->assertDatabaseMissing('configuracion_usuarios', [
            'usuario_id' => $usuario->id,
            'clave' => 'rfc',
        ]);

        // Con RFC coincidente (en minúsculas para probar normalización) debe guardar RFC y certificado
        $cerOk = UploadedFile::fake()->createWithContent('juan.cer', $material['cert_der']);
        $this->actingAs($usuario)
            ->post(route('firma-electronica.mis-certificados.store'), [
                'certificado' => $cerOk,
                'rfc' => 'perj850101abc',
                'alias' => 'e.firma Juan',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('PERJ850101ABC', $usuario->fresh()?->firmaActorRfc());
        $this->assertDatabaseHas('configuracion_usuarios', [
            'usuario_id' => $usuario->id,
            'clave' => 'rfc',
            'valor' => 'PERJ850101ABC',
        ]);
        $this->assertDatabaseHas('firma_electronica_certificados_usuario', [
            'usuario_id' => $usuario->id,
            'certificado_sujeto_rfc' => 'PERJ850101ABC',
        ]);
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
