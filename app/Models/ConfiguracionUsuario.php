<?php

namespace App\Models;

use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $usuario_id
 * @property string $clave
 * @property string $valor
 * @property int $cat_status
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read \App\Models\Usuario $usuario
 * @property-read \App\Models\Catalogo $estatus
 */
class ConfiguracionUsuario extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'configuracion_usuarios';

    protected $fillable = [
        'usuario_id',
        'clave',
        'valor',
        'cat_status',
    ];

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Catalogo, $this>
     */
    public function estatus(): BelongsTo
    {
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }
}