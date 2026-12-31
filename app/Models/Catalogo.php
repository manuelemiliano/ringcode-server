<?php

namespace App\Models;

use App\Traits\TracksAuditChanges;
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
 * @property string $nombre
 * @property string $catalogo
 * @property string $etiqueta
 * @property string $activo
 * @property int|null $orden
 * @property string|null $valor
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read Collection<int, \App\Models\Catalogo> $hijos
 * @property-read \App\Models\Catalogo|null $padre
 */
class Catalogo extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'catalogos';

    protected $fillable = ['catalogo_id', 'catalogo', 'etiqueta', 'activo', 'orden', 'valor'];

    /**
     * @return HasMany<Catalogo, $this>
     */
    public function hijos(): HasMany
    {
        return $this->hasMany(Catalogo::class, 'catalogo_id');
    }

    /**
     * @return BelongsTo<Catalogo, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'catalogo_id');
    }

    /**
     * @param string $slugPadre
     * @return Collection<int, Catalogo>
     */
    public static function getOpciones(string $slugPadre): Collection
    {
        // 1. Recuperamos al padre (que viene como mixed)
        $padre = Cache::remember("cat_slug_{$slugPadre}", 3600, function () use ($slugPadre) {
            return self::where('catalogo', $slugPadre)->first();
        });

        // 2. TYPE NARROWING: Verificamos que realmente sea una instancia de Catalogo
        // Si es null o cualquier otra cosa, devolvemos colección vacía.
        if (! $padre instanceof Catalogo) {
            return collect();
        }

        // Ahora PHPStan SABE que $padre es Catalogo, así que nos deja usar $padre->id
        
        // ... paso 3: Cache::remember ...
        $hijos = Cache::remember("cat_children_{$padre->id}", 3600, function () use ($padre) {
            return $padre->hijos()
                ->where('activo', 'true')
                ->orderBy('orden', 'asc')
                ->get(['id', 'etiqueta', 'valor']);
        });

        /** * Forzamos a que PHPStan vea la variable como mixed momentáneamente.
         * Esto elimina el error "always evaluate to true".
         * @var mixed $hijos 
         */
        $hijosValidables = $hijos;

        if (! $hijosValidables instanceof \Illuminate\Support\Collection) {
            return collect();
        }

        return $hijosValidables;
    }
}