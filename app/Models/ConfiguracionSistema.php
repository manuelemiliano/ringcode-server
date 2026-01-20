<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $clave
 * @property string|null $valor
 * @property string|null $descripcion
 * @property string $tipo_dato
 * @property string|null $categoria
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ConfiguracionSistema extends Model
{
    protected $table = 'configuracion_sistema';

    protected $fillable = ['clave', 'valor', 'descripcion', 'tipo_dato', 'categoria'];

    /**
     * Helper para obtener valores (con caché).
     *
     * @param string $clave
     * @param mixed $default
     * @return mixed
     */
    public static function getValor($clave, $default = null)
    {
        return Cache::remember("sys_config_{$clave}", 3600, function() use ($clave, $default) {
            $config = self::where('clave', $clave)->first();
            
            if (!$config) return $default;

            // Tipos de dato
            if ($config->tipo_dato === 'boolean') return $config->valor === 'true' || $config->valor === '1';
            if ($config->tipo_dato === 'number') return (int) $config->valor;
            
            // --- NUEVO: SOPORTE PARA ARRAY ---
if ($config->tipo_dato === 'array') {
                // CORRECCIÓN NIVEL 8: Casting (string) para evitar pasar null a json_decode
                return json_decode((string) $config->valor, true) ?? [];
            }
            
            return $config->valor;
        });
    }
}