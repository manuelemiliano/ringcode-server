<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HasFactory;

    protected $table = 'permissions';

    protected $fillable = [
        'slug',        // Ej: users.create
        'name',        // Ej: Crear Usuarios
        'description', // Ej: Permite acceder al formulario...
        'module',       // Ej: Usuarios
        'auditable',
    ];

    // Relación inversa (Opcional, pero útil): Roles que tienen este permiso
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'permission_role', 'permission_id', 'role_id');
    }
}
