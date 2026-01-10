<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ConfiguracionSistema;

class SystemConfigSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'clave' => 'login_max_attempts',
                'valor' => '5',
                'descripcion' => 'Número máximo de intentos fallidos antes del bloqueo.',
                'tipo_dato' => 'number'
            ],
            [
                'clave' => 'login_decay_minutes',
                'valor' => '3', // Minutos
                'descripcion' => 'Tiempo de bloqueo (en minutos) tras superar intentos.',
                'tipo_dato' => 'number'
            ],
            [
                'clave' => 'system_maintenance_mode',
                'valor' => 'false',
                'descripcion' => 'Pone el sistema en modo mantenimiento.',
                'tipo_dato' => 'boolean'
            ],
        ];

        foreach ($settings as $s) {
            ConfiguracionSistema::updateOrCreate(['clave' => $s['clave']], $s);
        }
    }
}