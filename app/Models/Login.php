<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $usuario_id
 * @property string $session_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property \Carbon\Carbon|null $last_activity
 * @property bool $open
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * * @property-read \App\Models\Usuario|null $usuario
 */
class Login extends Model
{
    protected $table = 'login';

    protected $fillable = [
        'usuario_id', 
        'session_id', 
        'ip_address', 
        'user_agent', 
        'last_activity', 
        'open',
    ];

    protected $casts = [
        'last_activity' => 'datetime',
        'open' => 'boolean',
    ];

    /**
     * Relación con el usuario de la sesión.
     * * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\Login>
     */
    public function usuario(): BelongsTo
    {
        /** @var \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, \App\Models\Login> */
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}