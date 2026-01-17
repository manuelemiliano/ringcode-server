<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $documento_id
 * @property string $version
 * @property string $contenido
 * @property int $cat_status
 * @property \Carbon\Carbon|null $fecha_publicacion
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read \App\Models\Documento $documento
 * @property-read \App\Models\Catalogo $estatus
 * @property-read Collection<int, DocumentoAceptacion> $aceptaciones
 */
class DocumentoVersion extends Model
{
    use SoftDeletes;

    protected $table = 'documento_versiones';

    protected $fillable = ['documento_id', 'version', 'contenido', 'cat_status', 'fecha_publicacion'];

    /**
     * Relación: La versión pertenece a un documento maestro.
     * * @return BelongsTo<\App\Models\Documento, \App\Models\DocumentoVersion>
     */
    public function documento(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Documento, \App\Models\DocumentoVersion> */
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    /**
     * Relación: La versión tiene un estatus (Borrador, Publicado, etc.)
     * * @return BelongsTo<\App\Models\Catalogo, \App\Models\DocumentoVersion>
     */
    public function estatus(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Catalogo, \App\Models\DocumentoVersion> */
        return $this->belongsTo(Catalogo::class, 'cat_status');
    }

    /**
     * Relación: Una versión puede tener muchas aceptaciones de usuarios.
     * * @return HasMany<\App\Models\DocumentoAceptacion, \App\Models\DocumentoVersion>
     */
    public function aceptaciones(): HasMany
    {
        /** @var HasMany<\App\Models\DocumentoAceptacion, \App\Models\DocumentoVersion> */
        return $this->hasMany(DocumentoAceptacion::class, 'documento_version_id');
    }
}