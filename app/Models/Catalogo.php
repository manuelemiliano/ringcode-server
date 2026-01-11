<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Catalogo extends Model
{
    use HasFactory, SoftDeletes;


    protected $fillable = [
        'catalogo_id', // El padre
        'catalogo',    // Código interno (ej: L_PASS_PEND)
        'etiqueta',    // Lo que se ve (ej: Pendiente)
        'activo',
        'orden',
        'valor'
    ];

    // Relación recursiva: Un catálogo tiene hijos (sub-opciones)
    public function hijos()
    {
        return $this->hasMany(Catalogo::class, 'catalogo_id');
    }

    // Relación recursiva inversa: Un catálogo tiene un padre
    public function padre()
    {
        return $this->belongsTo(Catalogo::class, 'catalogo_id');
    }

    /**
     * Helper para obtener opciones de un catálogo específico.
     * 
     * @param string $slugPadre  El código del agrupador (ej: 'SYS_ZONA_HORARIA')
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function getOpciones($slugPadre)
    {
        // 1. Buscamos el ID del padre usando Cache para optimizar
        // (Usamos una clave de cache simple por slug)
        $padre = \Illuminate\Support\Facades\Cache::remember("cat_slug_{$slugPadre}", 3600, function () use ($slugPadre) {
            return self::where('catalogo', $slugPadre)->first();
        });

        if (!$padre) {
            return collect([]); // Retorna colección vacía si no existe
        }

        // 2. Retornamos los hijos activos y ordenados
        // Cacheamos también el resultado de los hijos
        return \Illuminate\Support\Facades\Cache::remember("cat_children_{$padre->id}", 3600, function () use ($padre) {
            return $padre->hijos()
                         ->where('activo', 'true')
                         ->orderBy('orden', 'asc')
                         ->get(['id', 'etiqueta', 'valor']); // Solo traemos lo necesario
        });
    }
}