<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read Collection<int, Usuario> $usuarios
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'roles';

    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * RELACIÓN 1: Usuarios con este Rol
     * * @return BelongsToMany<Usuario, \App\Models\Role>
     */
    public function usuarios(): BelongsToMany
    {
        /** @var BelongsToMany<Usuario, \App\Models\Role> */
        return $this->belongsToMany(Usuario::class, 'role_user', 'role_id', 'usuario_id')
            ->withTimestamps();
    }

    /**
     * RELACIÓN 2: Permisos de este Rol
     * * @return BelongsToMany<Permission, \App\Models\Role>
     */
    public function permissions(): BelongsToMany
    {
        /** @var BelongsToMany<Permission, \App\Models\Role> */
        return $this->belongsToMany(Permission::class, 'permission_role', 'role_id', 'permission_id');
    }

    /**
     * Helper: Verificar si el rol tiene un permiso específico
     *
     * @param  string  $permissionSlug  Ej: 'users.create'
     * @return bool
     */
    public function hasPermission(string $permissionSlug): bool
    {
        // Larastan ahora sabe que 'permissions' es una Collection gracias al @property-read
        return $this->permissions->contains('slug', $permissionSlug);
    }
}