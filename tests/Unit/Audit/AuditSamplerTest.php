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
}
