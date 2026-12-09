<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\OrganigramaInmutableException;
use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organigrama_version_id
 * @property int $area_id
 * @property int|null $area_padre_id
 * @property int $nivel_jerarquico
 * @property int $tipo_unidad_id
 * @property int $orden
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read OrganigramaVersion|null $version
 * @property-read Area|null $area
 * @property-read Area|null $areaPadre
 * @property-read Catalogo|null $tipoUnidad
 */
class OrganigramaNodo extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, TracksAuditChanges;

    protected $table = 'organigrama_nodos';

    protected $fillable = [
        'organigrama_version_id',
        'area_id',
        'area_padre_id',
        'nivel_jerarquico',
        'tipo_unidad_id',
        'orden',
    ];

    protected $casts = [
        'organigrama_version_id' => 'integer',
        'area_id' => 'integer',
        'area_padre_id' => 'integer',
        'nivel_jerarquico' => 'integer',
        'tipo_unidad_id' => 'integer',
        'orden' => 'integer',
    ];

    protected static function booted(): void
    {
        $guard = static function (self $nodo): void {
            $version = OrganigramaVersion::find($nodo->organigrama_version_id);
            if ($version !== null && $version->esInmutable()) {
                throw new OrganigramaInmutableException(
                    "No se pueden modificar los nodos de la versión {$version->numero_version} porque es inmutable."
                );
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return BelongsTo<OrganigramaVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(OrganigramaVersion::class, 'organigrama_version_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function areaPadre(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_padre_id');
    }

    /**
     * @return BelongsTo<Catalogo, $this>
     */
    public function tipoUnidad(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'tipo_unidad_id');
    }
}
