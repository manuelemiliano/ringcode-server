<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Contracts\FirmaElectronica\FirmaDriver;
use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Contracts\FirmaElectronica\FirmaPostProcessor;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Events\FirmaElectronica\DocumentoFirmado;
use App\Events\FirmaElectronica\FirmaFallida;
use App\Events\FirmaElectronica\FirmaSolicitada;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use App\Http\Middleware\CheckActiveSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Drivers\LocalMockFirmaDriver;
use App\Services\FirmaElectronica\FirmaElectronicaManager;
use App\Services\FirmaElectronica\FirmableTargetRegistry;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Database\Seeders\FirmaElectronicaPermissionsSeeder;
use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaExtensibilityTest extends TestCase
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

    public function test_post_processor_y_authorizer_por_contexto(): void
    {
        $usuario = $this->crearUsuarioConPermiso('firma_electronica.sign');
        $material = OpenSslTestCertificateFactory::createSelfSigned(commonName: 'EXTENSIBILIDAD');

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $postProcessed = [];
        $service->registerPostProcessor('paquete.oficio', new class($postProcessed) implements FirmaPostProcessor {
            /** @param array<int, string> $log */
            public function __construct(private array &$log) {}

            public function procesar(FirmaResultadoData $resultado, Firmable|FirmaPayloadData $objetivo, FirmaSolicitudData $solicitud): void
            {
                $this->log[] = $solicitud->contexto.':'.$resultado->registroUuid.':'.$objetivo->firmableId();
            }
        });

        $service->registerAuthorizer('paquete.oficio', static function (FirmaActor $actor, Firmable $objetivo, array $opciones): bool {
            return ($opciones['permitido'] ?? true) === true;
        });

        $objetivo = new FirmaPayloadData('paquete.oficio_doc', 'OF-2026-01', '||OF-2026-01||');

        // 1. Autorizado -> firma y ejecuta post-procesador
        $resultado = $service->firmar(
            new FirmaSolicitudData('paquete.oficio', $usuario, $objetivo, opciones: ['permitido' => true]),
            CredencialesFirmaData::fromArchivosServidor(
                $material['key_der_pkcs8_encrypted'],
                $material['passphrase'],
                $material['cert_der'],
            ),
        );

        $this->assertCount(1, $postProcessed);
        $this->assertSame('paquete.oficio:'.$resultado->registroUuid.':OF-2026-01', $postProcessed[0]);

        // 2. Rechazado por authorizer -> lanza FirmaNoAutorizadaException y no ejecuta post-procesador
        Event::fake([FirmaFallida::class]);

        try {
            $service->firmar(
                new FirmaSolicitudData('paquete.oficio', $usuario, $objetivo, opciones: ['permitido' => false]),
                CredencialesFirmaData::fromArchivosServidor(
                    $material['key_der_pkcs8_encrypted'],
                    $material['passphrase'],
                    $material['cert_der'],
                ),
            );
            $this->fail('Se esperaba FirmaNoAutorizadaException cuando el authorizer retorna false.');
        } catch (FirmaNoAutorizadaException $e) {
            $this->assertSame('autorizador_contexto_denegado', $e->codigoAuditable());
        }

        $this->assertCount(1, $postProcessed);
        Event::assertDispatched(FirmaFallida::class, fn (FirmaFallida $e): bool => $e->codigoMotivo === 'autorizador_contexto_denegado');
    }

    public function test_listener_de_firma_solicitada_puede_abortar_operacion(): void
    {
        $usuario = $this->crearUsuarioConPermiso('firma_electronica.sign');
        $material = OpenSslTestCertificateFactory::createSelfSigned();

        Event::listen(FirmaSolicitada::class, static function (FirmaSolicitada $event): void {
            if ($event->contexto === 'contexto.bloqueado') {
                throw new FirmaNoAutorizadaException('Bloqueado por listener de dominio.', 'bloqueo_listener');
            }
        });

        $fallos = [];
        Event::listen(FirmaFallida::class, static function (FirmaFallida $event) use (&$fallos): void {
            $fallos[] = $event->codigoMotivo;
        });

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        try {
            $service->firmar(
                new FirmaSolicitudData('contexto.bloqueado', $usuario, new FirmaPayloadData('doc', 1, 'abc')),
                CredencialesFirmaData::fromArchivosServidor(
                    $material['key_der_pkcs8_encrypted'],
                    $material['passphrase'],
                    $material['cert_der'],
                ),
            );
            $this->fail('Se esperaba FirmaNoAutorizadaException desde listener de FirmaSolicitada.');
        } catch (FirmaNoAutorizadaException $e) {
            $this->assertSame('bloqueo_listener', $e->codigoAuditable());
        }

        $this->assertSame(['bloqueo_listener'], $fallos);
        $this->assertDatabaseCount('firmas_electronicas', 0);
    }

    public function test_firmable_target_registry_resuelve_objetivos_registrados_y_rechaza_desconocidos(): void
    {
        $usuario = $this->crearUsuarioConPermiso('firma_electronica.sign');

        /** @var FirmableTargetRegistry $registry */
        $registry = app(FirmableTargetRegistry::class);

        $registry->registerFirmableResolver(
            'paquete.acta',
            static fn (string $type, string $id, FirmaActor $actor): ?Firmable => $type === 'acta' && $id === '99'
                ? new FirmaPayloadData('acta', '99', '||acta|99||')
                : null,
        );

        $this->assertTrue($registry->hasResolver('paquete.acta'));
        $this->assertContains('paquete.acta', $registry->registeredContexts());

        $resolved = $registry->resolve('paquete.acta', 'acta', '99', $usuario);
        $this->assertSame('||acta|99||', $resolved->firmableCadenaOriginal());

        try {
            $registry->resolve('contexto.inexistente', 'acta', '99', $usuario);
            $this->fail('Se esperaba FirmaNoAutorizadaException para contexto no registrado.');
        } catch (FirmaNoAutorizadaException $e) {
            $this->assertSame('contexto_firmable_no_registrado', $e->codigoAuditable());
        }

        try {
            $registry->resolve('paquete.acta', 'acta', '404', $usuario);
            $this->fail('Se esperaba FirmaNoAutorizadaException para objetivo no encontrado.');
        } catch (FirmaNoAutorizadaException $e) {
            $this->assertSame('firmable_no_encontrado', $e->codigoAuditable());
        }
    }

    public function test_driver_extendido_en_manager_funciona_a_traves_de_firma_service(): void
    {
        $usuario = $this->crearUsuarioConPermiso('firma_electronica.sign');
        $material = OpenSslTestCertificateFactory::createSelfSigned();

        /** @var FirmaElectronicaManager $manager */
        $manager = app(FirmaElectronicaManager::class);
        $manager->extend('custom_mock_ext', static function (Container $container): FirmaDriver {
            return new class($container->make(X509CertificateParser::class)) extends LocalMockFirmaDriver {
                public function nombre(): string
                {
                    return 'custom_mock_ext';
                }
            };
        }, 'Custom Mock Driver');

        $this->assertArrayHasKey('custom_mock_ext', $manager->availableDrivers());

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $resultado = $service->firmar(
            new FirmaSolicitudData(
                contexto: 'framework.custom',
                actor: $usuario,
                objetivo: new FirmaPayloadData('doc', 5, '||custom||'),
                algoritmo: AlgoritmoFirma::SHA256,
                driver: 'custom_mock_ext',
            ),
            CredencialesFirmaData::fromArchivosServidor(
                $material['key_der_pkcs8_encrypted'],
                $material['passphrase'],
                $material['cert_der'],
            ),
        );

        $this->assertSame('custom_mock_ext', $resultado->driver);

        // El driver extendido también debe exponerse en la UI administrativa de configuración
        $admin = $this->crearUsuarioConPermiso('firma_electronica.config.view');
        $this->withoutMiddleware([CheckActiveSession::class])
            ->actingAs($admin)
            ->get(route('admin.firma-electronica.config.index'))
            ->assertOk()
            ->assertSee('custom_mock_ext')
            ->assertSee('Custom Mock Driver');
    }

    public function test_listener_documento_firmado_filtrado_por_contexto(): void
    {
        $usuario = $this->crearUsuarioConPermiso('firma_electronica.sign');
        $material = OpenSslTestCertificateFactory::createSelfSigned();

        $capturados = [];
        Event::listen(DocumentoFirmado::class, static function (DocumentoFirmado $event) use (&$capturados): void {
            if ($event->registro->contexto === 'paquete.solo_este') {
                $capturados[] = $event->registro->uuid;
            }
        });

        /** @var FirmaElectronicaContract $service */
        $service = app(FirmaElectronicaContract::class);

        $service->firmar(
            new FirmaSolicitudData('paquete.otro', $usuario, new FirmaPayloadData('doc', 1, '||otro||')),
            CredencialesFirmaData::fromArchivosServidor(
                $material['key_der_pkcs8_encrypted'],
                $material['passphrase'],
                $material['cert_der'],
            ),
        );

        $resTarget = $service->firmar(
            new FirmaSolicitudData('paquete.solo_este', $usuario, new FirmaPayloadData('doc', 2, '||este||')),
            CredencialesFirmaData::fromArchivosServidor(
                $material['key_der_pkcs8_encrypted'],
                $material['passphrase'],
                $material['cert_der'],
            ),
        );

        $this->assertSame([$resTarget->registroUuid], $capturados);
    }

    private function crearUsuarioConPermiso(string $slug): Usuario
    {
        $usuario = Usuario::factory()->create();
        $role = Role::query()->create([
            'name' => 'Role-'.uniqid(),
            'description' => 'Rol de prueba',
        ]);
        $perm = Permission::query()->where('slug', $slug)->firstOrFail();
        $role->permissions()->sync([$perm->id]);
        $usuario->roles()->sync([$role->id]);

        return $usuario->fresh() ?? $usuario;
    }
}
