<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Events\FirmaElectronica\DocumentoFirmado;
use App\Events\FirmaElectronica\FirmaFallida;
use App\Events\FirmaElectronica\FirmaSolicitada;
use App\Events\FirmaElectronica\FirmaVerificada;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use App\Exceptions\FirmaElectronica\IdentidadFirmanteNoCoincideException;
use App\Models\FirmaElectronicaRegistro;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionData;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use App\Services\FirmaElectronica\FirmaElectronicaService;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        $this->seed(FirmaElectronicaPermissionsSeeder::class);
        config()->set('firma_electronica.policies.require_rfc_match', false);
        config()->set('firma_electronica.policies.require_curp_match', false);
        config()->set('firma_electronica.policies.verify_ca_chain', false);
    }

    public function test_container_resuelve_contrato_y_alias_como_singleton(): void
    {
        $byContract = app(FirmaElectronicaContract::class);
        $byAlias = app('framework.firma-electronica');
        $byClass = app(FirmaElectronicaService::class);

        $this->assertInstanceOf(FirmaElectronicaService::class, $byContract);
        $this->assertSame($byContract, $byAlias);
        $this->assertSame($byContract, $byClass);
    }

    public function test_flujo_completo_de_firma_con_cer_al_vuelo_eventos_y_wipe_de_credenciales(): void
    {
        Event::fake([
            FirmaSolicitada::class,
            DocumentoFirmado::class,
            FirmaFallida::class,
            FirmaVerificada::class,
        ]);

        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign', 'firma_electronica.verify']);
        $material = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'JUAN PEREZ',
            rfc: 'PEPJ850101ABC',
            curp: 'PEPJ850101HDFRRL01',
        );

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $infoPreview = $service->previsualizarCertificado($material['cert_der']);
        $this->assertSame('PEPJ850101ABC', $infoPreview->rfc);

        $objetivo = new FirmaPayloadData(
            tipo: 'framework.documento_prueba',
            id: 'doc-100',
            cadenaOriginal: '||framework.documento_prueba|doc-100|aceptado||',
            metadatos: ['origen' => 'test_suite'],
        );

        $solicitud = new FirmaSolicitudData(
            contexto: 'framework.legal',
            actor: $usuario,
            objetivo: $objetivo,
            algoritmo: AlgoritmoFirma::SHA256,
            ip: '127.0.0.1',
            userAgent: 'PHPUnit/Test',
        );

        $credenciales = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $material['key_der_pkcs8_encrypted'],
            passphrase: $material['passphrase'],
            certificadoContenido: $material['cert_der'],
        );

        $resultado = $service->firmar($solicitud, $credenciales);

        // Las credenciales privadas deben quedar limpiadas en memoria tras firmar
        $this->assertNull($credenciales->llavePrivadaContenido());
        $this->assertNull($credenciales->passphrase());

        $this->assertNotNull($resultado->registroUuid);
        $this->assertNotNull($resultado->registroId);
        $this->assertSame(ModoFirmaElectronica::SERVIDOR, $resultado->modo);
        $this->assertSame('openssl_efirma', $resultado->driver);
        $this->assertSame('PEPJ850101ABC', $resultado->certificado->rfc);

        $this->assertDatabaseHas('firmas_electronicas', [
            'uuid' => $resultado->registroUuid,
            'contexto' => 'framework.legal',
            'firmable_type' => 'framework.documento_prueba',
            'firmable_id' => 'doc-100',
            'actor_id' => (string) $usuario->id,
            'certificado_sujeto_rfc' => 'PEPJ850101ABC',
        ]);

        Event::assertDispatched(FirmaSolicitada::class, fn (FirmaSolicitada $e): bool => $e->contexto === 'framework.legal');
        Event::assertDispatched(DocumentoFirmado::class, fn (DocumentoFirmado $e): bool => $e->registro->uuid === $resultado->registroUuid);
        Event::assertNotDispatched(FirmaFallida::class);

        // Verificar registro por UUID y por hash
        $verifPorUuid = $service->verificarRegistro((string) $resultado->registroUuid);
        $this->assertTrue($verifPorUuid->valida);
        $this->assertTrue($verifPorUuid->firmaCriptograficaValida);
        $this->assertTrue($verifPorUuid->certificadoVigente);

        $verifPorHash = $service->verificarRegistro($resultado->hashDocumento);
        $this->assertTrue($verifPorHash->valida);

        // Verificar firma externa válida y alterada
        $verifExterna = $service->verificarFirmaExterna(new FirmaVerificacionData(
            cadenaOriginal: $objetivo->firmableCadenaOriginal(),
            firmaBase64: $resultado->firmaBase64,
            certificadoPem: $material['cert_pem'],
            algoritmo: AlgoritmoFirma::SHA256,
        ));
        $this->assertTrue($verifExterna->valida);

        $verifAlterada = $service->verificarFirmaExterna(new FirmaVerificacionData(
            cadenaOriginal: $objetivo->firmableCadenaOriginal().'X',
            firmaBase64: $resultado->firmaBase64,
            certificadoPem: $material['cert_pem'],
            algoritmo: AlgoritmoFirma::SHA256,
        ));
        $this->assertFalse($verifAlterada->valida);
        $this->assertFalse($verifAlterada->firmaCriptograficaValida);

        Event::assertDispatched(FirmaVerificada::class, 4);
    }

    public function test_firma_con_certificado_en_minio_y_bloqueo_a_otro_usuario(): void
    {
        Event::fake([FirmaSolicitada::class, DocumentoFirmado::class, FirmaFallida::class]);

        $usuarioA = $this->crearUsuarioConPermisos(['firma_electronica.sign']);
        $usuarioB = $this->crearUsuarioConPermisos(['firma_electronica.sign']);

        $materialA = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'USUARIO A',
            rfc: 'USAA800101AAA',
        );

        /** @var FirmaCertificadoUsuarioService $boveda */
        $boveda = app(FirmaCertificadoUsuarioService::class);
        $certUsuarioA = $boveda->registrarCertificado(
            usuario: $usuarioA,
            contenidoCer: $materialA['cert_der'],
            alias: 'Mi e.firma en MinIO',
            predeterminado: true,
        );

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $objetivo = new FirmaPayloadData(
            tipo: 'framework.acta',
            id: 42,
            cadenaOriginal: '||acta|42|ok||',
        );

        // Usuario A firma usando su certificado guardado en MinIO
        $resultado = $service->firmar(
            new FirmaSolicitudData('framework.acta', $usuarioA, $objetivo),
            CredencialesFirmaData::fromArchivosServidor(
                llavePrivadaContenido: $materialA['key_der_pkcs8_encrypted'],
                passphrase: $materialA['passphrase'],
                certificadoUsuarioUuid: $certUsuarioA->uuid,
            ),
        );

        $this->assertSame($materialA['serial_hex'], $resultado->certificado->numeroSerie);
        Event::assertDispatched(DocumentoFirmado::class);

        // Usuario B intenta firmar con el UUID del certificado de Usuario A -> debe fallar con 403/FirmaNoAutorizadaException
        $credencialesB = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $materialA['key_der_pkcs8_encrypted'],
            passphrase: $materialA['passphrase'],
            certificadoUsuarioUuid: $certUsuarioA->uuid,
        );

        try {
            $service->firmar(
                new FirmaSolicitudData('framework.acta', $usuarioB, $objetivo),
                $credencialesB,
            );
            $this->fail('Se esperaba FirmaNoAutorizadaException cuando usuario B intenta usar certificado de usuario A.');
        } catch (FirmaNoAutorizadaException $e) {
            $this->assertSame('certificado_usuario_no_autorizado', $e->codigoAuditable());
        }

        $this->assertNull($credencialesB->llavePrivadaContenido());
        Event::assertDispatched(FirmaFallida::class, fn (FirmaFallida $e): bool => $e->codigoMotivo === 'certificado_usuario_no_autorizado');
    }

    public function test_firma_en_modo_cliente_zero_knowledge(): void
    {
        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign']);
        $material = OpenSslTestCertificateFactory::createSelfSigned(commonName: 'CLIENTE ZK');
        $cadena = '||cliente|zk|2026||';

        $privateKey = openssl_pkey_get_private($material['key_pem_encrypted'], $material['passphrase']);
        $this->assertNotFalse($privateKey);
        openssl_sign($cadena, $rawSig, $privateKey, OPENSSL_ALGO_SHA256);
        $firmaBase64 = base64_encode($rawSig);

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $resultado = $service->firmar(
            new FirmaSolicitudData('framework.zk', $usuario, new FirmaPayloadData('zk', '1', $cadena)),
            CredencialesFirmaData::fromFirmaCliente(
                firmaBase64: $firmaBase64,
                certificadoContenido: $material['cert_pem'],
            ),
        );

        $this->assertSame(ModoFirmaElectronica::CLIENTE, $resultado->modo);
        $this->assertSame($firmaBase64, $resultado->firmaBase64);
        $this->assertTrue(FirmaElectronicaRegistro::query()->where('uuid', $resultado->registroUuid)->exists());
    }

    public function test_valida_politica_rfc_y_emite_firma_fallida_sin_secretos(): void
    {
        Event::fake([FirmaFallida::class]);
        config()->set('firma_electronica.policies.require_rfc_match', true);

        $usuario = $this->crearUsuarioConPermisos(['firma_electronica.sign']);
        $usuario->setConfig('rfc', 'OTRO900101ZZZ');

        $material = OpenSslTestCertificateFactory::createSelfSigned(rfc: 'PEPJ850101ABC');

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $credenciales = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $material['key_der_pkcs8_encrypted'],
            passphrase: $material['passphrase'],
            certificadoContenido: $material['cert_der'],
        );

        try {
            $service->firmar(
                new FirmaSolicitudData('framework.rfc', $usuario, new FirmaPayloadData('doc', 1, 'cadena')),
                $credenciales,
            );
            $this->fail('Se esperaba IdentidadFirmanteNoCoincideException.');
        } catch (IdentidadFirmanteNoCoincideException $e) {
            $this->assertSame('rfc_no_coincide', $e->codigoAuditable());
        }

        $this->assertNull($credenciales->llavePrivadaContenido());
        $this->assertNull($credenciales->passphrase());
        Event::assertDispatched(FirmaFallida::class, fn (FirmaFallida $e): bool => $e->codigoMotivo === 'rfc_no_coincide');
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
