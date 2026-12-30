<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string|null $uuid
 * @property bool $sso_managed
 * @property int $dependencia_id
 * @property int|null $area_padre_id
 * @property int|null $area_sucesora_id
 * @property int $tipo_unidad_id
 * @property int $nivel_jerarquico
 * @property string $codigo
 * @property string|null $siglas
 * @property string $nombre
 * @property bool $activo
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read Dependencia|null $dependencia
 * @property-read Area|null $areaPadre
 * @property-read Area|null $areaSucesora
 * @property-read Catalogo|null $tipoUnidad
 */
class Area extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'areas';

    protected $fillable = [
        'uuid',
        'sso_managed',
        'dependencia_id',
        'area_padre_id',
        'area_sucesora_id',
        'tipo_unidad_id',
        'nivel_jerarquico',
        'codigo',
        'siglas',
        'nombre',
        'activo',
    ];

    protected $casts = [
        'sso_managed' => 'boolean',
        'dependencia_id' => 'integer',
        'area_padre_id' => 'integer',
        'area_sucesora_id' => 'integer',
        'tipo_unidad_id' => 'integer',
        'nivel_jerarquico' => 'integer',
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
        });
    }

    /**
     * @return BelongsTo<Dependencia, $this>
     */
    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class, 'dependencia_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function areaPadre(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_padre_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function areaSucesora(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_sucesora_id');
    }

    /**
     * @return HasMany<Area, $this>
     */
    public function subareas(): HasMany
    {
        return $this->hasMany(Area::class, 'area_padre_id');
    }

    /**
     * @return BelongsTo<Catalogo, $this>
     */
    public function tipoUnidad(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'tipo_unidad_id');
    }

    /**
     * @return HasMany<OrganigramaNodo, $this>
     */
    public function nodos(): HasMany
    {
        return $this->hasMany(OrganigramaNodo::class, 'area_id');
    }

    /**
     * @return HasMany<OrganigramaAsignacion, $this>
     */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(OrganigramaAsignacion::class, 'area_id');
    }

    public function esStaff(): bool
    {
        $tipo = $this->tipoUnidad;

        return $tipo !== null && strtolower((string) $tipo->valor) === 'staff';
    }
}
