<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionSistema extends Model
{
    protected $table = 'configuracion_sistema';
    
    protected $fillable = ['clave', 'valor', 'descripcion', 'tipo_dato'];

    // Helper estático para recuperar valores rápido en cualquier lugar
    // Uso: ConfiguracionSistema::getValor('login_max_attempts', 5);
    public static function getValor($clave, $default = null)
    {
        $config = self::where('clave', $clave)->first();
        return $config ? $config->valor : $default;
    }
}