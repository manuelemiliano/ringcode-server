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
}
