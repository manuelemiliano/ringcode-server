<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Services\Audit\CorrelationContext;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CorrelationContextTest extends TestCase
{
    private CorrelationContext $context;

    protected function setUp(): void
    {
        parent::setUp();
        $this->context = new CorrelationContext();
        $this->context->clear();
    }

    #[Test]
    public function sanitiza_identificadores_entrantes_y_rechaza_inyecciones_o_exceso_de_longitud(): void
    {
        $this->assertNull($this->context->sanitizeIncoming(null));
        $this->assertNull($this->context->sanitizeIncoming('   '));
        $this->assertNull($this->context->sanitizeIncoming("bad\r\nHeader: 1"));
        $this->assertNull($this->context->sanitizeIncoming('has spaces'));
        $this->assertNull($this->context->sanitizeIncoming(str_repeat('a', 129)));

        $maxValid = str_repeat('a', 128);
        $this->assertSame($maxValid, $this->context->sanitizeIncoming("  {$maxValid}  "));
        $this->assertSame('req.2026_abc-1:2', $this->context->sanitizeIncoming(' req.2026_abc-1:2 '));
    }

    #[Test]
    public function gestiona_ciclo_ensure_set_clear_y_cabeceras_salientes(): void
    {
        $this->assertNull($this->context->current());

        // Sin valor previo genera uno con prefijo req-YYYYMMDD-
        $generated = $this->context->ensure();
        $this->assertStringStartsWith('req-', $generated);
        $this->assertSame($generated, $this->context->current());

        // Sin incoming preserva el existente
        $this->assertSame($generated, $this->context->ensure(null));
        $this->assertSame($generated, $this->context->ensure('invalido con espacios'));

        // Con incoming válido sobreescribe
        $this->assertSame('trace-ext-100', $this->context->ensure('trace-ext-100'));
        $this->assertSame('trace-ext-100', $this->context->current());

        // set con valor inválido genera uno nuevo seguro
        $fallback = $this->context->set('***bad***');
        $this->assertStringStartsWith('req-', $fallback);

        // headerName y outgoingHeaders
        config()->set('audit.correlation.header', 'X-Trace-Custom');
        $this->assertSame('X-Trace-Custom', $this->context->headerName());
        $this->assertSame(['X-Trace-Custom' => $fallback], $this->context->outgoingHeaders());

        // clear limpia el contexto
        $this->context->clear();
        $this->assertNull($this->context->current());
    }
}
