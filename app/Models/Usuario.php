<?php

namespace App\Models;

// Importante: Extender de Authenticatable
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class Usuario extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    // Especificamos la tabla personalizada
    protected $table = 'usuarios';

    protected $fillable = [
        'usuario',
        'nombres',
        'apellido_paterno',
        'apellido_materno',
        'correo',
        'password',
        'cat_status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];
    // Laravel espera que el campo de la contraseña se llame 'password'.
    // Como en tu migración ya se llama 'password', no necesitamos configuración extra.

    /**
     * RELACIONES
     */

    // Relación N:M con Roles (Tabla intermedia 'role_user')
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_user', 'usuario_id', 'role_id')
                    ->withTimestamps();
    }

    // Relación con el estatus
    public function estatus()
    {
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }

    // Relación 1:N con Tokens de Recuperación (Tabla 'lost_password')
    public function tokensRecuperacion()
    {
        return $this->hasMany(LostPassword::class, 'usuario_id');
    }

    /**
     * HELPERS DE SEGURIDAD
     * Estos métodos facilitan la vida al validar permisos en el código.
     */

    /**
     * Verifica si el usuario tiene un permiso específico a través de CUALQUIERA de sus roles.
     * Este es el método que usaremos internamente en el Gate de Laravel.
     * 
     * @param string $permissionSlug (ej: 'users.create')
     * @return bool
     */
    public function hasPermission($permissionSlug)
    {
        // Iteramos sobre todos los roles del usuario
        foreach ($this->roles as $role) {
            // Si alguno de sus roles tiene el permiso, retornamos true
            if ($role->permissions->contains('slug', $permissionSlug)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verifica si el usuario tiene un rol específico por su nombre.
     * Útil para cosas muy generales como: @if(auth()->user()->hasRole('Admin'))
     * 
     * @param string $roleName (ej: 'Admin')
     * @return bool
     */
    public function hasRole($roleName)
    {
        return $this->roles->contains('name', $roleName);
    }
}