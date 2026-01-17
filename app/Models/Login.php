<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;


/**
 * @property int $id
 * @property int $usuario_id
 * @property string $session_id
 * @property \App\Models\Usuario $usuario
 */

class Login extends Model
{
    protected $table = 'login';

    protected $fillable = [
        'usuario_id', 'session_id', 'ip_address', 'user_agent', 'last_activity', 'open',
    ];

    protected $casts = [
        'last_activity' => 'datetime',
        'open' => 'boolean',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
