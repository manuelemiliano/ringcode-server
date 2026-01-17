<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginLog extends Model
{
    protected $table = 'login_log';

    protected $fillable = ['usuario_id', 'usuario_input', 'ip_address', 'user_agent', 'exitoso', 'mensaje_error'];

    // Relación opcional
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
