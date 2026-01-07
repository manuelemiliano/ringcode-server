<?php

namespace App\Models;

// Importante: Extender de Authenticatable
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Usuario extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    // Especificamos la tabla personalizada
    protected $table = 'usuarios';

    protected $fillable = [
        'usuario',
        'nombres',
        'apellido_paterno',
        'apellido_materno',
        'correo',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Laravel espera que el campo de la contraseña se llame 'password'.
    // Como en tu migración ya se llama 'password', no necesitamos configuración extra.
}