<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoAceptacion extends Model
{
    protected $table = 'documento_aceptaciones';
    public $timestamps = false; // Manejamos 'aceptado_en' manualmente
    
    protected $fillable = [
        'usuario_id', 'documento_version_id', 'aceptado_en', 'ip_address', 'user_agent'
    ];
}