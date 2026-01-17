<?php

namespace App\Models;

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
 * * @property-read \App\Models\Usuario $usuario
 * @property-read \App\Models\Catalogo $estatus
 */
class ConfiguracionUsuario extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'configuracion_usuarios';

    protected $fillable = [
        'usuario_id',
        'clave',
        'valor',
        'cat_status',
    ];

    /** @return BelongsTo<\App\Models\Usuario, \App\Models\ConfiguracionUsuario> */
    public function usuario(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Usuario, \App\Models\ConfiguracionUsuario> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** @return BelongsTo<\App\Models\Catalogo, \App\Models\ConfiguracionUsuario> */
    public function estatus(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Catalogo, \App\Models\ConfiguracionUsuario> */
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }
}