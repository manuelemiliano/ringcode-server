<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Catalogo; 
use App\Models\Role; 

class Documento extends Model
{
    use SoftDeletes;
    protected $table = 'documentos';
    protected $fillable = ['nombre', 'slug', 'cat_tipo_documento', 'obligatorio'];

    // Relación con Versiones
    public function versiones()
    {
        return $this->hasMany(DocumentoVersion::class, 'documento_id');
    }

    // Relación para ver la versión PUBLICADA (Lo que ve el usuario)
    public function versionActual()
    {
        // Esto fallaba si no importabas Catalogo arriba
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');
        
        return $this->hasOne(DocumentoVersion::class, 'documento_id')
                    ->where('cat_status', $idPublicado)
                    ->latest('fecha_publicacion');
    }

    // NUEVA RELACIÓN: Para ver la ÚLTIMA versión (Aunque sea Borrador) - Útil para el Admin
    public function ultimaVersion()
    {
        return $this->hasOne(DocumentoVersion::class, 'documento_id')->latestOfMany();
    }

    // Relación con Roles (Target)
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'documento_rol', 'documento_id', 'role_id');
    }
    
    // Tipo de documento
    public function tipo()
    {
        return $this->belongsTo(Catalogo::class, 'cat_tipo_documento');
    }
}