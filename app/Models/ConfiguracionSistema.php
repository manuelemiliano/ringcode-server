<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ConfiguracionSistema extends Model
{
    protected $table = 'configuracion_sistema';

    protected $fillable = ['clave', 'valor', 'descripcion', 'tipo_dato', 'categoria'];

    // Helper para obtener valores (con caché)
    public static function getValor($clave, $default = null)
    {
        return Cache::remember("sys_config_{$clave}", 3600, function () use ($clave, $default) {
            $config = self::where('clave', $clave)->first();

            if (! $config) {
                return $default;
            }

            // Retornamos el tipo correcto
            if ($config->tipo_dato === 'boolean') {
                return $config->valor === 'true' || $config->valor === '1';
            }
            if ($config->tipo_dato === 'number') {
                return (int) $config->valor;
            }

            return $config->valor;
        });
    }
}
