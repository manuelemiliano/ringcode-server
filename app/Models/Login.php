<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Login extends Model
{
    protected $table = 'login';

    protected $fillable = [
        'usuario_id', 'session_id', 'ip_address', 'user_agent', 'last_activity', 'open'
    ];

    protected $casts = [
        'last_activity' => 'datetime',
        'open' => 'boolean',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}