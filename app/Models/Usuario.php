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
use App\Contracts\FirmaElectronica\FirmaActor;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario; // Importante para instanceof
use App\Models\Catalogo;
use App\Models\Role;
use App\Models\DocumentoAceptacion;
use App\Models\LostPassword;
use App\Models\PasswordHistory;
use App\Services\Audit\AuditChangeCollector;
use App\Traits\TracksAuditChanges;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string|null $uuid
 * @property bool $sso_managed
 * @property string $usuario
 * @property string $nombres
 * @property string $apellido_paterno
 * @property string|null $apellido_materno
 * @property string $correo
 * @property string $password
 * @property string|null $remember_token
 * @property int $cat_status
 * @property \Carbon\Carbon|null $password_changed_at
 * @property bool $must_change_password
 * @property \Carbon\Carbon|null $email_verified_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read Collection<int, \App\Models\Role> $roles
 * @property-read Collection<int, \App\Models\DocumentoAceptacion> $aceptaciones
 * @property-read Collection<int, \App\Models\ConfiguracionUsuario> $configuraciones
 * @property-read \App\Models\Catalogo|null $estatus
 */
class Usuario extends Authenticatable implements FirmaActor
{
    /** @use HasFactory<\Database\Factories\UsuarioFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, TracksAuditChanges;

    protected $table = 'usuarios';

    protected $fillable = [
        'uuid','sso_managed','usuario', 'nombres', 'apellido_paterno', 'apellido_materno', 
        'correo', 'email_verified_at', 'password', 'cat_status', 'password_changed_at',
        'must_change_password','two_factor_secret','two_factor_confirmed_at',
        'two_factor_recovery_codes',
    ];

    protected $casts = [
        'sso_managed' => 'boolean',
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
    /**
     * @return array<string, string>
     */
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

    /** @return HasMany<DocumentoAceptacion, $this> */
    public function aceptaciones(): HasMany
    {
        return $this->hasMany(DocumentoAceptacion::class, 'usuario_id');
    }

