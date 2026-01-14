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
        'password_changed_at',
    ];

    // CASTING Carbon entenderá automáticamente en el middleware
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password_changed_at' => 'datetime', // <--- IMPORTANTE: Tratar como fecha
        'password' => 'hashed',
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

    /**
     * Verifica si el usuario aceptó una versión específica de un documento.
     */
    public function haAceptadoVersion($versionId)
    {
        return $this->aceptaciones()->where('documento_version_id', $versionId)->exists();
    }
    public function aceptaciones()
    {
        return $this->hasMany(DocumentoAceptacion::class, 'usuario_id');
    }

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

    /**
     * Relación con todas las configuraciones (Históricas y Activas)
     */
    public function configuraciones()
    {
        return $this->hasMany(ConfiguracionUsuario::class, 'usuario_id');
    }

    /**
     * Relacion con password history
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<PasswordHistory, Usuario>
     */
    public function historialPasswords()
    {
        return $this->hasMany(PasswordHistory::class, 'usuario_id')->orderBy('created_at', 'desc');
    }

    /**
     * Recupera una configuración VIGENTE específica.
     * Uso: $user->getConfig('paginacion', 10);
     */
    public function getConfig($clave, $default = null)
    {
        // Buscamos el ID del estatus ACTIVO (Cacheado idealmente)
        // Nota: En producción, cachea este ID para no consultarlo siempre
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');

        $config = $this->configuraciones()
                       ->where('clave', $clave)
                       ->where('cat_status', $idActivo)
                       ->first();

        return $config ? $config->valor : $default;
    }

    /**
     * Guarda o actualiza una configuración.
     * Mueve la anterior a histórico automáticamente.
     */
    public function setConfig($clave, $valor)
    {
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $idHistorico = \App\Models\Catalogo::where('catalogo', 'CFG_HISTORICO')->value('id');

        // 1. Buscar si ya tiene una configuración activa para esa clave
        $actual = $this->configuraciones()
                       ->where('clave', $clave)
                       ->where('cat_status', $idActivo)
                       ->first();

        // 2. Si existe y el valor es diferente, la mandamos al histórico
        if ($actual) {
            if ($actual->valor == $valor) return; // No hay cambios
            
            $actual->cat_status = $idHistorico;
            $actual->save();
        }

        // 3. Crear la nueva configuración vigente
        $this->configuraciones()->create([
            'clave' => $clave,
            'valor' => $valor,
            'cat_status' => $idActivo
        ]);
    }
}