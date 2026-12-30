<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\GenerateFullArchitectureMap;
use App\Jobs\HandleWebhookJob;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditPolicy;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\CorrelationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreJobsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function handle_webhook_job_registra_eventos_en_log(): void
    {
        Log::spy();

        $job = new HandleWebhookJob(['id' => 1], 'custom.event');
        $job->handle();

        Log::shouldHaveReceived('info')->with('Procesando Webhook Evento: custom.event');
        Log::shouldHaveReceived('info')->with('Evento de webhook no manejado: custom.event');
    }

    #[Test]
    public function generate_full_architecture_map_sube_svg_a_s3_y_maneja_fallos_de_proceso(): void
    {
        Storage::fake('s3');
        $svgPath = storage_path('app/public/full_flow_map.svg');
        $existedBefore = file_exists($svgPath);
        $originalBytes = $existedBefore ? file_get_contents($svgPath) : null;

        try {
            // 1. Fallo de Python: no sube nada a S3
            Process::fake([
                '*' => Process::result(output: '', errorOutput: 'SyntaxError', exitCode: 1),
            ]);

            (new GenerateFullArchitectureMap())->handle();
            Storage::disk('s3')->assertMissing('architecture/full_flow_map.svg');

            // 2. Éxito de Python con archivo local existente -> sube a S3
            if (! is_dir(dirname($svgPath))) {
                mkdir(dirname($svgPath), 0755, true);
            }
            file_put_contents($svgPath, '<svg><text>Map</text></svg>');

            Process::fake([
                '*' => Process::result(output: 'OK', exitCode: 0),
            ]);

            (new GenerateFullArchitectureMap())->handle();
            Storage::disk('s3')->assertExists('architecture/full_flow_map.svg');
        } finally {
            if ($existedBefore && is_string($originalBytes)) {
                file_put_contents($svgPath, $originalBytes);
            } elseif (! $existedBefore && file_exists($svgPath)) {
                @unlink($svgPath);
            }
        }
    }

    #[Test]
    public function process_audit_log_asigna_cola_tags_suprime_no_auditables_y_propaga_fallo_doble(): void
    {
        app(CorrelationContext::class)->set('req-job-unit-1');

        $job = new ProcessAuditLog([
            'usuario_id' => 15,
            'permiso' => 'silent.event',
            'metodo' => 'CLI',
            'url' => 'CLI',
            'status' => 200,
        ]);

        $this->assertSame('auditoria', $job->queue);
        $this->assertSame('req-job-unit-1', $job->data['correlation_id']);
        $this->assertSame([
            'auditoria',
            'user:15',
            'accion:silent.event',
            'correlation:req-job-unit-1',
        ], $job->tags());

        // Política no auditable -> buildDocument retorna null
        AuditPolicy::factory()->forEvent('silent.event')->create(['is_auditable' => false]);
        $docNull = $job->buildDocument(
            app(AuditPolicyResolver::class),
            app(AuditSanitizer::class),
            app(AuditDiffCalculator::class),
        );
        $this->assertNull($docNull);

        // Si persister Y fallback fallan, relanza excepción original
        $integrity = Mockery::mock(AuditIntegrityService::class);
        $integrity->shouldReceive('signAndPersist')->once()->andThrow(new \RuntimeException('Mongo down'));
        $integrity->shouldReceive('isEnabled')->once()->andReturn(false);

        $fallback = Mockery::mock(AuditFallbackStorage::class);
        $fallback->shouldReceive('isEnabled')->once()->andReturn(true);
        $fallback->shouldReceive('store')->once()->andThrow(new \RuntimeException('Disk full'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Mongo down');

        $job->persistWithIntegrityAndFallback(['event_uuid' => 'evt-fail'], $integrity, $fallback);
    }
}
