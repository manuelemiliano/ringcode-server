<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditFallbackStorage;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditFallbackStorageTest extends TestCase
{
    private string $tempDir;

    private AuditFallbackStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/manuti_audit_fallback_' . uniqid('', true);
        config()->set('audit.fallback.enabled', true);
        config()->set('audit.fallback.path', $this->tempDir);

        $this->storage = new AuditFallbackStorage();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*');
            if (is_array($files)) {
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
            @rmdir($this->tempDir);
        }

        parent::tearDown();
    }

    #[Test]
    public function cifra_en_disco_y_rehidrata_fechas_carbon_al_leer(): void
    {
        $created = Carbon::parse('2026-12-01 16:00:00', 'UTC');
        $retentionUntil = $created->copy()->addDays(365);

        $doc = [
            'event_uuid' => 'evt-fallback-01',
            'correlation_id' => 'req-2026-fall',
            'datos' => ['payload' => ['mensaje' => 'DatoConfidencial123']],
            'created_at' => $created,
            'retencion_hasta' => $retentionUntil,
        ];

        $path = $this->storage->store($doc, 'Connection refused');

        $this->assertFileExists($path);
        $this->assertSame(1, $this->storage->countPending());

        // El archivo en disco debe estar cifrado (no debe contener texto plano)
        $rawContents = file_get_contents($path);
        $this->assertIsString($rawContents);
        $this->assertStringNotContainsString('DatoConfidencial123', $rawContents);
        $this->assertStringNotContainsString('evt-fallback-01', $rawContents);

        // Al leer se descifra y rehidrata Carbon UTC
        $restored = $this->storage->readDocument($path);
        $this->assertSame('evt-fallback-01', $restored['event_uuid']);
        $this->assertSame('req-2026-fall', $restored['correlation_id']);
        $this->assertInstanceOf(Carbon::class, $restored['created_at']);
        $this->assertInstanceOf(Carbon::class, $restored['retencion_hasta']);
        $this->assertTrue($created->equalTo($restored['created_at']));
        $this->assertTrue($retentionUntil->equalTo($restored['retencion_hasta']));
    }

    #[Test]
    public function replay_elimina_exitosos_y_conserva_cifrados_los_fallidos(): void
    {
        $this->storage->store(['event_uuid' => 'evt-ok', 'created_at' => now()], 'Mongo down');
        $this->storage->store(['event_uuid' => 'evt-fail', 'created_at' => now()], 'Mongo down');

        $this->assertSame(2, $this->storage->countPending());

        $replayedIds = [];
        $summary = $this->storage->replayPending(10, static function (array $doc) use (&$replayedIds): void {
            if (($doc['event_uuid'] ?? null) === 'evt-fail') {
                throw new \RuntimeException('Mongo aún inestable');
            }
            $replayedIds[] = $doc['event_uuid'];
        });

        $this->assertSame(['evt-ok'], $replayedIds);
        $this->assertSame(1, $summary['replayed']);
        $this->assertSame(1, $summary['failed']);
        $this->assertSame(1, $summary['remaining']);
        $this->assertSame(1, $this->storage->countPending());
    }

    #[Test]
    public function reporta_estado_habilitado_directorio_y_cero_pendientes_cuando_no_existe_carpeta(): void
    {
        $this->assertTrue($this->storage->isEnabled());
        $this->assertSame($this->tempDir, $this->storage->directory());
        $this->assertSame([], $this->storage->listPendingFiles());
        $this->assertSame(0, $this->storage->countPending());

        config()->set('audit.fallback.enabled', false);
        $this->assertFalse($this->storage->isEnabled());
    }

    #[Test]
    public function replay_respeta_el_limite_de_lote(): void
    {
        $this->storage->store(['event_uuid' => 'evt-1', 'created_at' => now()]);
        $this->storage->store(['event_uuid' => 'evt-2', 'created_at' => now()]);
        $this->storage->store(['event_uuid' => 'evt-3', 'created_at' => now()]);

        $summary = $this->storage->replayPending(2, static function (array $doc): void {
            // OK
        });

        $this->assertSame(2, $summary['replayed']);
        $this->assertSame(0, $summary['failed']);
        $this->assertSame(1, $summary['remaining']);
    }

    #[Test]
    public function read_document_lanza_excepcion_ante_archivo_inexistente_o_corrupto(): void
    {
        mkdir($this->tempDir, 0750, true);
        $corruptPath = $this->tempDir . '/corrupt.audit.enc';
        file_put_contents($corruptPath, 'no-es-cifrado-valido');

        $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);
        $this->storage->readDocument($corruptPath);
    }
}
