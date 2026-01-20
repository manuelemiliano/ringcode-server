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
use Illuminate\Support\Facades\Crypt;
use App\Models\ConfiguracionSistema;
use Laravel\Sanctum\HasApiTokens;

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
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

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

    // 2. NUEVO: MÉTODO DINÁMICO DE CASTS
    public function getCasts(): array
    {
        // Obtenemos los casts base
        $casts = parent::getCasts();

        // Si la seguridad PII está activada en el .env, agregamos el cifrado
        if (config('app.encrypt_pii')) {
            $casts['celular'] = 'encrypted';
            $casts['direccion'] = 'encrypted';
            // Agrega aquí cualquier otro campo sensible
        }

        return $casts;
    }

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


    /**
     * Helper Privado: Determina si una clave debe ser cifrada.
     */
    private function isEncryptedKey($key)
    {
        // CORRECCIÓN:
        // Como ConfiguracionSistema::getValor ya devuelve un array (gracias a tu última actualización),
        // no necesitamos json_decode aquí. Lo usamos directo.
        
        $encryptedKeys = ConfiguracionSistema::getValor('security_pii_fields', []);

        // Aseguramos que sea array por si acaso regresa null
        if (!is_array($encryptedKeys)) {
            $encryptedKeys = [];
        }

        return in_array($key, $encryptedKeys);
    }
    /**
     * Recupera una configuración (Desencriptando si es necesario)
     */
    public function getConfig($clave, $default = null)
    {
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');

        $config = $this->configuraciones()
                       ->where('clave', $clave)
                       ->where('cat_status', $idActivo)
                       ->first();

        if (!$config) return $default;

        // Lógica de Desencriptación
        if ($this->isEncryptedKey($clave)) {
            try {
                return Crypt::decryptString($config->valor);
            } catch (\Exception $e) {
                return $default; // O retornar string vacío si falla
            }
        }

        return $config->valor;
    }

    /**
     * Guarda una configuración (Encriptando si es necesario)
     */
    public function setConfig($clave, $valor)
    {
        $idActivo = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $idHistorico = \App\Models\Catalogo::where('catalogo', 'CFG_HISTORICO')->value('id');

        // Lógica de Encriptación
        $valorFinal = $valor;
        if ($this->isEncryptedKey($clave) && !empty($valor)) {
            $valorFinal = Crypt::encryptString($valor);
        }

        // 1. Buscar activo
        $actual = $this->configuraciones()
                       ->where('clave', $clave)
                       ->where('cat_status', $idActivo)
                       ->first();

        // 2. Versionado
        if ($actual) {
            // Comparar (Si es encriptado, siempre será diferente, así que generará historial siempre. 
            // Es el costo de la seguridad, o podríamos desencriptar para comparar, pero es más lento).
            if ($actual->valor !== $valorFinal) {
                $actual->cat_status = $idHistorico;
                $actual->save();
            } else {
                return; // Sin cambios
            }
        }

        // 3. Crear Nuevo
        $this->configuraciones()->create([
            'clave' => $clave,
            'valor' => $valorFinal, // Guardamos el hash o el texto plano
            'cat_status' => $idActivo
        ]);
    }
}