<?php

namespace App\Models;

use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $nombre
 * @property string $slug
 * @property int $cat_tipo_documento
 * @property bool $obligatorio
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read Collection<int, DocumentoVersion> $versiones
 * @property-read DocumentoVersion|null $versionActual
 * @property-read DocumentoVersion|null $ultimaVersion
 * @property-read Collection<int, Role> $roles
 * @property-read Catalogo|null $tipo
 */
class Documento extends Model
{
    use SoftDeletes, TracksAuditChanges;

    protected $table = 'documentos';

    protected $fillable = ['nombre', 'slug', 'cat_tipo_documento', 'obligatorio'];

    protected $casts = [
        'obligatorio' => 'boolean',
    ];

    /**
     * Relación con Versiones
     * @return HasMany<DocumentoVersion, \App\Models\Documento>
     */
    public function versiones(): HasMany
    {
        /** @var HasMany<DocumentoVersion, \App\Models\Documento> */
        return $this->hasMany(DocumentoVersion::class, 'documento_id');
    }

    /**
     * Relación para ver la versión PUBLICADA
     * @return HasOne<DocumentoVersion, \App\Models\Documento>
     */
    public function versionActual(): HasOne
    {
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');

        /** @var HasOne<DocumentoVersion, \App\Models\Documento> */
        return $this->hasOne(DocumentoVersion::class, 'documento_id')
            ->where('cat_status', $idPublicado)
            ->latest('fecha_publicacion');
    }

    /**
     * Para ver la ÚLTIMA versión (Útil para el Admin)
     * @return HasOne<DocumentoVersion, \App\Models\Documento>
     */
    public function ultimaVersion(): HasOne
    {
        /** @var HasOne<DocumentoVersion, \App\Models\Documento> */
        return $this->hasOne(DocumentoVersion::class, 'documento_id')->latestOfMany();
    }

    /**
     * Relación con Roles (Target)
     * @return BelongsToMany<Role, \App\Models\Documento>
     */
    public function roles(): BelongsToMany
    {
        /** @var BelongsToMany<Role, \App\Models\Documento> */
        return $this->belongsToMany(Role::class, 'documento_rol', 'documento_id', 'role_id');
    }

    /**
     * Tipo de documento
     * @return BelongsTo<Catalogo, \App\Models\Documento>
     */
    public function tipo(): BelongsTo
    {
        /** @var BelongsTo<Catalogo, \App\Models\Documento> */
        return $this->belongsTo(Catalogo::class, 'cat_tipo_documento');
    }
}