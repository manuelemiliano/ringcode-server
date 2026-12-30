<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Enums\AuditCaptureMode;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\ResolvedAuditPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditDiffCalculatorTest extends TestCase
{
    private AuditDiffCalculator $calculator;

    private AuditSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new AuditDiffCalculator();
        $this->sanitizer = new AuditSanitizer();
    }

    /**
     * @param list<string> $allowlist
     * @param list<string> $denylist
     * @param list<string> $maskedFields
     */
    private function makePolicy(
        AuditCaptureMode $mode = AuditCaptureMode::DiffAntesDespues,
        array $allowlist = [],
        array $denylist = ['password', 'secret'],
        array $maskedFields = ['correo', 'celular'],
    ): ResolvedAuditPolicy {
        return new ResolvedAuditPolicy(
            policyId: 22,
            source: 'permission',
            policyName: 'Diff Policy',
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
    public function calcula_diff_de_entidad_unica_colapsando_multiples_mutaciones_y_sanitizando_pii(): void
    {
        $rawChanges = [
            [
                'entity' => 'Usuario',
                'entity_id' => 42,
                'event' => 'updated',
                'before' => [
                    'cat_status' => 1,
                    'correo' => 'antes@empresa.com',
                    'reverted' => 'original',
                    'password' => 'hash_viejo',
                ],
                'after' => [
                    'cat_status' => 2,
                    'correo' => 'despues@empresa.com',
                    'reverted' => 'temporal',
                    'password' => 'hash_nuevo',
                ],
            ],
            [
                'entity' => 'Usuario',
                'entity_id' => 42,
                'event' => 'updated',
                'before' => [
                    'cat_status' => 2,
                    'reverted' => 'temporal',
                    'eav.celular' => '5511112222',
                ],
                'after' => [
                    'cat_status' => 3,
                    'reverted' => 'original',
                    'eav.celular' => '5599998888',
                ],
            ],
        ];

        $result = $this->calculator->calculate(
            rawChanges: $rawChanges,
            manualBefore: null,
            manualAfter: null,
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        $this->assertTrue($result->hasChanges());
        $this->assertSame([
            'cat_status' => 1,
            'correo' => 'a***@empresa.com',
            'eav.celular' => '****2222',
        ], $result->antes);

        $this->assertSame([
            'cat_status' => 3,
            'correo' => 'd***@empresa.com',
            'eav.celular' => '****8888',
        ], $result->despues);

        $this->assertSame(['cat_status', 'correo', 'eav.celular'], $result->camposModificados);
        $this->assertContains('correo', $result->redactedFields);
        $this->assertContains('eav.celular', $result->redactedFields);
        $this->assertContains('password', $result->redactedFields);
        $this->assertSame([
            ['tipo' => 'Usuario', 'id' => 42, 'evento' => 'updated'],
        ], $result->entidades);
    }

    #[Test]
    public function prefija_campos_cuando_se_modifican_multiples_entidades_en_la_misma_solicitud(): void
    {
        $rawChanges = [
            [
                'entity' => 'Usuario',
                'entity_id' => 10,
                'event' => 'updated',
                'before' => ['nombres' => 'Ana', 'correo' => 'ana@old.com'],
                'after' => ['nombres' => 'Ana María', 'correo' => 'ana@new.com'],
            ],
            [
                'entity' => 'Role',
                'entity_id' => 3,
                'event' => 'updated',
                'before' => ['name' => 'Operador'],
                'after' => ['name' => 'Auditor'],
            ],
        ];

        $result = $this->calculator->calculate(
            rawChanges: $rawChanges,
            manualBefore: null,
            manualAfter: null,
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        $this->assertSame([
            'usuario#10.nombres' => 'Ana',
            'usuario#10.correo' => 'a***@old.com',
            'role#3.name' => 'Operador',
        ], $result->antes);

        $this->assertSame([
            'usuario#10.nombres' => 'Ana María',
            'usuario#10.correo' => 'a***@new.com',
            'role#3.name' => 'Auditor',
        ], $result->despues);

        $this->assertSame(
            ['usuario#10.nombres', 'usuario#10.correo', 'role#3.name'],
            $result->camposModificados,
        );
        $this->assertCount(2, $result->entidades);
    }

    #[Test]
    public function soporta_snapshots_manuales_filtrando_campos_sin_cambios(): void
    {
        $result = $this->calculator->calculate(
            rawChanges: [],
            manualBefore: ['rol' => 'Operador', 'activo' => 1, 'igual' => 'ok'],
            manualAfter: ['rol' => 'Auditor', 'activo' => '1', 'igual' => 'ok'],
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        $this->assertSame(['rol' => 'Operador'], $result->antes);
        $this->assertSame(['rol' => 'Auditor'], $result->despues);
        $this->assertSame(['rol'], $result->camposModificados);
    }

    #[Test]
    public function devuelve_resultado_vacio_cuando_no_hay_cambios_reales_ni_snapshots(): void
    {
        $result = $this->calculator->calculate(
            rawChanges: [],
            manualBefore: null,
            manualAfter: null,
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        $this->assertFalse($result->hasChanges());
        $this->assertSame([], $result->antes);
        $this->assertSame([], $result->despues);
        $this->assertSame([], $result->camposModificados);
        $this->assertSame([], $result->entidades);
    }

    #[Test]
    public function conserva_cambio_en_campo_enmascarado_cuando_valor_enmascarado_coincide_pero_el_real_cambio(): void
    {
        $result = $this->calculator->calculate(
            rawChanges: [
                [
                    'entity' => 'Usuario',
                    'entity_id' => 7,
                    'event' => 'updated',
                    'before' => ['correo' => 'carlos.uno@empresa.com', 'activo' => true],
                    'after' => ['correo' => 'carlos.dos@empresa.com', 'activo' => '1'],
                ],
            ],
            manualBefore: null,
            manualAfter: null,
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        // 'activo' true vs '1' es equivalente y se omite; 'correo' ambos enmascaran a c***@empresa.com pero cambió
        $this->assertTrue($result->hasChanges());
        $this->assertSame(['correo' => 'c***@empresa.com'], $result->antes);
        $this->assertSame(['correo' => 'c***@empresa.com'], $result->despues);
        $this->assertSame(['correo'], $result->camposModificados);
    }

    #[Test]
    public function actualiza_evento_de_entidad_a_deleted_si_primero_se_crea_o_actualiza_y_luego_se_elimina(): void
    {
        $result = $this->calculator->calculate(
            rawChanges: [
                [
                    'entity' => 'Role',
                    'entity_id' => 5,
                    'event' => 'updated',
                    'before' => ['name' => 'Viejo'],
                    'after' => ['name' => 'Nuevo'],
                ],
                [
                    'entity' => 'Role',
                    'entity_id' => 5,
                    'event' => 'deleted',
                    'before' => ['name' => 'Nuevo'],
                    'after' => [],
                ],
            ],
            manualBefore: null,
            manualAfter: null,
            policy: $this->makePolicy(),
            sanitizer: $this->sanitizer,
        );

        $this->assertSame([
            ['tipo' => 'Role', 'id' => 5, 'evento' => 'deleted'],
        ], $result->entidades);
    }
}
