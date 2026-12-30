<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Enums\AuditCaptureMode;
use App\Services\Audit\AuditDiffResult;
use App\Services\Audit\ResolvedAuditPolicy;
use App\Services\Audit\SanitizationResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ResolvedAuditPolicyTest extends TestCase
{
    #[Test]
    public function serializa_y_rehidrata_politica_resuelta_con_clamping_y_defaults_seguros(): void
    {
        $policy = new ResolvedAuditPolicy(
            policyId: 15,
            source: 'permission',
            policyName: 'Política Usuarios',
            auditable: true,
            captureMode: AuditCaptureMode::FullSanitized,
            allowlist: ['nombres', 'correo'],
            denylist: ['password'],
            maskedFields: ['correo'],
            samplingRate: 80,
            retentionDays: 730,
            legalHoldDefault: true,
            permissionSlug: 'users.update',
            module: 'Usuarios',
            eventKey: null,
        );

        $this->assertTrue($policy->requiresDiff());
        $this->assertTrue($policy->capturesPayload());

        $array = $policy->toArray();
        $rehydrated = ResolvedAuditPolicy::fromArray($array);

        $this->assertSame($policy->policyId, $rehydrated->policyId);
        $this->assertSame($policy->source, $rehydrated->source);
        $this->assertSame($policy->captureMode, $rehydrated->captureMode);
        $this->assertSame($policy->allowlist, $rehydrated->allowlist);
        $this->assertSame($policy->denylist, $rehydrated->denylist);
        $this->assertSame($policy->maskedFields, $rehydrated->maskedFields);
        $this->assertSame(80, $rehydrated->samplingRate);
        $this->assertSame(730, $rehydrated->retentionDays);
        $this->assertTrue($rehydrated->legalHoldDefault);

        $bson = $policy->toBsonPolicyMetadata(['correo', 'password', 'correo']);
        $this->assertSame([
            'policy_id' => 15,
            'fuente' => 'permission',
            'modo_captura' => 'full_sanitized',
            'campos_redactados' => ['correo', 'password'],
        ], $bson);
    }

    #[Test]
    public function from_array_aplica_respaldo_ante_valores_invalidos_o_fuera_de_rango(): void
    {
        $rehydrated = ResolvedAuditPolicy::fromArray([
            'capture_mode' => 'modo_inexistente',
            'sampling_rate' => 999,
            'retention_days' => -5,
            'allowlist' => [' a ', '', 123, 'a', 'b'],
        ]);

        $this->assertNull($rehydrated->policyId);
        $this->assertSame('global_config', $rehydrated->source);
        $this->assertTrue($rehydrated->auditable);
        $this->assertSame(AuditCaptureMode::PayloadFiltered, $rehydrated->captureMode);
        $this->assertSame(100, $rehydrated->samplingRate);
        $this->assertSame(1, $rehydrated->retentionDays);
        $this->assertSame(['a', 'b'], $rehydrated->allowlist);

        $minSample = ResolvedAuditPolicy::fromArray(['sampling_rate' => 0]);
        $this->assertSame(1, $minSample->samplingRate);

        $this->assertSame([], ResolvedAuditPolicy::normalizeStringList('not-an-array'));
    }

    #[Test]
    public function audit_diff_result_y_sanitization_result_reflejan_su_estado(): void
    {
        $emptyDiff = new AuditDiffResult();
        $this->assertFalse($emptyDiff->hasChanges());

        $withAfter = new AuditDiffResult(despues: ['nombre' => 'Ana']);
        $this->assertTrue($withAfter->hasChanges());

        $withFields = new AuditDiffResult(camposModificados: ['nombre']);
        $this->assertTrue($withFields->hasChanges());

        $sanitized = new SanitizationResult(['ok' => true], ['correo'], ['password']);
        $this->assertSame(['ok' => true], $sanitized->data);
        $this->assertSame(['correo'], $sanitized->redactedFields);
        $this->assertSame(['password'], $sanitized->excludedFields);
    }
}
