<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\AuditCaptureMode;

final readonly class ResolvedAuditPolicy
{
    /**
     * @param list<string> $allowlist
     * @param list<string> $denylist
     * @param list<string> $maskedFields
     */
    public function __construct(
        public ?int $policyId,
        public string $source,
        public string $policyName,
        public bool $auditable,
        public AuditCaptureMode $captureMode,
        public array $allowlist,
        public array $denylist,
        public array $maskedFields,
        public int $samplingRate,
        public int $retentionDays,
        public bool $legalHoldDefault,
        public ?string $permissionSlug = null,
        public ?string $module = null,
        public ?string $eventKey = null,
    ) {}

    /**
     * Indica si la política exige captura de estado antes y después (diff).
     */
    public function requiresDiff(): bool
    {
        return $this->captureMode->requiresDiff();
    }

    /**
     * Indica si la política captura datos de payload.
     */
    public function capturesPayload(): bool
    {
        return $this->captureMode->capturesPayload();
    }

    /**
     * Estructura estándar para el subdocumento BSON `politica_aplicada`.
     *
     * @param list<string> $redactedFields
     * @return array{policy_id: int|null, fuente: string, modo_captura: string, campos_redactados: list<string>}
     */
    public function toBsonPolicyMetadata(array $redactedFields = []): array
    {
        return [
            'policy_id' => $this->policyId,
            'fuente' => $this->source,
            'modo_captura' => $this->captureMode->value,
            'campos_redactados' => array_values(array_unique($redactedFields)),
        ];
    }

    /**
     * Serializa a un arreglo plano seguro para Redis sin depender de serializable_classes.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'policy_id' => $this->policyId,
            'source' => $this->source,
            'policy_name' => $this->policyName,
            'auditable' => $this->auditable,
            'capture_mode' => $this->captureMode->value,
            'allowlist' => $this->allowlist,
            'denylist' => $this->denylist,
            'masked_fields' => $this->maskedFields,
            'sampling_rate' => $this->samplingRate,
            'retention_days' => $this->retentionDays,
            'legal_hold_default' => $this->legalHoldDefault,
            'permission_slug' => $this->permissionSlug,
            'module' => $this->module,
            'event_key' => $this->eventKey,
        ];
    }

    /**
     * Reconstruye la instancia desde un arreglo plano almacenado en caché.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawPolicyId = $data['policy_id'] ?? null;
        $policyId = is_int($rawPolicyId) ? $rawPolicyId : (is_numeric($rawPolicyId) ? (int) $rawPolicyId : null);

        $rawMode = $data['capture_mode'] ?? AuditCaptureMode::PayloadFiltered->value;
        $captureMode = is_string($rawMode)
            ? (AuditCaptureMode::tryFrom($rawMode) ?? AuditCaptureMode::PayloadFiltered)
            : AuditCaptureMode::PayloadFiltered;

        $rawSampling = $data['sampling_rate'] ?? 100;
        $samplingRate = is_numeric($rawSampling) ? max(1, min(100, (int) $rawSampling)) : 100;

        $rawRetention = $data['retention_days'] ?? 1825;
        $retentionDays = is_numeric($rawRetention) ? max(1, (int) $rawRetention) : 1825;

        return new self(
            policyId: $policyId,
            source: is_string($data['source'] ?? null) ? $data['source'] : 'global_config',
            policyName: is_string($data['policy_name'] ?? null) ? $data['policy_name'] : 'Política Global por Defecto',
            auditable: (bool) ($data['auditable'] ?? true),
            captureMode: $captureMode,
            allowlist: self::normalizeStringList($data['allowlist'] ?? []),
            denylist: self::normalizeStringList($data['denylist'] ?? []),
            maskedFields: self::normalizeStringList($data['masked_fields'] ?? []),
            samplingRate: $samplingRate,
            retentionDays: $retentionDays,
            legalHoldDefault: (bool) ($data['legal_hold_default'] ?? false),
            permissionSlug: is_string($data['permission_slug'] ?? null) ? $data['permission_slug'] : null,
            module: is_string($data['module'] ?? null) ? $data['module'] : null,
            eventKey: is_string($data['event_key'] ?? null) ? $data['event_key'] : null,
        );
    }

    /**
     * Normaliza un valor potencialmente mixto a una lista limpia de strings únicos.
     *
     * @return list<string>
     */
    public static function normalizeStringList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $clean = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed !== '') {
                    $clean[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($clean));
    }
}
