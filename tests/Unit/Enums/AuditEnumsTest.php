<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AuditEnumsTest extends TestCase
{
    #[Test]
    public function audit_capture_mode_expone_valores_etiquetas_y_capacidades_correctas(): void
    {
        $this->assertSame(
            ['metadata_only', 'payload_filtered', 'diff_antes_despues', 'full_sanitized'],
            AuditCaptureMode::values(),
        );

        $this->assertSame('Solo Metadatos', AuditCaptureMode::MetadataOnly->label());
        $this->assertFalse(AuditCaptureMode::MetadataOnly->requiresDiff());
        $this->assertFalse(AuditCaptureMode::MetadataOnly->capturesPayload());

        $this->assertSame('Payload Filtrado', AuditCaptureMode::PayloadFiltered->label());
        $this->assertFalse(AuditCaptureMode::PayloadFiltered->requiresDiff());
        $this->assertTrue(AuditCaptureMode::PayloadFiltered->capturesPayload());

        $this->assertSame('Antes y Después (Diff)', AuditCaptureMode::DiffAntesDespues->label());
        $this->assertTrue(AuditCaptureMode::DiffAntesDespues->requiresDiff());
        $this->assertFalse(AuditCaptureMode::DiffAntesDespues->capturesPayload());

        $this->assertSame('Completo Sanitizado', AuditCaptureMode::FullSanitized->label());
        $this->assertTrue(AuditCaptureMode::FullSanitized->requiresDiff());
        $this->assertTrue(AuditCaptureMode::FullSanitized->capturesPayload());
    }

    #[Test]
    public function audit_policy_scope_expone_valores_y_etiquetas_correctas(): void
    {
        $this->assertSame(
            ['permission', 'event', 'module', 'global'],
            AuditPolicyScope::values(),
        );

        $this->assertSame('Permiso RBAC', AuditPolicyScope::Permission->label());
        $this->assertSame('Evento Explícito', AuditPolicyScope::Event->label());
        $this->assertSame('Módulo', AuditPolicyScope::Module->label());
        $this->assertSame('Global', AuditPolicyScope::Global->label());
    }
}
