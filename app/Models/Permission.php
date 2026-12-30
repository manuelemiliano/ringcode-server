<?php

namespace App\Models;

use App\Observers\PermissionObserver;
use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property string|null $module
 * @property bool $auditable
 * @property bool $es_delegable
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read Collection<int, \App\Models\Role> $roles
 */
#[ObservedBy([PermissionObserver::class])]
class Permission extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, TracksAuditChanges;

    protected $table = 'permissions';

    protected $fillable = ['slug', 'name', 'description', 'module', 'auditable', 'es_delegable'];

    protected $casts = [
        'auditable' => 'boolean',
        'es_delegable' => 'boolean',
    ];

    /**
     * Nivel 6: Especificamos los 4 tipos del genérico BelongsToMany
     * @return BelongsToMany<Role, $this, Pivot, 'pivot'>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'permission_role', 'permission_id', 'role_id');
    }
}