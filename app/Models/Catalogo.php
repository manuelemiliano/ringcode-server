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
}