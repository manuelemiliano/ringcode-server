<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\AuditChangeCollector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AuditChangeCollectorTest extends TestCase
{
    #[Test]
    public function ignora_registros_cuando_no_esta_grabando_o_ambos_lados_estan_vacios(): void
    {
        $collector = new AuditChangeCollector();

        $this->assertFalse($collector->isRecording());
        $collector->record('Usuario', 1, 'updated', ['a' => 1], ['a' => 2]);
        $this->assertSame([], $collector->flushAndStop());

        $collector->start();
        $this->assertTrue($collector->isRecording());

        $collector->record('Usuario', 1, 'updated', [], []);
        $this->assertSame([], $collector->flushAndStop());
        $this->assertFalse($collector->isRecording());
    }

    #[Test]
    public function registra_cambios_de_atributos_y_soporta_pausado_anidado_con_excepcion(): void
    {
        $collector = new AuditChangeCollector();
        $collector->start();

        $collector->recordAttributeChange('Usuario', 10, 'eav.tema', 'claro', 'oscuro');

        $collector->withoutRecording(function () use ($collector): void {
            $this->assertFalse($collector->isRecording());
            $collector->recordAttributeChange('Usuario', 10, 'eav.oculto', 'a', 'b');

            // Anidado con excepción debe restaurar estado previo (pausado)
            try {
                $collector->withoutRecording(static function (): void {
                    throw new \RuntimeException('boom');
                });
            } catch (\RuntimeException) {
                // esperado
            }

            $this->assertFalse($collector->isRecording());
        });

        $this->assertTrue($collector->isRecording());
        $changes = $collector->flushAndStop();

        $this->assertCount(1, $changes);
        $this->assertSame('Usuario', $changes[0]['entity']);
        $this->assertSame(10, $changes[0]['entity_id']);
        $this->assertSame(['eav.tema' => 'claro'], $changes[0]['before']);
        $this->assertSame(['eav.tema' => 'oscuro'], $changes[0]['after']);
    }

    #[Test]
    public function record_during_retorna_resultado_y_cambios_y_limpia_tras_error(): void
    {
        $collector = new AuditChangeCollector();

        $out = $collector->recordDuring(function () use ($collector): string {
            $collector->record('Role', 2, 'created', [], ['name' => 'Editor']);

            return 'ok';
        });

        $this->assertSame('ok', $out['result']);
        $this->assertCount(1, $out['changes']);
        $this->assertFalse($collector->isRecording());

        try {
            $collector->recordDuring(function () use ($collector): void {
                $collector->record('Role', 3, 'created', [], ['name' => 'Fallido']);
                throw new \LogicException('fallo');
            });
            $this->fail('Debió propagar LogicException');
        } catch (\LogicException) {
            $this->assertFalse($collector->isRecording());
            $this->assertSame([], $collector->flushAndStop());
        }
    }
}
