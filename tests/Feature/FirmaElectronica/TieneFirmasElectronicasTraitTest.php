<?php

declare(strict_types=1);

namespace Tests\Feature\FirmaElectronica;

use App\Enums\AuditCaptureMode;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Http\Middleware\AuditMiddleware;
use App\Models\FirmaElectronicaRegistro;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\ResolvedAuditPolicy;
use App\Traits\TieneFirmasElectronicas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class TieneFirmasElectronicasTraitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('dummy_firmables')) {
            Schema::create('dummy_firmables', function (Blueprint $table): void {
                $table->id();
                $table->string('titulo');
                $table->timestamps();
            });
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('dummy_firmables');
        parent::tearDown();
    }

    public function test_trait_tiene_firmas_electronicas_resuelve_relaciones_y_contextos(): void
    {
        $usuario = Usuario::factory()->create();
        $documento = DummyFirmableModel::create(['titulo' => 'Acta Constitutiva']);

        $this->assertFalse($documento->estaFirmadoElectronicamente());
        $this->assertNull($documento->ultimaFirmaValida());

        $registroRevocado = FirmaElectronicaRegistro::create([
            'contexto' => 'framework.legal',
            'firmable_type' => $documento->getMorphClass(),
            'firmable_id' => (string) $documento->id,
            'actor_type' => $usuario->getMorphClass(),
            'actor_id' => (string) $usuario->id,
            'modo_firma' => ModoFirmaElectronica::SERVIDOR,
            'driver' => 'openssl_efirma',
            'algoritmo' => AlgoritmoFirma::SHA256,
            'hash_documento' => hash('sha256', 'doc1'),
            'cadena_original' => '|doc1|',
            'firma_digital' => base64_encode('sig1'),
            'certificado_serie' => '00001000000500000001',
            'certificado_emisor' => 'CN=SAT',
            'certificado_sujeto_nombre' => 'JUAN PEREZ',
            'certificado_sujeto_rfc' => 'PELJ850101ABC',
            'certificado_vigente_desde' => CarbonImmutable::now()->subYear(),
            'certificado_vigente_hasta' => CarbonImmutable::now()->addYear(),
            'certificado_pem' => '-----BEGIN CERTIFICATE-----MOCK-----END CERTIFICATE-----',
            'estado_revocacion' => EstadoRevocacionCertificado::REVOCADO,
            'firmado_en' => CarbonImmutable::now()->subDay(),
        ]);

        // Una firma revocada no cuenta como firma válida
        $this->assertFalse($documento->estaFirmadoElectronicamente('framework.legal'));
        $this->assertCount(1, $documento->firmasElectronicas);

        $registroValido = FirmaElectronicaRegistro::create([
            'contexto' => 'framework.legal',
            'firmable_type' => $documento->getMorphClass(),
            'firmable_id' => (string) $documento->id,
            'actor_type' => $usuario->getMorphClass(),
            'actor_id' => (string) $usuario->id,
            'modo_firma' => ModoFirmaElectronica::CLIENTE,
            'driver' => 'openssl_efirma',
            'algoritmo' => AlgoritmoFirma::SHA256,
            'hash_documento' => hash('sha256', 'doc1'),
            'cadena_original' => '|doc1|',
            'firma_digital' => base64_encode('sig2'),
            'certificado_serie' => '00001000000500000002',
            'certificado_emisor' => 'CN=SAT',
            'certificado_sujeto_nombre' => 'JUAN PEREZ',
            'certificado_sujeto_rfc' => 'PELJ850101ABC',
            'certificado_vigente_desde' => CarbonImmutable::now()->subYear(),
            'certificado_vigente_hasta' => CarbonImmutable::now()->addYear(),
            'certificado_pem' => '-----BEGIN CERTIFICATE-----MOCK2-----END CERTIFICATE-----',
            'estado_revocacion' => EstadoRevocacionCertificado::VIGENTE,
            'firmado_en' => CarbonImmutable::now(),
        ]);

        $this->assertTrue($documento->estaFirmadoElectronicamente());
        $this->assertTrue($documento->estaFirmadoElectronicamente('framework.legal'));
        $this->assertFalse($documento->estaFirmadoElectronicamente('otro.contexto'));
        $this->assertSame($registroValido->id, $documento->ultimaFirmaValida('framework.legal')?->id);
        $this->assertNotSame($registroRevocado->id, $documento->ultimaFirmaValida()?->id);
        $this->assertSame($documento->id, $registroValido->firmable?->getKey());
        $this->assertSame($usuario->id, $registroValido->actor?->getKey());
    }

    public function test_auditoria_excluye_blobs_pesados_y_sanitiza_secretos_criptograficos(): void
    {
        /** @var AuditChangeCollector $collector */
        $collector = app(AuditChangeCollector::class);
        $collector->start();

        $usuario = Usuario::factory()->create();
        $documento = DummyFirmableModel::create(['titulo' => 'Oficio Auditado']);

        FirmaElectronicaRegistro::create([
            'contexto' => 'framework.audit',
            'firmable_type' => $documento->getMorphClass(),
            'firmable_id' => (string) $documento->id,
            'actor_type' => $usuario->getMorphClass(),
            'actor_id' => (string) $usuario->id,
            'modo_firma' => ModoFirmaElectronica::SERVIDOR,
            'driver' => 'openssl_efirma',
            'algoritmo' => AlgoritmoFirma::SHA256,
            'hash_documento' => hash('sha256', 'audit'),
            'cadena_original' => '|audit|',
            'firma_digital' => base64_encode('sig'),
            'certificado_serie' => '00001000000500000003',
            'certificado_emisor' => 'CN=SAT',
            'certificado_vigente_desde' => CarbonImmutable::now()->subYear(),
            'certificado_vigente_hasta' => CarbonImmutable::now()->addYear(),
            'certificado_pem' => 'PEM_MUY_PESADO_EXCLUIDO',
            'sello_tiempo_token' => 'TST_MUY_PESADO_EXCLUIDO',
            'estado_revocacion' => EstadoRevocacionCertificado::NO_VERIFICADO,
            'firmado_en' => CarbonImmutable::now(),
        ]);

        $changes = $collector->flushAndStop();
        $registroChange = collect($changes)->firstWhere('entity', 'FirmaElectronicaRegistro');

        $this->assertIsArray($registroChange);
        $this->assertArrayNotHasKey('certificado_pem', $registroChange['after']);
        $this->assertArrayNotHasKey('sello_tiempo_token', $registroChange['after']);

        // Verificar que AuditMiddleware::SYNC_STRIP_FIELDS contiene los campos críticos de FEA
        $reflection = new ReflectionClass(AuditMiddleware::class);
        /** @var list<string> $stripFields */
        $stripFields = $reflection->getConstant('SYNC_STRIP_FIELDS');
        foreach (['llave_privada', 'key_file', 'key_base64', 'key_pem', 'contrasena_llave', 'password_llave', 'passphrase', 'tsa_password', 'ca_api_token'] as $field) {
            $this->assertContains($field, $stripFields);
        }

        // Verificar que AuditSanitizer redacta todos los secretos de FEA
        /** @var AuditSanitizer $sanitizer */
        $sanitizer = app(AuditSanitizer::class);
        $policy = new ResolvedAuditPolicy(
            policyId: null,
            source: 'test',
            policyName: 'test-fea',
            auditable: true,
            captureMode: AuditCaptureMode::FullSanitized,
            allowlist: [],
            denylist: [],
            maskedFields: [],
            samplingRate: 100,
            retentionDays: 365,
            legalHoldDefault: false,
        );
        $sanitized = $sanitizer->sanitizePayload([
            'llave_privada' => 'SECRET_KEY',
            'contrasena_llave' => 'SECRET_PASS',
            'tsa_password' => 'TSA_SECRET',
            'ca_api_token' => 'CA_SECRET',
            'alias' => 'Mi Certificado',
        ], $policy);

        $this->assertArrayNotHasKey('llave_privada', $sanitized->data);
        $this->assertArrayNotHasKey('contrasena_llave', $sanitized->data);
        $this->assertArrayNotHasKey('tsa_password', $sanitized->data);
        $this->assertArrayNotHasKey('ca_api_token', $sanitized->data);
        $this->assertContains('llave_privada', $sanitized->excludedFields);
        $this->assertContains('contrasena_llave', $sanitized->excludedFields);
        $this->assertContains('tsa_password', $sanitized->excludedFields);
        $this->assertContains('ca_api_token', $sanitized->excludedFields);
        $this->assertSame('Mi Certificado', $sanitized->data['alias']);
    }
}

class DummyFirmableModel extends Model
{
    use TieneFirmasElectronicas;

    protected $table = 'dummy_firmables';

    protected $fillable = ['titulo'];
}
