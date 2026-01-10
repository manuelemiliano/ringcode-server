<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConfiguracionUsuario extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'configuracion_usuarios';

    protected $fillable = [
        'usuario_id',
        'clave',
        'valor',
        'cat_status'
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
    
    // Relación con el catálogo para saber si es vigente
    public function estatus()
    {
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }
}