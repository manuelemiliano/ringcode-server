<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditSampler;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditSamplerTest extends TestCase
{
    #[Test]
    public function siempre_audita_operaciones_de_mutacion_sin_importar_el_sampling_rate(): void
    {
        $sampler = new AuditSampler(static fn (): int => 99);

        $this->assertTrue($sampler->shouldSample(1, 'POST'));
        $this->assertTrue($sampler->shouldSample(1, 'PUT'));
        $this->assertTrue($sampler->shouldSample(1, 'PATCH'));
        $this->assertTrue($sampler->shouldSample(1, 'DELETE'));
        $this->assertTrue($sampler->shouldSample(0, 'POST'));
    }

    #[Test]
    public function aplica_sampling_rate_unicamente_en_peticiones_get_y_head(): void
    {
        $lowRollSampler = new AuditSampler(static fn (): int => 20);
        $highRollSampler = new AuditSampler(static fn (): int => 80);

        $this->assertTrue($lowRollSampler->shouldSample(25, 'GET'));
        $this->assertTrue($lowRollSampler->shouldSample(25, 'HEAD'));
        $this->assertFalse($highRollSampler->shouldSample(25, 'GET'));
        $this->assertFalse($highRollSampler->shouldSample(25, 'HEAD'));

        // Bordes 100 y 0
        $this->assertTrue($highRollSampler->shouldSample(100, 'GET'));
        $this->assertFalse($lowRollSampler->shouldSample(0, 'GET'));
    }

    #[Test]
    public function maneja_metodos_en_minusculas_limites_exactos_y_generador_por_defecto(): void
    {
        $exactBoundary = new AuditSampler(static fn (): int => 50);

        $this->assertTrue($exactBoundary->shouldSample(50, 'get'));
        $this->assertFalse($exactBoundary->shouldSample(49, 'get'));
        $this->assertTrue($exactBoundary->shouldSample(50, ' head '));
        $this->assertTrue($exactBoundary->shouldSample(0, 'options'));
        $this->assertFalse($exactBoundary->shouldSample(-10, 'GET'));
        $this->assertTrue($exactBoundary->shouldSample(150, 'GET'));

        $defaultSampler = new AuditSampler();
        $this->assertTrue($defaultSampler->shouldSample(100, 'GET'));
        $this->assertFalse($defaultSampler->shouldSample(0, 'GET'));
    }
}
