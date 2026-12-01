<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Observers\AuditPolicyObserver;
use App\Traits\TracksAuditChanges;
use Database\Factories\AuditPolicyFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property AuditPolicyScope $scope_type
 * @property string|null $permission_slug
 * @property string|null $module
 * @property string|null $event_key
 * @property bool $is_active
 * @property bool $is_auditable
 * @property AuditCaptureMode $capture_mode
 * @property list<string>|null $allowlist
 * @property list<string>|null $denylist
 * @property list<string>|null $masked_fields
 * @property bool $inherit_global_pii
 * @property int $sampling_rate
 * @property int|null $retention_days
 * @property bool $legal_hold_default
 * @property int $priority
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read Permission|null $permission
 * @property-read Usuario|null $creator
 * @property-read Usuario|null $updater
 */
#[ObservedBy([AuditPolicyObserver::class])]
class AuditPolicy extends Model
{
    /** @use HasFactory<AuditPolicyFactory> */
    use HasFactory, TracksAuditChanges;

    protected $table = 'audit_policies';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'description',
        'scope_type',
        'permission_slug',
        'module',
        'event_key',
        'is_active',
        'is_auditable',
        'capture_mode',
        'allowlist',
        'denylist',
        'masked_fields',
        'inherit_global_pii',
        'sampling_rate',
        'retention_days',
        'legal_hold_default',
        'priority',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type' => AuditPolicyScope::class,
            'capture_mode' => AuditCaptureMode::class,
            'is_active' => 'boolean',
            'is_auditable' => 'boolean',
            'allowlist' => 'array',
            'denylist' => 'array',
            'masked_fields' => 'array',
            'inherit_global_pii' => 'boolean',
            'sampling_rate' => 'integer',
            'retention_days' => 'integer',
            'legal_hold_default' => 'boolean',
            'priority' => 'integer',
        ];
    }

    /**
     * Permiso RBAC asociado cuando scope_type = permission.
     *
     * @return BelongsTo<Permission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_slug', 'slug');
    }

    /**
     * Usuario creador de la política.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'created_by');
    }

    /**
     * Último usuario que modificó la política.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'updated_by');
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeForPermission(Builder $query, string $permissionSlug): Builder
    {
        return $query
            ->where('scope_type', AuditPolicyScope::Permission->value)
            ->where('permission_slug', $permissionSlug);
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeForModule(Builder $query, string $module): Builder
    {
        return $query
            ->where('scope_type', AuditPolicyScope::Module->value)
            ->where('module', $module);
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeForEvent(Builder $query, string $eventKey): Builder
    {
        return $query
            ->where('scope_type', AuditPolicyScope::Event->value)
            ->where('event_key', $eventKey);
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeGlobalScope(Builder $query): Builder
    {
        return $query->where('scope_type', AuditPolicyScope::Global->value);
    }
}
