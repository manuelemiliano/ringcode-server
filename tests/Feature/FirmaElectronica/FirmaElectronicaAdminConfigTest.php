<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Http\Middleware\CheckActiveSession;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\FirmaElectronicaService;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaAdminConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        $this->withoutMiddleware([CheckActiveSession::class]);
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
    }

    public function test_control_de_acceso_por_permisos_en_panel_administrativo(): void
    {
        $sinPermisos = $this->crearUsuarioConPermisos([]);

        $this->actingAs($sinPermisos)
            ->get(route('admin.firma-electronica.config.index'))
            ->assertForbidden();

        $this->actingAs($sinPermisos)
            ->put(route('admin.firma-electronica.config.update'), [])
            ->assertForbidden();

        $this->actingAs($sinPermisos)
            ->postJson(route('admin.firma-electronica.config.test'), ['servicio' => 'minio'])
            ->assertForbidden();

        $this->actingAs($sinPermisos)
            ->get(route('admin.firma-electronica.registros.index'))
            ->assertForbidden();

        $soloVista = $this->crearUsuarioConPermisos(['firma_electronica.config.view']);
        $this->actingAs($soloVista)
            ->get(route('admin.firma-electronica.config.index'))
            ->assertOk();

        $this->actingAs($soloVista)
            ->put(route('admin.firma-electronica.config.update'), [])
            ->assertForbidden();
    }

    public function test_guardar_configuracion_visual_cifra_secretos_y_no_los_expone_en_html(): void
    {
        $admin = $this->crearUsuarioConPermisos([
            'firma_electronica.config.view',
            'firma_electronica.config.edit',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.firma-electronica.config.update'), [
            'firma_electronica_enabled' => '1',
            'firma_electronica_driver' => 'openssl_efirma',
            'firma_electronica_default_algorithm' => AlgoritmoFirma::SHA384->value,
            'firma_electronica_allowed_algorithms' => [AlgoritmoFirma::SHA256->value, AlgoritmoFirma::SHA384->value],
            'firma_electronica_allow_server_side_mode' => '1',
            'firma_electronica_allow_client_side_mode' => '1',
            'firma_electronica_certificado_alerta_vencimiento_dias' => 45,
            'firma_electronica_verify_ca_chain' => '1',
            'firma_electronica_revocation_enabled' => '1',
            'firma_electronica_revocation_driver' => 'http_ocsp_crl',
            'firma_electronica_ocsp_url' => 'https://ocsp.ca.ejemplo.mx/status',
            'firma_electronica_crl_url' => 'https://crl.ca.ejemplo.mx/ca.crl',
            'firma_electronica_ca_api_token' => 'super-secreto-ca-token-123',
            'firma_electronica_revocation_fail_open' => '0',
            'firma_electronica_revocation_timeout_seconds' => 12,
            'firma_electronica_revocation_cache_ttl_seconds' => 1800,
            'firma_electronica_timestamp_enabled' => '1',
            'firma_electronica_timestamp_required' => '1',
            'firma_electronica_timestamp_driver' => 'rfc3161_http',
            'firma_electronica_tsa_url' => 'https://tsa.psc.ejemplo.mx/tsp',
            'firma_electronica_tsa_username' => 'usuario_tsa',
            'firma_electronica_tsa_password' => 'super-secreto-tsa-pass-456',
            'firma_electronica_timestamp_timeout_seconds' => 20,
            'firma_electronica_require_rfc_match' => '1',
            'firma_electronica_require_curp_match' => '0',
            'firma_electronica_store_user_certificates' => '1',
            'firma_electronica_store_timestamp_tokens' => '1',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        /** @var FirmaElectronicaConfigResolver $resolver */
        $resolver = app(FirmaElectronicaConfigResolver::class);
        $this->assertSame('https://ocsp.ca.ejemplo.mx/status', $resolver->ocspUrl());
        $this->assertSame('https://tsa.psc.ejemplo.mx/tsp', $resolver->tsaUrl());
        $this->assertSame('super-secreto-tsa-pass-456', $resolver->tsaPassword());
        $this->assertSame('super-secreto-ca-token-123', $resolver->caApiToken());
        $this->assertSame(45, $resolver->certificadoAlertaVencimientoDias());

        $rawTsa = ConfiguracionSistema::query()->where('clave', 'firma_electronica_tsa_password')->value('valor');
        $this->assertNotSame('super-secreto-tsa-pass-456', $rawTsa);

        $html = $this->actingAs($admin)
            ->get(route('admin.firma-electronica.config.index'))
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringNotContainsString('super-secreto-tsa-pass-456', $html);
        $this->assertStringNotContainsString('super-secreto-ca-token-123', $html);
    }

    public function test_carga_y_eliminacion_de_bundle_ca_en_minio(): void
    {
        $admin = $this->crearUsuarioConPermisos([
            'firma_electronica.config.view',
            'firma_electronica.config.edit',
        ]);

        $ca = OpenSslTestCertificateFactory::createSelfSigned(commonName: 'CA RAIZ PRUEBA');
        $archivo = UploadedFile::fake()->createWithContent('ca-bundle.pem', $ca['cert_pem']);

        $this->actingAs($admin)
            ->post(route('admin.firma-electronica.config.ca-bundle.store'), ['ca_bundle' => $archivo])
            ->assertRedirect()
            ->assertSessionHas('success');

        /** @var FirmaElectronicaConfigResolver $resolver */
        $resolver = app(FirmaElectronicaConfigResolver::class);
        $path = $resolver->caBundlePath();
        $this->assertNotNull($path);
        Storage::disk('s3')->assertExists($path);

        $this->actingAs($admin)
            ->delete(route('admin.firma-electronica.config.ca-bundle.destroy'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('s3')->assertMissing($path);
        $this->assertNull($resolver->caBundlePath());
    }

    public function test_diagnostico_de_conectividad_ca_tsa_y_minio(): void
    {
        $admin = $this->crearUsuarioConPermisos(['firma_electronica.config.test']);

        ConfiguracionSistema::query()->updateOrCreate(
            ['clave' => 'firma_electronica_ocsp_url'],
            ['valor' => 'https://ocsp.ca.test/status', 'tipo_dato' => 'string', 'categoria' => FirmaElectronicaConfigResolver::CATEGORIA],
        );
        ConfiguracionSistema::query()->updateOrCreate(
            ['clave' => 'firma_electronica_tsa_url'],
            ['valor' => 'https://tsa.psc.test/tsp', 'tipo_dato' => 'string', 'categoria' => FirmaElectronicaConfigResolver::CATEGORIA],
        );
        app(FirmaElectronicaConfigResolver::class)->flushCache();

        Http::fake([
            'https://ocsp.ca.test/*' => Http::response('', 405),
            'https://tsa.psc.test/*' => Http::response('', 200),
        ]);

        $response = $this->actingAs($admin)
            ->postJson(route('admin.firma-electronica.config.test'), ['servicio' => 'all']);

        $response->assertOk()
            ->assertJsonPath('exitoso', true)
            ->assertJsonPath('resultados.minio.exitoso', true)
            ->assertJsonPath('resultados.ca_revocacion.exitoso', true)
            ->assertJsonPath('resultados.tsa.exitoso', true);
    }

    public function test_bitacora_administrativa_y_verificacion_en_vivo(): void
    {
        config()->set('firma_electronica.policies.require_rfc_match', false);

        $admin = $this->crearUsuarioConPermisos([
            'firma_electronica.registros.view',
            'firma_electronica.sign',
        ]);
        $material = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'PEPJ850101ABC');

        /** @var FirmaElectronicaService $service */
        $service = app(FirmaElectronicaService::class);
        $resultado = $service->firmar(
            new FirmaSolicitudData('framework.bitacora', $admin, new FirmaPayloadData('doc', 55, '||bitacora|55||')),
            CredencialesFirmaData::fromArchivosServidor(
                llavePrivadaContenido: $material['key_der_pkcs8_encrypted'],
                passphrase: $material['passphrase'],
                certificadoContenido: $material['cert_der'],
            ),
        );

        $this->actingAs($admin)
            ->get(route('admin.firma-electronica.registros.index', ['rfc' => 'PEPJ850101ABC']))
            ->assertOk()
            ->assertSee($resultado->registroUuid);

        $this->actingAs($admin)
            ->postJson(route('admin.firma-electronica.registros.verify', ['uuid' => $resultado->registroUuid]))
            ->assertOk()
            ->assertJsonPath('valida', true)
            ->assertJsonPath('rfc', 'PEPJ850101ABC');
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
