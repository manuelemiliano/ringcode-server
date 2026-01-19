<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $usuario
 * @property string $nombres
 * @property string $apellido_paterno
 * @property string|null $apellido_materno
 * @property string $correo
 * @property string $password
 * @property int $cat_status
 * @property \Carbon\Carbon|null $password_changed_at
 * @property \Carbon\Carbon|null $email_verified_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read Collection<int, \App\Models\Role> $roles
 * @property-read Collection<int, \App\Models\DocumentoAceptacion> $aceptaciones
 * @property-read Collection<int, \App\Models\ConfiguracionUsuario> $configuraciones
 * @property-read \App\Models\Catalogo|null $estatus
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UsuarioFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $table = 'usuarios';

    protected $fillable = [
        'usuario', 'nombres', 'apellido_paterno', 'apellido_materno', 
        'correo', 'password', 'cat_status', 'password_changed_at',
        'must_change_password','two_factor_secret','two_factor_confirmed_at',
        'two_factor_recovery_codes',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'password' => 'hashed',
        'must_change_password' => 'boolean',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /** @return HasMany<\App\Models\DocumentoAceptacion, \App\Models\Usuario> */
    public function aceptaciones(): HasMany
    {
        /** @var HasMany<\App\Models\DocumentoAceptacion, \App\Models\Usuario> */
        return $this->hasMany(DocumentoAceptacion::class, 'usuario_id');
    }

    /** @return BelongsToMany<\App\Models\Role, \App\Models\Usuario> */
    public function roles(): BelongsToMany
    {
        /** @var BelongsToMany<\App\Models\Role, \App\Models\Usuario> */
        return $this->belongsToMany(Role::class, 'role_user', 'usuario_id', 'role_id')
            ->withTimestamps();
    }

    /** @return BelongsTo<\App\Models\Catalogo, \App\Models\Usuario> */
    public function estatus(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Catalogo, \App\Models\Usuario> */
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }

    /** @return HasMany<\App\Models\LostPassword, \App\Models\Usuario> */
    public function tokensRecuperacion(): HasMany
    {
        /** @var HasMany<\App\Models\LostPassword, \App\Models\Usuario> */
        return $this->hasMany(LostPassword::class, 'usuario_id');
    }

    /** @return HasMany<\App\Models\ConfiguracionUsuario, \App\Models\Usuario> */
    public function configuraciones(): HasMany
    {
        /** @var HasMany<\App\Models\ConfiguracionUsuario, \App\Models\Usuario> */
        return $this->hasMany(ConfiguracionUsuario::class, 'usuario_id');
    }

    /** @return HasMany<\App\Models\PasswordHistory, \App\Models\Usuario> */
    public function historialPasswords(): HasMany
    {
        /** @var HasMany<\App\Models\PasswordHistory, \App\Models\Usuario> */
        return $this->hasMany(PasswordHistory::class, 'usuario_id')->orderBy('created_at', 'desc');
    }

    /* HELPERS */

    public function haAceptadoVersion(int $versionId): bool
    {
        return $this->aceptaciones()->where('documento_version_id', $versionId)->exists();
    }

    public function hasPermission(string $permissionSlug): bool
    {
        foreach ($this->roles as $role) {
            if ($role->permissions->contains('slug', $permissionSlug)) {
                return true;
            }
        }
        return false;
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles->contains('name', $roleName);
    }

    public function getConfig(string $clave, mixed $default = null): mixed
    {
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $config = $this->configuraciones()
            ->where('clave', $clave)
            ->where('cat_status', $idActivo)
            ->first();

        return $config ? $config->valor : $default;
    }

    public function setConfig(string $clave, mixed $valor): void
    {
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $idHistorico = \App\Models\Catalogo::where('catalogo', 'CFG_HISTORICO')->value('id');

        $actual = $this->configuraciones()
            ->where('clave', $clave)
            ->where('cat_status', $idActivo)
            ->first();

        if ($actual) {
            if ($actual->valor == $valor) return;
            $actual->cat_status = $idHistorico;
            $actual->save();
        }

        $this->configuraciones()->create([
            'clave' => $clave,
            'valor' => $valor,
            'cat_status' => $idActivo,
        ]);
    }
}