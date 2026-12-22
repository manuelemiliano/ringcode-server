<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\OrganigramaInmutableException;
use App\Services\Organigrama\OrganigramaSyncContext;
use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string|null $uuid
 * @property int|null $dependencia_id
 * @property bool $sso_managed
 * @property string $numero_version
 * @property string $estado
 * @property bool $es_vigente
 * @property string|null $acta_numero
 * @property \Carbon\Carbon|null $acta_fecha
 * @property string|null $acta_archivo_path
 * @property string|null $acta_archivo_nombre
 * @property string|null $acta_archivo_sha256
 * @property array<string, mixed>|null $snapshot_json
 * @property string|null $hash_sha256
 * @property string|null $sso_sync_hash
 * @property string|null $observaciones
 * @property int|null $emitida_por
 * @property \Carbon\Carbon|null $emitida_en
 * @property int|null $creada_por
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read Dependencia|null $dependencia
 */
class OrganigramaVersion extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, TracksAuditChanges;

    public const ESTADO_BORRADOR = 'borrador';
    public const ESTADO_DEFINITIVA = 'definitiva';
    public const ESTADO_HISTORICA = 'historica';

    protected $table = 'organigrama_versiones';

    protected $fillable = [
        'uuid',
        'dependencia_id',
        'sso_managed',
        'numero_version',
        'estado',
        'es_vigente',
        'acta_numero',
        'acta_fecha',
        'acta_archivo_path',
        'acta_archivo_nombre',
        'acta_archivo_sha256',
        'snapshot_json',
        'hash_sha256',
        'sso_sync_hash',
        'observaciones',
        'emitida_por',
        'emitida_en',
        'creada_por',
    ];

    protected $casts = [
        'dependencia_id' => 'integer',
        'sso_managed' => 'boolean',
        'es_vigente' => 'boolean',
        'acta_fecha' => 'date',
        'snapshot_json' => 'array',
        'emitida_en' => 'datetime',
        'emitida_por' => 'integer',
        'creada_por' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $version): void {
            if (empty($version->uuid)) {
                $version->uuid = Str::uuid()->toString();
            }
        });

        static::updating(static function (self $version): void {
            $rawOriginalEstado = $version->getOriginal('estado');
            $originalEstado = is_string($rawOriginalEstado) ? $rawOriginalEstado : '';

            if ($originalEstado === self::ESTADO_HISTORICA) {
                throw new OrganigramaInmutableException(
                    "La versión histórica {$version->numero_version} es estrictamente inmutable y no puede modificarse."
                );
            }

            if ($originalEstado === self::ESTADO_DEFINITIVA) {
                $dirtyKeys = array_keys($version->getDirty());
                $allowedKeys = ['estado', 'es_vigente', 'updated_at'];
                $disallowed = array_diff($dirtyKeys, $allowedKeys);

                $isArchivingTransition = $disallowed === []
                    && $version->estado === self::ESTADO_HISTORICA
                    && $version->es_vigente === false;

                $ssoAllowedKeys = [
                    'sso_sync_hash',
                    'sso_managed',
                    'acta_archivo_path',
                    'acta_archivo_nombre',
                    'acta_archivo_sha256',
                    'updated_at',
                ];
                $isAuthorizedSsoSyncUpdate = OrganigramaSyncContext::isActive()
                    && array_diff($dirtyKeys, $ssoAllowedKeys) === [];

                if (! $isArchivingTransition && ! $isAuthorizedSsoSyncUpdate) {
                    throw new OrganigramaInmutableException(
                        "La versión definitiva {$version->numero_version} es estrictamente inmutable y no puede editarse."
                    );
                }
            }
        });

        static::deleting(static function (self $version): void {
            if ($version->estado !== self::ESTADO_BORRADOR) {
                throw new OrganigramaInmutableException(
                    "La versión {$version->numero_version} ({$version->estado}) es inmutable y no puede eliminarse."
                );
            }
        });
    }

    public function esBorrador(): bool
    {
        return $this->estado === self::ESTADO_BORRADOR;
    }

    public function esDefinitiva(): bool
    {
        return $this->estado === self::ESTADO_DEFINITIVA;
    }

    public function esHistorica(): bool
    {
        return $this->estado === self::ESTADO_HISTORICA;
    }

    public function esInmutable(): bool
    {
        return $this->estado !== self::ESTADO_BORRADOR;
    }

    /**
     * @return HasMany<OrganigramaNodo, $this>
     */
    public function nodos(): HasMany
    {
        return $this->hasMany(OrganigramaNodo::class, 'organigrama_version_id');
    }

    /**
     * @return HasMany<OrganigramaAsignacion, $this>
     */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(OrganigramaAsignacion::class, 'organigrama_version_id');
    }

    /**
     * @return HasMany<OrganigramaAuditoria, $this>
     */
    public function auditorias(): HasMany
    {
        return $this->hasMany(OrganigramaAuditoria::class, 'organigrama_version_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function emisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'emitida_por');
    }

    /**
     * @return BelongsTo<Dependencia, $this>
     */
    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class, 'dependencia_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creada_por');
    }
}
