<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditIntegrityService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditIntegrityServiceTest extends TestCase
{
    private AuditIntegrityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('audit.integrity.enabled', true);
        config()->set('audit.integrity.hmac_key', 'test-hmac-secret-key-2026');
        $this->service = new AuditIntegrityService();
    }

    #[Test]
    public function firma_y_verifica_cadena_hmac_sha256_de_multiples_documentos(): void
    {
        $created = Carbon::parse('2026-12-01 14:00:00', 'UTC');

        $doc1 = $this->service->signDocument([
            'event_uuid' => 'evt-1',
            'accion' => ['permiso' => 'users.create', 'status' => 201],
            'datos' => ['payload' => ['nombres' => 'Ana']],
            'created_at' => $created,
        ], AuditIntegrityService::GENESIS_HASH);

        /** @var array<string, mixed> $int1 */
        $int1 = $doc1['integridad'];
        $this->assertSame(AuditIntegrityService::GENESIS_HASH, $int1['prev_hash']);
        $this->assertSame(AuditIntegrityService::ALGORITHM, $int1['algoritmo']);
        $this->assertIsString($int1['hash']);
        $this->assertSame(64, strlen($int1['hash']));

        $doc2 = $this->service->signDocument([
            'event_uuid' => 'evt-2',
            'accion' => ['permiso' => 'users.update', 'status' => 200],
            'datos' => ['payload' => ['nombres' => 'Carlos']],
            'created_at' => $created->copy()->addSecond(),
        ], $int1['hash']);

        /** @var array<string, mixed> $int2 */
        $int2 = $doc2['integridad'];
        $this->assertIsString($int2['hash']);

        $doc3 = $this->service->signDocument([
            'event_uuid' => 'evt-3',
            'accion' => ['permiso' => 'users.delete', 'status' => 200],
            'datos' => ['payload' => []],
            'created_at' => $created->copy()->addSeconds(2),
        ], $int2['hash']);

        $report = $this->service->verifyChain([$doc1, $doc2, $doc3]);

        $this->assertTrue($report['valid']);
        $this->assertSame(3, $report['checked']);
        $this->assertSame(3, $report['signed_count']);
        $this->assertSame(0, $report['unsigned_count']);
        $this->assertSame([], $report['invalid_hashes']);
        $this->assertSame([], $report['broken_links']);
    }

    #[Test]
    public function detecta_manipulacion_de_contenido_y_ruptura_de_encadenamiento(): void
    {
        $doc1 = $this->service->signDocument([
            'event_uuid' => 'evt-1',
            'datos' => ['payload' => ['monto' => 100]],
            'created_at' => Carbon::parse('2026-12-01 14:00:00', 'UTC'),
        ], AuditIntegrityService::GENESIS_HASH);

        /** @var array<string, mixed> $int1 */
        $int1 = $doc1['integridad'];
        /** @var string $hash1 */
        $hash1 = $int1['hash'];

        $doc2 = $this->service->signDocument([
            'event_uuid' => 'evt-2',
            'datos' => ['payload' => ['monto' => 200]],
            'created_at' => Carbon::parse('2026-12-01 14:00:01', 'UTC'),
        ], $hash1);

        /** @var array<string, mixed> $int2 */
        $int2 = $doc2['integridad'];
        /** @var string $hash2 */
        $hash2 = $int2['hash'];

        $doc3 = $this->service->signDocument([
            'event_uuid' => 'evt-3',
            'datos' => ['payload' => ['monto' => 300]],
            'created_at' => Carbon::parse('2026-12-01 14:00:02', 'UTC'),
        ], $hash2);

        // Escenario A: Alteración directa de datos en doc2
        $tamperedDoc2 = $doc2;
        $tamperedDoc2['datos'] = ['payload' => ['monto' => 999999]];
        $this->assertFalse($this->service->verifyDocument($tamperedDoc2));

        $reportTampered = $this->service->verifyChain([$doc1, $tamperedDoc2, $doc3]);
        $this->assertFalse($reportTampered['valid']);
        $this->assertSame(['evt-2'], $reportTampered['invalid_hashes']);

        // Escenario B: Eliminación del registro intermedio (doc2 borrado -> doc3 rompe enlace con doc1)
        $reportDeletedMiddle = $this->service->verifyChain([$doc1, $doc3]);
        $this->assertFalse($reportDeletedMiddle['valid']);
        $this->assertSame([], $reportDeletedMiddle['invalid_hashes']);
        $this->assertSame(['evt-3'], $reportDeletedMiddle['broken_links']);
    }

    #[Test]
    public function serializacion_canonica_es_determinista_ante_orden_de_claves_y_fechas_bson(): void
    {
        $ts = Carbon::parse('2026-12-01 15:30:45', 'UTC');

        $signed = $this->service->signDocument([
            'event_uuid' => 'evt-canon',
            'z_field' => ['b' => 2, 'a' => 1],
            'a_field' => 'ok',
            'created_at' => $ts,
        ], AuditIntegrityService::GENESIS_HASH);

        // Simulamos lectura de vuelta desde MongoDB: orden diferente de claves + _id + UTCDateTime
        $fromMongo = [
            '_id' => '674c82001234567890abcdef',
            'a_field' => 'ok',
            'created_at' => new UTCDateTime($ts->getTimestampMs()),
            'event_uuid' => 'evt-canon',
            'integridad' => $signed['integridad'],
            'z_field' => ['a' => 1, 'b' => 2],
        ];

        $this->assertTrue($this->service->verifyDocument($fromMongo));
    }

    #[Test]
    public function sign_and_persist_encadena_automaticamente_usando_cache_de_ultimo_hash(): void
    {
        $stored = [];
        $persister = static function (array $doc) use (&$stored): void {
            $stored[] = $doc;
        };

        $this->service->rememberLastHash(AuditIntegrityService::GENESIS_HASH);

        $first = $this->service->signAndPersist(['event_uuid' => 'seq-1', 'val' => 1], $persister);
        $second = $this->service->signAndPersist(['event_uuid' => 'seq-2', 'val' => 2], $persister);

        $this->assertCount(2, $stored);
        /** @var array<string, mixed> $firstInt */
        $firstInt = $first['integridad'];
        /** @var array<string, mixed> $secondInt */
        $secondInt = $second['integridad'];

        $this->assertSame(AuditIntegrityService::GENESIS_HASH, $firstInt['prev_hash']);
        $this->assertSame($firstInt['hash'], $secondInt['prev_hash']);
        $this->assertTrue($this->service->verifyChain($stored)['valid']);
    }
}
