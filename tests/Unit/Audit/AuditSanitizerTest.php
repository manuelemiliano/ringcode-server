<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Enums\AuditCaptureMode;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\ResolvedAuditPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditSanitizerTest extends TestCase
{
    private AuditSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new AuditSanitizer();
    }

    /**
     * @param list<string> $allowlist
     * @param list<string> $denylist
     * @param list<string> $maskedFields
     */
    private function makePolicy(
        AuditCaptureMode $mode = AuditCaptureMode::PayloadFiltered,
        array $allowlist = [],
        array $denylist = ['password', 'token', 'secret', 'api_key'],
        array $maskedFields = ['correo', 'telefono_movil', 'celular'],
    ): ResolvedAuditPolicy {
        return new ResolvedAuditPolicy(
            policyId: 10,
            source: 'permission',
            policyName: 'Test Policy',
            auditable: true,
            captureMode: $mode,
            allowlist: $allowlist,
            denylist: $denylist,
            maskedFields: $maskedFields,
            samplingRate: 100,
            retentionDays: 365,
            legalHoldDefault: false,
        );
    }

    #[Test]
    public function omite_payload_en_modos_metadata_only_y_diff(): void
    {
        $payload = ['nombres' => 'Ana', 'correo' => 'ana@dominio.com'];

        $metaResult = $this->sanitizer->sanitizePayload($payload, $this->makePolicy(AuditCaptureMode::MetadataOnly));
        $diffResult = $this->sanitizer->sanitizePayload($payload, $this->makePolicy(AuditCaptureMode::DiffAntesDespues));

        $this->assertSame([], $metaResult->data);
        $this->assertSame([], $diffResult->data);
    }

    #[Test]
    public function aplica_allowlist_estricta_con_rutas_anidadas_y_comodines_y_prevalece_denylist(): void
    {
        $policy = $this->makePolicy(
            mode: AuditCaptureMode::PayloadFiltered,
            allowlist: ['nombres', 'direccion.ciudad', 'items.*.sku', 'secret'],
            denylist: ['secret'],
            maskedFields: [],
        );

        $payload = [
            'nombres' => 'Carlos',
            'apellido' => 'NoPermitido',
            'secret' => 'debe-eliminarse-siempre',
            'direccion' => [
                'ciudad' => 'CDMX',
                'calle' => 'Privada 123',
            ],
            'items' => [
                ['sku' => 'SKU-01', 'precio_costo' => 100],
                ['sku' => 'SKU-02', 'precio_costo' => 200],
            ],
        ];

        $result = $this->sanitizer->sanitizePayload($payload, $policy);

        $this->assertSame([
            'nombres' => 'Carlos',
            'direccion' => ['ciudad' => 'CDMX'],
            'items' => [
                ['sku' => 'SKU-01'],
                ['sku' => 'SKU-02'],
            ],
        ], $result->data);
        $this->assertContains('secret', $result->excludedFields);
    }

    #[Test]
    public function enmascara_recursivamente_pii_rfc_curp_correo_telefono_tokens_y_json_embebido(): void
    {
        $policy = $this->makePolicy(
            mode: AuditCaptureMode::FullSanitized,
            allowlist: [],
            denylist: ['password', 'secret'],
            maskedFields: ['correo', 'telefono_movil', 'numero_cuenta'],
        );

        $embeddedJson = json_encode([
            'correo' => 'interno@empresa.mx',
            'secret' => 'super-secreto',
            'rfc' => 'XAXX010101000',
        ], JSON_THROW_ON_ERROR);

        $payload = [
            'nombres' => 'Carlos',
            'correo' => 'carlos.perez@dominio.com',
            'telefono_movil' => '+52 55 1234 5678',
            'numero_cuenta' => '123456789012',
            'password' => 'MiClave123!',
            'perfil' => [
                'curp' => 'GODE850101HDFRRL01',
                'rfc' => 'GODE850101AB1',
                'notas' => 'Contactar a maria@ejemplo.org con Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTYifQ.sig12345678',
                'access_token' => 'tok_live_999999999',
                'raw_json' => $embeddedJson,
            ],
        ];

        $result = $this->sanitizer->sanitizePayload($payload, $policy);

        $this->assertArrayNotHasKey('password', $result->data);
        $this->assertSame('Carlos', $result->data['nombres']);
        $this->assertSame('c***@dominio.com', $result->data['correo']);
        $this->assertSame('****5678', $result->data['telefono_movil']);
        $this->assertSame('****9012', $result->data['numero_cuenta']);

        /** @var array<string, mixed> $perfil */
        $perfil = $result->data['perfil'];
        $this->assertSame('GODE************01', $perfil['curp']);
        $this->assertSame('GODE*******B1', $perfil['rfc']);
        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $perfil['access_token']);
        $this->assertIsString($perfil['notas']);
        $this->assertStringContainsString('m***@ejemplo.org', $perfil['notas']);
        $this->assertStringContainsString('Bearer [REDACTED]', $perfil['notas']);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', $perfil['notas']);

        // Verificar JSON embebido sanitizado
        $this->assertIsString($perfil['raw_json']);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($perfil['raw_json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('secret', $decoded);
        $this->assertSame('i***@empresa.mx', $decoded['correo']);
        $this->assertSame('XAXX*******00', $decoded['rfc']);

        $this->assertContains('password', $result->redactedFields);
        $this->assertContains('correo', $result->redactedFields);
        $this->assertContains('telefono_movil', $result->redactedFields);
        $this->assertContains('perfil.access_token', $result->redactedFields);
        $this->assertContains('perfil.raw_json.secret', $result->redactedFields);
    }

    #[Test]
    public function sanitiza_query_strings_y_credenciales_en_urls(): void
    {
        $policy = $this->makePolicy(
            denylist: ['token', 'api_key', 'password'],
            maskedFields: ['correo'],
        );

        $url = 'https://admin:miClave@api.manuti.local:8443/v1/usuarios?correo=ana@dominio.com&token=abc123&page=2&curp=GODE850101HDFRRL01';
        $result = $this->sanitizer->sanitizeUrl($url, $policy);

        $this->assertStringContainsString('https://***:***@api.manuti.local:8443/v1/usuarios?', $result['url']);
        $this->assertStringNotContainsString('miClave', $result['url']);
        $this->assertStringNotContainsString('abc123', $result['url']);
        $this->assertStringContainsString('page=2', $result['url']);
        $this->assertStringContainsString(rawurlencode('a***@dominio.com'), $result['url']);
        $this->assertStringContainsString('GODE%2A%2A%2A%2A%2A%2A%2A%2A%2A%2A%2A%2A01', $result['url']);

        $this->assertContains('url.credentials', $result['redacted_fields']);
        $this->assertContains('query.token', $result['redacted_fields']);
        $this->assertContains('query.correo', $result['redacted_fields']);
    }

    #[Test]
    public function sanitiza_cabeceras_http_ocultando_tokens_cookies_y_pii(): void
    {
        $policy = $this->makePolicy();

        $headers = [
            'Authorization' => 'Bearer secreto-super-largo',
            'Cookie' => 'manuti_session=xyz789',
            'X-API-Key' => 'key_live_12345',
            'X-Custom-Contact' => 'soporte@manuti.mx',
            'Accept' => 'application/json',
        ];

        $result = $this->sanitizer->sanitizeHeaders($headers, $policy);

        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $result->data['Authorization']);
        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $result->data['Cookie']);
        $this->assertSame(AuditSanitizer::REDACTED_PLACEHOLDER, $result->data['X-API-Key']);
        $this->assertSame('s***@manuti.mx', $result->data['X-Custom-Contact']);
        $this->assertSame('application/json', $result->data['Accept']);

        $this->assertContains('header.authorization', $result->redactedFields);
        $this->assertContains('header.cookie', $result->redactedFields);
        $this->assertContains('header.x-api-key', $result->redactedFields);
        $this->assertContains('header.x-custom-contact', $result->redactedFields);
    }

    #[Test]
    public function respeta_profundidad_maxima_de_recursion(): void
    {
        config()->set('audit.sanitizer.max_depth', 3);

        $policy = $this->makePolicy(denylist: [], maskedFields: []);
        $deep = ['l1' => ['l2' => ['l3' => ['l4' => 'valor']]]];

        $result = $this->sanitizer->sanitizePayload($deep, $policy);

        /** @var array<string, mixed> $l1 */
        $l1 = $result->data['l1'];
        /** @var array<string, mixed> $l2 */
        $l2 = $l1['l2'];
        /** @var array<string, mixed> $l3 */
        $l3 = $l2['l3'];
        $this->assertSame('[MAX_DEPTH_TRUNCATED]', $l3['_truncated']);
    }

    #[Test]
    public function sanitize_url_retorna_sin_cambios_si_no_tiene_query_ni_credenciales(): void
    {
        $policy = $this->makePolicy();

        $empty = $this->sanitizer->sanitizeUrl('', $policy);
        $this->assertSame(['url' => '', 'redacted_fields' => []], $empty);

        $plain = $this->sanitizer->sanitizeUrl('https://manuti.local/admin/usuarios/10', $policy);
        $this->assertSame('https://manuti.local/admin/usuarios/10', $plain['url']);
        $this->assertSame([], $plain['redacted_fields']);
    }

    #[Test]
    public function sanitiza_snapshots_objetos_cabeceras_en_arreglo_y_json_invalido(): void
    {
        $policy = $this->makePolicy(
            mode: AuditCaptureMode::DiffAntesDespues,
            denylist: ['secret'],
            maskedFields: ['correo'],
        );

        $snapshot = $this->sanitizer->sanitizeSnapshot([
            'correo' => 'juan@ejemplo.com',
            'secret' => 'omitir',
            'objeto' => new \stdClass(),
            'json_roto' => '{"correo": "roto@ejemplo.com"',
        ], $policy);

        $this->assertArrayNotHasKey('secret', $snapshot->data);
        $this->assertSame('j***@ejemplo.com', $snapshot->data['correo']);
        $this->assertSame('[object:stdClass]', $snapshot->data['objeto']);
        $this->assertIsString($snapshot->data['json_roto']);
        $this->assertStringContainsString('r***@ejemplo.com', $snapshot->data['json_roto']);

        $headers = $this->sanitizer->sanitizeHeaders([
            'X-Emails' => ['uno@ejemplo.com', 'dos@ejemplo.com'],
            'X-Ignored-Object' => new \stdClass(),
            'X-Numeric' => 42,
        ], $policy);

        $this->assertSame(['u***@ejemplo.com', 'd***@ejemplo.com'], $headers->data['X-Emails']);
        $this->assertArrayNotHasKey('X-Ignored-Object', $headers->data);
        $this->assertSame(42, $headers->data['X-Numeric']);
    }
}
