<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int|null $catalogo_id
 * @property string $catalogo
 * @property string $etiqueta
 * @property string $activo
 * @property int|null $orden
 * @property string|null $valor
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read Collection<int, \App\Models\Catalogo> $hijos
 * @property-read \App\Models\Catalogo|null $padre
 */
class Catalogo extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['catalogo_id', 'catalogo', 'etiqueta', 'activo', 'orden', 'valor'];

    /** @return HasMany<\App\Models\Catalogo, \App\Models\Catalogo> */
    public function hijos(): HasMany
    {
        /** @var HasMany<\App\Models\Catalogo, \App\Models\Catalogo> */
        return $this->hasMany(Catalogo::class, 'catalogo_id');
    }

    /** @return BelongsTo<\App\Models\Catalogo, \App\Models\Catalogo> */
    public function padre(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Catalogo, \App\Models\Catalogo> */
        return $this->belongsTo(Catalogo::class, 'catalogo_id');
    }

    /** @return Collection<int, \App\Models\Catalogo> */
    public static function getOpciones(string $slugPadre): Collection
    {
        $padre = Cache::remember("cat_slug_{$slugPadre}", 3600, function () use ($slugPadre) {
            return self::where('catalogo', $slugPadre)->first();
        });

        if (!$padre) return collect([]);

        return Cache::remember("cat_children_{$padre->id}", 3600, function () use ($padre) {
            return $padre->hijos()
                ->where('activo', 'true')
                ->orderBy('orden', 'asc')
                ->get(['id', 'etiqueta', 'valor']);
        });
    }
}