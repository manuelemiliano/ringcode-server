<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string|null $uuid
 * @property bool $sso_managed
 * @property string $codigo
 * @property string $nombre
 * @property int $nivel_sugerido
 * @property string|null $descripcion
 * @property bool $activo
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 */
class PuestoCargo extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'puestos_cargos';

    protected $fillable = [
        'uuid',
        'sso_managed',
        'codigo',
        'nombre',
        'nivel_sugerido',
        'descripcion',
        'activo',
    ];

    protected $casts = [
        'sso_managed' => 'boolean',
        'nivel_sugerido' => 'integer',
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
     * @return HasMany<OrganigramaAsignacion, $this>
     */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(OrganigramaAsignacion::class, 'puesto_cargo_id');
    }
}
