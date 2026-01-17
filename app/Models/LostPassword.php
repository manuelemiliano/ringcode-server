<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $usuario_id
 * @property string $token
 * @property int $cat_status
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * * @property-read \App\Models\Usuario $usuario
 * @property-read \App\Models\Catalogo $estatus
 */
class LostPassword extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'lost_password';

    protected $fillable = [
        'usuario_id',
        'token',
        'cat_status',
    ];

    /**
     * Relación: Un token pertenece a un Usuario.
     * * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\LostPassword>
     */
    public function usuario(): BelongsTo
    {
        /** @var \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\LostPassword> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Relación: Un token tiene un Estatus (Catálogo).
     * * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Catalogo, \App\Models\LostPassword>
     */
    public function estatus(): BelongsTo
    {
        /** @var \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Catalogo, \App\Models\LostPassword> */
        return $this->belongsTo(Catalogo::class, 'cat_status', 'id');
    }
}