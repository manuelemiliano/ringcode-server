<?php

namespace Database\Seeders;

use App\Models\ConfiguracionSistema;
use Illuminate\Database\Seeder;

class SystemConfigSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // --- GRUPO: IDENTIDAD Y SEO ---
            [
                'clave' => 'system_app_name',
                'valor' => $config['system_app_name'] ?? config('app.name'),
                'categoria' => 'Identidad y SEO',
                'tipo_dato' => 'string',
                'descripcion' => 'Nombre global de la aplicación.',
            ],
            [
                'clave' => 'system_logo_url',
                'valor' => 'assets/media/logos/default.svg',
                'categoria' => 'Identidad y SEO',
                'tipo_dato' => 'string',
                'descripcion' => 'Ruta relativa del logotipo principal.',
            ],
            [
                'clave' => 'system_default_description',
                'valor' => 'Sistema administrativo empresarial.',
                'categoria' => 'Identidad y SEO',
                'tipo_dato' => 'string',
                'descripcion' => 'Meta descripción por defecto para buscadores.',
            ],
            [
                'clave' => 'seo_robots_directive',
                'valor' => 'index, follow',
                'categoria' => 'Identidad y SEO',
                'tipo_dato' => 'string',
                'descripcion' => 'Directiva robots (ej: noindex, nofollow).',
            ],
            [
                'clave' => 'social_twitter_handle',
                'valor' => '@manuelaguado',
                'categoria' => 'Identidad y SEO',
                'tipo_dato' => 'string',
                'descripcion' => 'Usuario de Twitter para tarjetas sociales.',
            ],

            // --- GRUPO: SEGURIDAD DE ACCESO ---
            [
                'clave' => 'login_max_attempts',
                'valor' => '5',
                'categoria' => 'Seguridad y Sesiones',
                'tipo_dato' => 'number',
                'descripcion' => 'Intentos fallidos antes del bloqueo temporal.',
            ],
            [
                'clave' => 'login_decay_minutes',
                'valor' => '3',
                'categoria' => 'Seguridad y Sesiones',
                'tipo_dato' => 'number',
                'descripcion' => 'Minutos de castigo tras bloquearse.',
            ],
            [
                'clave' => 'security_idle_timeout',
                'valor' => '15',
                'categoria' => 'Seguridad y Sesiones',
                'tipo_dato' => 'number',
                'descripcion' => 'Minutos de inactividad antes de bloquear pantalla.',
            ],
            [
                'clave' => 'security_idle_warning',
                'valor' => '60',
                'categoria' => 'Seguridad y Sesiones',
                'tipo_dato' => 'number',
                'descripcion' => 'Segundos de advertencia previa al bloqueo.',
            ],
            [
                'clave' => 'security_2fa_required',
                'valor' => 'false',
                'categoria' => 'Seguridad y Sesiones',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Obligar a todos los usuarios a usar Autenticación de Dos Factores (2FA).'
            ],
            [
                'clave' => 'security_2fa_codes_count',
                'valor' => '10', // Default estándar
                'categoria' => 'Seguridad y Sesiones', // O 'Políticas de 2FA'
                'tipo_dato' => 'number',
                'descripcion' => 'Cantidad de códigos de recuperación generados al activar 2FA (entre 3 y 20).'
            ],

            // --- GRUPO: POLÍTICAS DE CONTRASEÑA ---
            [
                'clave' => 'security_password_min_length',
                'valor' => '8',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'number',
                'descripcion' => 'Longitud mínima requerida.',
            ],
            [
                'clave' => 'security_require_uppercase',
                'valor' => 'true',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir mayúsculas.',
            ],
            [
                'clave' => 'security_require_lowercase',
                'valor' => 'true',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir minúsculas.',
            ],
            [
                'clave' => 'security_require_numbers',
                'valor' => 'true',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir números.',
            ],
            [
                'clave' => 'security_require_symbols',
                'valor' => 'false',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir símbolos especiales.',
            ],
            [
                'clave' => 'security_password_lifetime',
                'valor' => '90',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'number',
                'descripcion' => 'Días de vigencia (0 = Infinito).',
            ],
            [
                'clave' => 'security_history_limit',
                'valor' => '3',
                'categoria' => 'Políticas de Contraseña',
                'tipo_dato' => 'number',
                'descripcion' => 'No repetir las últimas N contraseñas.',
            ],

            // --- GRUPO: CONTROL OPERATIVO ---
            [
                'clave' => 'system_maintenance_mode',
                'valor' => 'false',
                'categoria' => 'Operación del Sistema',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Pone el sitio en modo mantenimiento (Error 503).',
            ],
            // --- GRUPO: PROTECCIÓN DE DATOS SENSIBLES ---
            [
                'clave' => 'security_pii_fields',
                'valor' => json_encode(['celular', 'correo_alternativo', 'fecha_nacimiento']),
                'categoria' => 'Cumplimiento Normativo', // O Seguridad
                'tipo_dato' => 'array', // Un nuevo tipo para nuestro renderizador
                'descripcion' => 'Lista de campos del perfil que serán cifrados en la base de datos.'
            ],
        ];

        foreach ($settings as $s) {
            ConfiguracionSistema::updateOrCreate(['clave' => $s['clave']], $s);
        }

    }
}
