<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LostPassword extends Model
{
    use HasFactory, SoftDeletes;

    // Especificamos la tabla explícitamente por tener guion bajo
    protected $table = 'lost_password';

    protected $fillable = [
        'usuario_id',
        'token',
        'cat_status',
    ];

    /**
     * Relación: Un token pertenece a un Usuario.
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Relación: Un token tiene un Estatus (Catálogo).
     * IMPORTANTE: Definimos 'cat_status' como la llave foránea personalizada.
     */
    public function estatus()
    {
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }
}