    /** @return HasMany<FirmaElectronicaCertificadoUsuario, $this> */
    public function certificadosFirmaElectronica(): HasMany
    {
        return $this->hasMany(FirmaElectronicaCertificadoUsuario::class, 'usuario_id');
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'usuario_id', 'role_id')
            ->withTimestamps();
    }

    /** @return BelongsTo<Catalogo, $this> */
    public function estatus(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }

    /** @return HasMany<LostPassword, $this> */
    public function tokensRecuperacion(): HasMany
    {
        return $this->hasMany(LostPassword::class, 'usuario_id');
    }

    /** @return HasMany<ConfiguracionUsuario, $this> */
    public function configuraciones(): HasMany
    {
        return $this->hasMany(ConfiguracionUsuario::class, 'usuario_id');
    }

    /** @return HasMany<PasswordHistory, $this> */
    public function historialPasswords(): HasMany
    {
        return $this->hasMany(PasswordHistory::class, 'usuario_id')->orderBy('created_at', 'desc');
    }

    /** @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class, 'user_id');
    }

    /** @return HasMany<Doorbell, $this> */
    public function ownedDoorbells(): HasMany
    {
        return $this->hasMany(Doorbell::class, 'owner_id');
    }

    /** @return BelongsToMany<Doorbell, $this> */
    public function memberDoorbells(): BelongsToMany
    {
        return $this->belongsToMany(Doorbell::class, 'doorbell_members', 'user_id', 'doorbell_id')
            ->withPivot(['role', 'created_at']);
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
     * @param string $key
     * @return bool
     */
    private function isEncryptedKey(string $key): bool
    {
        /** @var array<int, string>|mixed $encryptedKeys */
        $encryptedKeys = ConfiguracionSistema::getValor('security_pii_fields', []);

        // Aseguramos que sea array por si acaso regresa null
        if (!is_array($encryptedKeys)) {
            $encryptedKeys = [];
        }

        return in_array($key, $encryptedKeys);
    }

    /**
     * Recupera una configuración (Desencriptando si es necesario)
     * @param string $clave
     * @param mixed $default
     * @return mixed
     */
    public function getConfig(string $clave, mixed $default = null): mixed
    {
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');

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
     * @param string $clave
     * @param string|null $valor
     * @return void
     */
    public function setConfig(string $clave, ?string $valor): void
    {
        // 1. Obtener IDs de forma segura para Nivel 9
        // value() devuelve mixed. Lo guardamos en variable temporal.
        $valActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $valHistorico = Catalogo::where('catalogo', 'CFG_HISTORICO')->value('id');

        // Validamos inline: ¿Es numérico? Si sí, (int). Si no, 0.
        $idActivo = is_numeric($valActivo) ? (int) $valActivo : 0;
        $idHistorico = is_numeric($valHistorico) ? (int) $valHistorico : 0;

        // Safety Check: Si no existen, abortamos.
        if ($idActivo === 0 || $idHistorico === 0) {
            return;
        }

        $encrypted = $this->isEncryptedKey($clave);

        // Lógica de Encriptación
        $valorFinal = $valor;
        if ($encrypted && ! empty($valor)) {
            $valorFinal = Crypt::encryptString($valor);
        }

        // 1. Buscar activo
        /** @var ConfiguracionUsuario|null $actual */
        $actual = $this->configuraciones()
            ->where('clave', $clave)
            ->where('cat_status', $idActivo)
            ->first();

        // Valor lógico previo en memoria para captura Antes/Después (sin queries extra)
        $previousLogicalValue = null;
        if ($actual instanceof ConfiguracionUsuario) {
            $previousLogicalValue = $actual->valor;
            if ($encrypted && $actual->valor !== '') {
                try {
                    $previousLogicalValue = Crypt::decryptString($actual->valor);
                } catch (\Throwable) {
                    $previousLogicalValue = '[ENCRYPTED]';
                }
            }

            if ($previousLogicalValue === $valor) {
                return; // Sin cambios reales
            }
        }

        $collector = app(AuditChangeCollector::class);

        // 2. Versionado y creación (pausando tracking de fila cruda EAV para emitir un único diff semántico limpio)
        $collector->withoutRecording(function () use ($actual, $idHistorico, $clave, $valorFinal, $idActivo): void {
            if ($actual instanceof ConfiguracionUsuario) {
                $actual->cat_status = $idHistorico;
                $actual->save();
            }

            $this->configuraciones()->create([
                'clave' => $clave,
                'valor' => $valorFinal ?? '',
                'cat_status' => $idActivo,
            ]);
        });

        // 3. Registrar transición semántica EAV en memoria si la política activa requiere diff
        if ($collector->isRecording()) {
            $collector->recordAttributeChange(
                entity: $this->auditEntityName(),
                entityId: $this->resolveAuditEntityId(),
                attribute: 'eav.' . $clave,
                before: $previousLogicalValue,
                after: $valor,
                event: $actual instanceof ConfiguracionUsuario ? 'updated' : 'created',
            );
        }
    }

    public function firmaActorId(): int|string
    {
        return $this->id;
    }

    public function firmaActorTipo(): string
    {
        return $this->getMorphClass();
    }

    public function firmaActorNombre(): string
    {
        return trim(implode(' ', array_filter([
            $this->nombres,
            $this->apellido_paterno,
            $this->apellido_materno,
        ], static fn (?string $parte): bool => $parte !== null && trim($parte) !== '')));
    }

    public function firmaActorCorreo(): ?string
    {
        return trim($this->correo) !== '' ? $this->correo : null;
    }

    public function firmaActorRfc(): ?string
    {
        $rfc = $this->getConfig('rfc');

        return is_string($rfc) && trim($rfc) !== ''
            ? strtoupper(trim($rfc))
            : null;
    }

    public function firmaActorCurp(): ?string
    {
        $curp = $this->getConfig('curp');

        return is_string($curp) && trim($curp) !== ''
            ? strtoupper(trim($curp))
            : null;
    }

    public function tienePermisoFirma(string $permiso): bool
    {
        return $this->hasPermission($permiso);
    }
}