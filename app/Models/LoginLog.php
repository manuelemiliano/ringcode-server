<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $usuario_id
 * @property string|null $usuario_input
 * @property string $ip_address
 * @property string $user_agent
 * @property bool $exitoso
 * @property string|null $mensaje_error
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * * @property-read \App\Models\Usuario|null $usuario
 */
class LoginLog extends Model
{
    protected $table = 'login_log';

    protected $fillable = [
        'usuario_id', 'usuario_input', 'ip_address', 'user_agent', 'exitoso', 'mensaje_error'
    ];

    protected $casts = [
        'exitoso' => 'boolean',
    ];

    /** @return BelongsTo<\App\Models\Usuario, \App\Models\LoginLog> */
    public function usuario(): BelongsTo
    {
        /** @var BelongsTo<\App\Models\Usuario, \App\Models\LoginLog> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}