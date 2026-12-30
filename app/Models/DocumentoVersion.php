<?php

namespace App\Models;

use App\Traits\TracksAuditChanges;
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
 * @property-read \App\Models\Documento $documento
 * @property-read \App\Models\Catalogo $estatus
 * @property-read Collection<int, DocumentoAceptacion> $aceptaciones
 */
class DocumentoVersion extends Model
{
    use SoftDeletes, TracksAuditChanges;

    protected $table = 'documento_versiones';

    protected $fillable = ['documento_id', 'version', 'contenido', 'cat_status', 'fecha_publicacion'];

    /**
     * Relación: La versión pertenece a un documento maestro.
     *
     * @return BelongsTo<Documento, $this>
     */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    /**
     * Relación: La versión tiene un estatus (Borrador, Publicado, etc.)
     *
     * @return BelongsTo<Catalogo, $this>
     */
    public function estatus(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'cat_status');
    }

    /**
     * Relación: Una versión puede tener muchas aceptaciones de usuarios.
     *
     * @return HasMany<DocumentoAceptacion, $this>
     */
    public function aceptaciones(): HasMany
    {
        return $this->hasMany(DocumentoAceptacion::class, 'documento_version_id');
    }
}