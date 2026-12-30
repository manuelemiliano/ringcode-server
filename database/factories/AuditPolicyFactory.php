<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditPolicy>
 */
class AuditPolicyFactory extends Factory
{
    protected $model = AuditPolicy::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Política ' . $this->faker->unique()->slug(2),
            'description' => $this->faker->sentence(),
            'scope_type' => AuditPolicyScope::Permission,
            'permission_slug' => 'modulo.' . $this->faker->unique()->slug(2),
            'module' => null,
            'event_key' => null,
            'is_active' => true,
            'is_auditable' => true,
            'capture_mode' => AuditCaptureMode::PayloadFiltered,
            'allowlist' => null,
            'denylist' => null,
            'masked_fields' => null,
            'inherit_global_pii' => true,
            'sampling_rate' => 100,
            'retention_days' => null,
            'legal_hold_default' => false,
            'priority' => 0,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function forPermission(string $permissionSlug): static
    {
        return $this->state(fn (): array => [
            'scope_type' => AuditPolicyScope::Permission,
            'permission_slug' => $permissionSlug,
            'module' => null,
            'event_key' => null,
        ]);
    }

    public function forModule(string $module): static
    {
        return $this->state(fn (): array => [
            'scope_type' => AuditPolicyScope::Module,
            'permission_slug' => null,
            'module' => $module,
            'event_key' => null,
        ]);
    }

    public function forEvent(string $eventKey): static
    {
        return $this->state(fn (): array => [
            'scope_type' => AuditPolicyScope::Event,
            'permission_slug' => null,
            'module' => null,
            'event_key' => $eventKey,
        ]);
    }

    public function globalScope(): static
    {
        return $this->state(fn (): array => [
            'scope_type' => AuditPolicyScope::Global,
            'permission_slug' => null,
            'module' => null,
            'event_key' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function captureMode(AuditCaptureMode $mode): static
    {
        return $this->state(fn (): array => [
            'capture_mode' => $mode,
        ]);
    }
}
