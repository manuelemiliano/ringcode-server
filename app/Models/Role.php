<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;
// Aseguramos que el modelo Permission sea visible (aunque esté en el mismo namespace)
use App\Models\Permission;
use App\Traits\TracksAuditChanges;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read Collection<int, Usuario> $usuarios
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'roles';

    protected $fillable = ['name', 'description'];

    /**
     * @return BelongsToMany<Usuario, $this>
     */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'role_user', 'role_id', 'usuario_id')
            ->withTimestamps();
    }

    /**
     * Relación con Permisos.
     * Corregimos 'Permiso' por 'Permission' para coincidir con la clase real.
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role', 'role_id', 'permission_id');
    }

    /**
     * Valida si el rol tiene un permiso específico.
     * @param string $permissionSlug
     * @return bool
     */
    public function hasPermission(string $permissionSlug): bool
    {
        // Validamos sobre la colección cargada
        return $this->permissions->contains('slug', $permissionSlug);
    }
}