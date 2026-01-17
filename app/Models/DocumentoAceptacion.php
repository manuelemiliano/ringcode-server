<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $usuario_id
 * @property int $documento_version_id
 * @property string $aceptado_en
 * @property string $ip_address
 * @property string $user_agent
 * * @property-read \App\Models\Usuario $usuario
 * @property-read \App\Models\DocumentoVersion $version
 */
class DocumentoAceptacion extends Model
{
    protected $table = 'documento_aceptaciones';

    /** @var bool */
    public $timestamps = false; // Manejamos 'aceptado_en' manualmente

    protected $fillable = [
        'usuario_id', 
        'documento_version_id', 
        'aceptado_en', 
        'ip_address', 
        'user_agent',
    ];

    /** @return BelongsTo<\App\Models\Usuario, \App\Models\DocumentoAceptacion> */
    public function usuario(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Usuario, \App\Models\DocumentoAceptacion> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** @return BelongsTo<\App\Models\DocumentoVersion, \App\Models\DocumentoAceptacion> */
    public function version(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\DocumentoVersion, \App\Models\DocumentoAceptacion> */
        return $this->belongsTo(DocumentoVersion::class, 'documento_version_id');
    }
}