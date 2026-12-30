<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\IdentidadFirmanteNoCoincideException;
use App\Exceptions\FirmaElectronica\LlavePrivadaInvalidaException;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaCertificadoUsuarioBovedaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        config()->set('firma_electronica.policies.require_rfc_match', false);
        config()->set('firma_electronica.policies.require_curp_match', false);
        config()->set('firma_electronica.policies.verify_ca_chain', false);
    }

    public function test_registra_verifica_prueba_llave_y_elimina_certificado_en_minio(): void
    {
        $usuario = Usuario::factory()->create();
        $material = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'MARIA LOPEZ',
            rfc: 'LOMA880101XYZ',
            curp: 'LOMA880101MDFRRL02',
        );

        /** @var FirmaCertificadoUsuarioService $service */
        $service = app(FirmaCertificadoUsuarioService::class);

        $certificado = $service->registrarCertificado(
            usuario: $usuario,
            contenidoCer: $material['cert_der'],
            alias: 'e.firma Personal 2026',
            predeterminado: true,
        );

        $this->assertNotEmpty($certificado->uuid);
        $this->assertSame($usuario->id, $certificado->usuario_id);
        $this->assertSame('s3', $certificado->storage_disk);
        $this->assertStringStartsWith("firma-electronica/usuarios/{$usuario->id}/certificados/", $certificado->storage_path);
        $this->assertTrue($certificado->es_predeterminado);
        $this->assertTrue($certificado->activo);
        $this->assertSame('LOMA880101XYZ', $certificado->certificado_sujeto_rfc);
        Storage::disk('s3')->assertExists($certificado->storage_path);

        // Verificar vigencia y revocación (NullRevocacionVerifier en testing)
        $verificacion = $service->verificarVigenciaYRevocacion($certificado);
        $this->assertTrue($verificacion['vigente']);
        $this->assertSame(EstadoVigenciaCertificado::VIGENTE, $verificacion['estado_vigencia']);
        $this->assertSame(EstadoRevocacionCertificado::NO_VERIFICADO, $verificacion['revocacion']->estado);
        $this->assertNotNull($certificado->fresh()?->ultima_verificacion_en);

        // Probar correspondencia efímera de llave privada (DER PKCS#8)
        $this->assertTrue($service->probarCorrespondenciaLlave(
            $certificado,
            $material['key_der_pkcs8_encrypted'],
            $material['passphrase'],
        ));

        // Contraseña incorrecta debe fallar
        try {
            $service->probarCorrespondenciaLlave($certificado, $material['key_der_pkcs8_encrypted'], 'WrongPass!');
            $this->fail('Se esperaba LlavePrivadaInvalidaException con contraseña incorrecta.');
        } catch (LlavePrivadaInvalidaException $e) {
            $this->assertSame('llave_incorrecta', $e->codigoAuditable());
        }

        // Eliminar certificado borra el objeto en MinIO y aplica soft-delete
        $path = $certificado->storage_path;
        $service->eliminarCertificado($certificado);

        Storage::disk('s3')->assertMissing($path);
        $this->assertSoftDeleted('firma_electronica_certificados_usuario', [
            'id' => $certificado->id,
        ]);
    }

    public function test_rechaza_certificado_vencido_duplicado_o_con_rfc_distinto(): void
    {
        $usuario = Usuario::factory()->create();
        /** @var FirmaCertificadoUsuarioService $service */
        $service = app(FirmaCertificadoUsuarioService::class);

        $vencido = OpenSslTestCertificateFactory::createSelfSigned(days: -1);
        try {
            $service->registrarCertificado($usuario, $vencido['cert_pem']);
            $this->fail('Se esperaba CertificadoInvalidoException para certificado vencido.');
        } catch (CertificadoInvalidoException $e) {
            $this->assertSame('certificado_expirado', $e->codigoAuditable());
        }

        $vigente = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'ABCD850101XXX');
        $service->registrarCertificado($usuario, $vigente['cert_pem']);

        try {
            $service->registrarCertificado($usuario, $vigente['cert_pem']);
            $this->fail('Se esperaba CertificadoInvalidoException para certificado duplicado.');
        } catch (CertificadoInvalidoException $e) {
            $this->assertSame('certificado_duplicado', $e->codigoAuditable());
        }

        config()->set('firma_electronica.policies.require_rfc_match', true);
        $otro = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'ZZZZ900101ZZZ');

        $this->expectException(IdentidadFirmanteNoCoincideException::class);
        $service->registrarCertificado($usuario, $otro['cert_pem']);
    }

    public function test_aislamiento_estricto_usuario_b_recibe_403_al_intentar_acceder_certificado_de_usuario_a(): void
    {
        $permisos = [
            'firma_electronica.certificados.view',
            'firma_electronica.certificados.manage',
            'firma_electronica.certificados.verify',
            'firma_electronica.sign',
        ];

        $role = Role::create([
            'name' => 'Firmante Test',
            'slug' => 'firmante-test',
            'description' => 'Rol de prueba FEA',
        ]);

        foreach ($permisos as $slug) {
            $perm = Permission::create([
                'name' => $slug,
                'slug' => $slug,
                'module' => 'Firma Electrónica',
                'auditable' => true,
            ]);
            $role->permissions()->attach($perm->id);
        }

        $usuarioA = Usuario::factory()->create();
        $usuarioB = Usuario::factory()->create();
        $usuarioA->roles()->attach($role->id);
        $usuarioB->roles()->attach($role->id);

        $material = OpenSslTestCertificateFactory::createSelfSigned();
        /** @var FirmaCertificadoUsuarioService $service */
        $service = app(FirmaCertificadoUsuarioService::class);
        $certificadoA = $service->registrarCertificado($usuarioA, $material['cert_pem']);

        // Usuario A tiene acceso completo a su propio certificado
        $this->assertTrue(Gate::forUser($usuarioA)->allows('view', $certificadoA));
        $this->assertTrue(Gate::forUser($usuarioA)->allows('verify', $certificadoA));
        $this->assertTrue(Gate::forUser($usuarioA)->allows('setDefault', $certificadoA));
        $this->assertTrue(Gate::forUser($usuarioA)->allows('delete', $certificadoA));
        $this->assertTrue(Gate::forUser($usuarioA)->allows('useForSigning', $certificadoA));

        // Usuario B (incluso teniendo los mismos permisos ACL) es bloqueado estrictamente
        $this->assertFalse(Gate::forUser($usuarioB)->allows('view', $certificadoA));
        $this->assertFalse(Gate::forUser($usuarioB)->allows('verify', $certificadoA));
        $this->assertFalse(Gate::forUser($usuarioB)->allows('setDefault', $certificadoA));
        $this->assertFalse(Gate::forUser($usuarioB)->allows('delete', $certificadoA));
        $this->assertFalse(Gate::forUser($usuarioB)->allows('useForSigning', $certificadoA));

        // Verificar HTTP 403 al consultar por UUID en una ruta protegida por Policy
        Route::middleware(['web', 'auth'])->get(
            '/test-fea/certificados/{certificado}',
            static function (FirmaElectronicaCertificadoUsuario $certificado) {
                Gate::authorize('view', $certificado);

                return response()->json(['uuid' => $certificado->uuid]);
            },
        );

        $this->actingAs($usuarioA)
            ->getJson("/test-fea/certificados/{$certificadoA->uuid}")
            ->assertOk()
            ->assertJson(['uuid' => $certificadoA->uuid]);

        $this->actingAs($usuarioB)
            ->getJson("/test-fea/certificados/{$certificadoA->uuid}")
            ->assertForbidden();
    }
}
