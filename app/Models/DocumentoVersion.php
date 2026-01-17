<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentoVersion extends Model
{
    use SoftDeletes;

    protected $table = 'documento_versiones';

    protected $fillable = ['documento_id', 'version', 'contenido', 'cat_status', 'fecha_publicacion'];

    public function documento()
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    public function estatus()
    {
        return $this->belongsTo(Catalogo::class, 'cat_status');
    }

    public function aceptaciones()
    {
        return $this->hasMany(DocumentoAceptacion::class, 'documento_version_id');
    }
}
