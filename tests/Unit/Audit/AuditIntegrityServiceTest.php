<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditIntegrityService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Mockery;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\Model\BSONDocument;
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

    #[Test]
    public function firma_resiste_truncado_de_microsegundos_bson_y_serializacion_to_array_de_eloquent(): void
    {
        // Fecha PHP real con microsegundos no múltiplos de 1000 y zona horaria local (-06:00)
        $created = Carbon::parse('2026-12-01 13:36:56.032432', 'America/Mexico_City');
        $retention = $created->copy()->addDays(1825);

        $signed = $this->service->signDocument([
            'event_uuid' => 'evt-micros',
            'accion' => ['permiso' => 'audit.search', 'status' => 200],
            'legal_hold' => false,
            'retencion_hasta' => $retention,
            'created_at' => $created,
        ], AuditIntegrityService::GENESIS_HASH);

        // 1. Lectura directa desde MongoDB (BSON UTCDateTime trunca .032432 -> .032000)
        $fromMongo = [
            '_id' => new ObjectId(),
            'event_uuid' => 'evt-micros',
            'accion' => new BSONDocument(['permiso' => 'audit.search', 'status' => 200]),
            'legal_hold' => false,
            'retencion_hasta' => new UTCDateTime($retention),
            'created_at' => new UTCDateTime($created),
            'updated_at' => new UTCDateTime($created),
            'integridad' => new BSONDocument(is_array($signed['integridad']) ? $signed['integridad'] : []),
        ];

        $this->assertTrue($this->service->verifyDocument($fromMongo));

        // 2. Serialización Eloquent $log->toArray() (fechas como string ISO-8601 con 6 decimales terminados en 000Z)
        $fromEloquentToArray = [
            'id' => '6b0f21dbb688ce2d5c08ff35',
            'event_uuid' => 'evt-micros',
            'accion' => ['permiso' => 'audit.search', 'status' => 200],
            'legal_hold' => true, // Activar Legal Hold no debe romper la firma forense
            'retencion_hasta' => $retention->copy()->utc()->format('Y-m-d\TH:i:s.v') . '000Z',
            'created_at' => $created->copy()->utc()->format('Y-m-d\TH:i:s.v') . '000Z',
            'updated_at' => $created->copy()->utc()->format('Y-m-d\TH:i:s.v') . '000Z',
            'integridad' => $signed['integridad'],
        ];

        $this->assertTrue($this->service->verifyDocument($fromEloquentToArray));
    }

    #[Test]
    public function normaliza_documentos_bson_anidados_en_verificacion_y_recuperacion_de_ultimo_hash(): void
    {
        $ts1 = Carbon::parse('2026-12-01 19:36:56.032432', 'UTC');
        $ts2 = Carbon::parse('2026-12-01 19:36:57.519876', 'UTC');

        $signed1 = $this->service->signDocument([
            'event_uuid' => 'evt-bson-1',
            'datos' => ['payload' => ['ok' => true]],
            'created_at' => $ts1,
        ], AuditIntegrityService::GENESIS_HASH);

        /** @var array<string, mixed> $int1 */
        $int1 = $signed1['integridad'];
        /** @var string $hash1 */
        $hash1 = $int1['hash'];

        $signed2 = $this->service->signDocument([
            'event_uuid' => 'evt-bson-2',
            'datos' => ['payload' => ['ok' => false]],
            'created_at' => $ts2,
        ], $hash1);

        /** @var array<string, mixed> $int2 */
        $int2 = $signed2['integridad'];
        /** @var string $hash2 */
        $hash2 = $int2['hash'];

        // Documentos con sub-documentos BSONDocument anidados (como entrega ext-mongodb)
        $bsonDoc1 = new BSONDocument([
            '_id' => new ObjectId(),
            'event_uuid' => 'evt-bson-1',
            'datos' => new BSONDocument(['payload' => new BSONDocument(['ok' => true])]),
            'created_at' => new UTCDateTime($ts1),
            'integridad' => new BSONDocument($int1),
        ]);

        $bsonDoc2 = new BSONDocument([
            '_id' => new ObjectId(),
            'event_uuid' => 'evt-bson-2',
            'datos' => new BSONDocument(['payload' => new BSONDocument(['ok' => false])]),
            'created_at' => new UTCDateTime($ts2),
            'integridad' => new BSONDocument($int2),
        ]);

        // 1. Verificar cadena cuando `integridad` y `datos` vienen como BSONDocument
        $report = $this->service->verifyChain([$bsonDoc1->getArrayCopy(), $bsonDoc2->getArrayCopy()]);

        $this->assertTrue($report['valid']);
        $this->assertSame(2, $report['checked']);
        $this->assertSame(2, $report['signed_count']);
        $this->assertSame(0, $report['unsigned_count']);
        $this->assertSame([], $report['invalid_hashes']);
        $this->assertSame([], $report['broken_links']);

        // 2. Recuperar el último hash desde MongoDB con caché fría (BSONDocument devuelto por findOne)
        $this->service->forgetCachedLastHash();
        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('findOne')
            ->once()
            ->andReturn($bsonDoc2);

        $this->assertSame($hash2, $this->service->resolveLastHash($collection));
    }

    #[Test]
    public function reconstruye_orden_de_cadena_concurrente_y_sigue_detectando_eliminaciones(): void
    {
        // doc1 se despachó 10ms después que doc2 pero adquirió el lock primero
        $doc1 = $this->service->signDocument([
            'event_uuid' => 'evt-c1',
            'created_at' => Carbon::parse('2026-12-01 19:36:56.110000', 'UTC'),
        ], AuditIntegrityService::GENESIS_HASH);
        /** @var array<string, mixed> $int1 */
        $int1 = $doc1['integridad'];
        /** @var string $h1 */
        $h1 = $int1['hash'];

        $doc2 = $this->service->signDocument([
            'event_uuid' => 'evt-c2',
            'created_at' => Carbon::parse('2026-12-01 19:36:56.100000', 'UTC'),
        ], $h1);
        /** @var array<string, mixed> $int2 */
        $int2 = $doc2['integridad'];
        /** @var string $h2 */
        $h2 = $int2['hash'];

        $doc3 = $this->service->signDocument([
            'event_uuid' => 'evt-c3',
            'created_at' => Carbon::parse('2026-12-01 19:36:56.200000', 'UTC'),
        ], $h2);

        // 1. Llegando ordenados por created_at ([doc2, doc1, doc3]) la reconstrucción encadena sin falsos positivos
        $ordered = $this->service->orderDocumentsByChain([$doc2, $doc1, $doc3]);
        $reportOk = $this->service->verifyChain($ordered);
        $this->assertTrue($reportOk['valid']);
        $this->assertSame([], $reportOk['broken_links']);

        // 2. Si se elimina doc2 en medio, sigue reportando enlace roto en evt-c3
        $orderedWithGap = $this->service->orderDocumentsByChain([$doc1, $doc3]);
        $reportGap = $this->service->verifyChain($orderedWithGap);
        $this->assertFalse($reportGap['valid']);
        $this->assertSame(['evt-c3'], $reportGap['broken_links']);
    }

    #[Test]
    public function deshabilitado_persiste_sin_firmar_y_verify_document_rechaza_sin_integridad(): void
    {
        config()->set('audit.integrity.enabled', false);
        $this->assertFalse($this->service->isEnabled());

        $persisted = null;
        $result = $this->service->signAndPersist(['event_uuid' => 'evt-plain'], static function (array $doc) use (&$persisted): void {
            $persisted = $doc;
        });

        $this->assertArrayNotHasKey('integridad', $result);
        $this->assertSame($result, $persisted);
        $this->assertFalse($this->service->verifyDocument($result));
    }

    #[Test]
    public function verify_chain_maneja_documentos_sin_firma_y_coleccion_vacia(): void
    {
        $emptyReport = $this->service->verifyChain([]);
        $this->assertTrue($emptyReport['valid']);
        $this->assertSame(0, $emptyReport['checked']);

        $unsigned = ['event_uuid' => 'legacy-1', 'accion' => ['permiso' => 'x']];
        $signed = $this->service->signDocument(['event_uuid' => 'signed-1'], AuditIntegrityService::GENESIS_HASH);

        $report = $this->service->verifyChain([$unsigned, $signed]);
        $this->assertTrue($report['valid']);
        $this->assertSame(2, $report['checked']);
        $this->assertSame(1, $report['signed_count']);
        $this->assertSame(1, $report['unsigned_count']);
    }

    #[Test]
    public function resolve_last_hash_retorna_genesis_cuando_coleccion_esta_vacia(): void
    {
        $this->service->forgetCachedLastHash();
        $collection = Mockery::mock(Collection::class);
        $collection->shouldReceive('findOne')->once()->andReturn(null);

        $this->assertSame(AuditIntegrityService::GENESIS_HASH, $this->service->resolveLastHash($collection));
    }
}
