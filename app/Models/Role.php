<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
     * Relación Muchos a Muchos con la tabla pivote 'role_user'
     */
    public function usuarios()
    {
        return $this->belongsToMany(Usuario::class, 'role_user', 'role_id', 'usuario_id')
                    ->withTimestamps();
    }

    /**
     * RELACIÓN 2: Permisos de este Rol
     * Relación Muchos a Muchos con la tabla pivote 'permission_role'
     */
    public function permissions()
    {
        // Nota: Asumimos que el modelo se llamará 'Permission' (Singular)
        return $this->belongsToMany(Permission::class, 'permission_role', 'role_id', 'permission_id');
    }

    /**
     * Helper: Verificar si el rol tiene un permiso específico
     * Esto nos ayudará mucho cuando configuremos el Gate de Laravel
     * 
     * @param string $permissionSlug  Ej: 'users.create'
     * @return bool
     */
    public function hasPermission(string $permissionSlug)
    {
        // Buscamos dentro de la colección de permisos cargados si existe uno con ese slug
        return $this->permissions->contains('slug', $permissionSlug);
    }
}