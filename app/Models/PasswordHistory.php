<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $usuario_id
 * @property string $password
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * * @property-read \App\Models\Usuario $usuario
 */
class PasswordHistory extends Model
{
    protected $table = 'password_history';

    protected $fillable = ['usuario_id', 'password'];

    /**
     * Relación: Un registro de historial pertenece a un Usuario.
     * * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\PasswordHistory>
     */
    public function usuario(): BelongsTo
    {
        /** @var \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\PasswordHistory> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}