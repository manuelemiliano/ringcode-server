<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Delegación operativa de alcance y permisos otorgada por un Titular de Área a su personal adscrito.
 *
 * @property int $id
 * @property int $area_origen_id
 * @property int $usuario_otorgante_id
 * @property int $usuario_delegado_id
 * @property bool $heredar_subarbol
 * @property array<int, int>|null $areas_especificas_json
 * @property array<int, string> $permisos_json
 * @property Carbon|null $vigente_desde
 * @property Carbon|null $vigente_hasta
 * @property bool $activo
 * @property string|null $observaciones
 * @property int|null $revocado_por
 * @property Carbon|null $revocado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Area $areaOrigen
 * @property-read Usuario $otorgante
 * @property-read Usuario $delegado
 * @property-read Usuario|null $revocador
 */
class OrganigramaDelegacion extends Model
{
    use SoftDeletes;

    protected $table = 'organigrama_delegaciones';

    protected $fillable = [
        'area_origen_id',
        'usuario_otorgante_id',
        'usuario_delegado_id',
        'heredar_subarbol',
        'areas_especificas_json',
        'permisos_json',
        'vigente_desde',
        'vigente_hasta',
        'activo',
        'observaciones',
        'revocado_por',
        'revocado_en',
    ];

    protected $casts = [
        'heredar_subarbol' => 'boolean',
        'areas_especificas_json' => 'array',
        'permisos_json' => 'array',
        'vigente_desde' => 'date',
        'vigente_hasta' => 'date',
        'activo' => 'boolean',
        'revocado_en' => 'datetime',
    ];

    /** @return BelongsTo<Area, $this> */
    public function areaOrigen(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_origen_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function otorgante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_otorgante_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function delegado(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_delegado_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function revocador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revocado_por');
    }

    /**
     * Delegaciones activas y dentro de su ventana de vigencia al día actual.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        $hoy = Carbon::today()->toDateString();

        return $query
            ->where('activo', true)
            ->where(static function (Builder $q) use ($hoy): void {
                $q->whereNull('vigente_desde')->orWhereDate('vigente_desde', '<=', $hoy);
            })
            ->where(static function (Builder $q) use ($hoy): void {
                $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $hoy);
            });
    }
}
