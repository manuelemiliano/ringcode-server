<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Enums\AuditCaptureMode;
use App\Models\AuditPolicy;
use App\Models\ConfiguracionSistema;
use App\Services\Audit\AuditPolicyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditPolicyResolverUnitTest extends TestCase
{
    use RefreshDatabase;

    private AuditPolicyResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->resolver = new AuditPolicyResolver();
    }

    #[Test]
    public function resuelve_eventos_con_o_sin_prefijo_auditar_priorizando_coincidencia_exacta(): void
    {
        $prefixed = AuditPolicy::factory()
            ->forEvent('auditar:api_rest')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create(['priority' => 10]);

        // Buscando sin prefijo debe encontrar auditar:api_rest
        $resolvedNoPrefix = $this->resolver->resolveForEvent('api_rest');
        $this->assertSame($prefixed->id, $resolvedNoPrefix->policyId);

        // Si existe coincidencia exacta sin prefijo, esta gana
        $exact = AuditPolicy::factory()
            ->forEvent('api_rest')
            ->captureMode(AuditCaptureMode::MetadataOnly)
            ->create(['priority' => 5]);

        $this->resolver->flushCache();
        $resolvedExact = $this->resolver->resolveForEvent('api_rest');
        $this->assertSame($exact->id, $resolvedExact->policyId);
        $this->assertSame(AuditCaptureMode::MetadataOnly, $resolvedExact->captureMode);
    }

    #[Test]
    public function respeta_denylist_vacia_explicita_vs_null_y_resuelve_por_modulo(): void
    {
        AuditPolicy::factory()
            ->forModule('Reportes')
            ->create([
                'denylist' => [],
                'retention_days' => null,
                'sampling_rate' => 25,
            ]);

        $modulePolicy = $this->resolver->resolveForModule('Reportes');
        $this->assertSame('module', $modulePolicy->source);
        $this->assertSame([], $modulePolicy->denylist);
        $this->assertSame(25, $modulePolicy->samplingRate);
        $this->assertSame((int) config('audit.defaults.retention_days', 1825), $modulePolicy->retentionDays);

        AuditPolicy::factory()
            ->forModule('Seguridad')
            ->create([
                'denylist' => null,
            ]);

        $defaultDenylistPolicy = $this->resolver->resolveForModule('Seguridad');
        $this->assertContains('password', $defaultDenylistPolicy->denylist);
    }

    #[Test]
    public function aplica_configuracion_global_de_audit_enabled_false_y_normaliza_entradas_en_blanco(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'audit_enabled',
            'valor' => 'false',
            'tipo_dato' => 'boolean',
            'categoria' => 'Auditoría',
        ]);
        Cache::flush();

        $resolved = $this->resolver->resolve('   ', '   ', '   ');
        $this->assertSame('global_config', $resolved->source);
        $this->assertFalse($resolved->auditable);
    }
}
