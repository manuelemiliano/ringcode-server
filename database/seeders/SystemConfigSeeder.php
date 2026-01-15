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
            
            // 1. Longitud
            [
                'clave' => 'security_password_min_length', 
                'valor' => '8', 
                'tipo_dato' => 'number', 
                'descripcion' => 'Longitud mínima de la contraseña.'
            ],
            
            // 2. Complejidad (Checkboxes)
            [
                'clave' => 'security_require_uppercase', 
                'valor' => 'true', 
                'tipo_dato' => 'boolean', 
                'descripcion' => 'Exigir al menos una letra mayúscula.'
            ],
            [   
                'clave' => 'security_require_lowercase', 
                'valor' => 'true', 
                'tipo_dato' => 'boolean', 
                'descripcion' => 'Exigir al menos una letra minúscula.'
            ],
            [
                'clave' => 'security_require_numbers',   
                'valor' => 'true', 
                'tipo_dato' => 'boolean', 
                'descripcion' => 'Exigir al menos un número.'
            ],
            [
                'clave' => 'security_require_symbols',   
                'valor' => 'false', 'tipo_dato' => 'boolean', 
                'descripcion' => 'Exigir al menos un símbolo (!@#$).'
            ],

            // 3. Caducidad (Temporicidad)
            [
                'clave' => 'security_password_lifetime', 
                'valor' => '90', 'tipo_dato' => 'number', 
                'descripcion' => 'Días de vigencia de la contraseña (0 = No caduca).'
            ],

            // 4. Historial (No repetir)
            [
                'clave' => 'security_history_limit', 
                'valor' => '3', 
                'tipo_dato' => 'number', 
                'descripcion' => 'Número de contraseñas anteriores que no se pueden repetir (0 = Desactivado).'
            ],
            //bloqueo de pantalla
            [
                'clave' => 'security_idle_timeout',
                'valor' => '15', // Minutos
                'descripcion' => 'Tiempo de inactividad (minutos) antes de mostrar la advertencia de bloqueo.',
                'tipo_dato' => 'number'
            ],
            [
                'clave' => 'security_idle_warning',
                'valor' => '60', // Segundos
                'descripcion' => 'Tiempo de espera (segundos) en la ventana de advertencia antes de bloquear.',
                'tipo_dato' => 'number'
            ],
            [
                'clave' => 'system_app_name', 
                'valor' => 'Framedev v12', 
                'tipo_dato' => 'string', 
                'descripcion' => 'Nombre global de la aplicación'
            ],
            [
                'clave' => 'system_default_description', 
                'valor' => 'Sistema administrativo empresarial.', 
                'tipo_dato' => 'string', 
                'descripcion' => 'Descripción por defecto para SEO'
            ],
            [
                'clave' => 'seo_robots_directive', 
                'valor' => 'index, follow', 
                'tipo_dato' => 'string', 
                'descripcion' => 'Directiva robots (ej: noindex, nofollow)'
            ],
            [
                'clave' => 'social_twitter_handle', 
                'valor' => '@mi_empresa', 
                'tipo_dato' => 'string', 
                'descripcion' => 'Usuario de Twitter para tarjetas'
            ],
            [
                'clave' => 'system_logo_url', 
                'valor' => 'assets/media/app/default-logo.png', 
                'tipo_dato' => 'string', 'descripcion' => 
                'Ruta del Logo Principal'
            ],
        ];

        foreach ($settings as $s) {
            ConfiguracionSistema::updateOrCreate(['clave' => $s['clave']], $s);
        }

    }
}