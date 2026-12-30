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
            // --- GRUPO: CUMPLIMIENTO NORMATIVO ---
            [
                'clave' => 'security_pii_fields',
                'valor' => json_encode(['celular', 'correo_alternativo', 'fecha_nacimiento']),
                'categoria' => 'Cumplimiento Normativo', // O Seguridad
                'tipo_dato' => 'array', // Un nuevo tipo para nuestro renderizador
                'descripcion' => 'Lista de campos del perfil que serán cifrados en la base de datos.'
            ],
            [
                'clave' => 'security_log_retention_days',
                'valor' => '1825', // 5 Años (365 * 5) - Estándar fiscal/legal común
                'categoria' => 'Cumplimiento Normativo',
                'tipo_dato' => 'number',
                'descripcion' => 'Días de retención de logs. Los registros más antiguos serán eliminados permanentemente.'
            ],
            [
                'clave' => 'audit_enabled',
                'valor' => 'true',
                'categoria' => 'Cumplimiento Normativo',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Habilita o deshabilita globalmente la política por defecto del motor de auditoría.'
            ],
            [
                'clave' => 'audit_default_capture_mode',
                'valor' => 'payload_filtered',
                'categoria' => 'Cumplimiento Normativo',
                'tipo_dato' => 'string',
                'descripcion' => 'Modo de captura global por defecto (metadata_only, payload_filtered, diff_antes_despues, full_sanitized).'
            ],
            [
                'clave' => 'audit_default_denylist',
                'valor' => json_encode([
                    'password',
                    'password_confirmation',
                    'current_password',
                    '_token',
                    '_method',
                    'secret',
                    'token',
                    'access_token',
                    'refresh_token',
                    'authorization',
                    'api_key',
                ]),
                'categoria' => 'Cumplimiento Normativo',
                'tipo_dato' => 'array',
                'descripcion' => 'Campos excluidos globalmente por defecto en los registros de auditoría.'
            ],
            [
                'clave' => 'audit_default_sampling_rate',
                'valor' => '100',
                'categoria' => 'Cumplimiento Normativo',
                'tipo_dato' => 'number',
                'descripcion' => 'Porcentaje de muestreo global por defecto para eventos de auditoría (1 a 100).'
            ],
            // --- GRUPO: RESPALDOS Y RECUPERACIÓN ---
            [
                'clave' => 'backup_enabled',
                'valor' => 'true',
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'boolean',
                'descripcion' => 'Activar o desactivar respaldos automáticos.'
            ],
            [
                'clave' => 'backup_frequency_days',
                'valor' => '1',
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'number',
                'descripcion' => 'Frecuencia en días (1 = Diario).'
            ],
            [
                'clave' => 'backup_remote_host',
                'valor' => '192.168.1.XX',
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'string',
                'descripcion' => 'IP del servidor remoto para guardar respaldos (SFTP).'
            ],
            [
                'clave' => 'backup_remote_username',
                'valor' => 'backup_user',
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'string',
                'descripcion' => 'Usuario SSH/SFTP remoto.'
            ],
            [
                'clave' => 'backup_remote_password',
                'valor' => '', // Dejar vacío si se usa llave, o poner password
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'string',
                'descripcion' => 'Contraseña SFTP (Opcional si hay llave SSH configurada).'
            ],
            [
                'clave' => 'backup_remote_path',
                'valor' => '/backups/framedev',
                'categoria' => 'Respaldos y Recuperación',
                'tipo_dato' => 'string',
                'descripcion' => 'Ruta absoluta en el servidor remoto.'
            ],
        ];

        foreach ($settings as $s) {
            ConfiguracionSistema::updateOrCreate(['clave' => $s['clave']], $s);
        }

        // --- GRUPO: PARAMETRIZACIÓN (Logotipos) ---
        // firstOrCreate: re-ejecutar el seeder nunca debe borrar un logotipo ya personalizado.
        // Valor vacío = se usa el logotipo de fábrica definido en config/branding.php.
        /** @var array<string, array<string, mixed>> $logos */
        $logos = config('branding.logos', []);
        foreach ($logos as $logo) {
            ConfiguracionSistema::firstOrCreate(['clave' => $logo['config_key']], [
                'valor' => '',
                'categoria' => \App\Services\Branding\LogoService::CATEGORIA,
                'tipo_dato' => 'file',
                'descripcion' => $logo['label'].' (ruta en MinIO/S3: '.config('branding.directory', 'branding').').',
            ]);
        }

        // --- GRUPO: PARAMETRIZACIÓN (Imagen de portada del login) ---
        // firstOrCreate: re-ejecutar el seeder nunca debe borrar una imagen ya personalizada.
        // Valor vacío = se usa la imagen de fábrica definida en config/branding.php.
        /** @var array<string, array<string, mixed>> $loginCovers */
        $loginCovers = config('branding.login_cover.slots', []);
        $brandingDir = config('branding.directory', 'branding');
        $brandingDir = is_string($brandingDir) ? $brandingDir : 'branding';
        foreach ($loginCovers as $cover) {
            $label = is_string($cover['label'] ?? null) ? $cover['label'] : 'Imagen de login';
            ConfiguracionSistema::firstOrCreate(['clave' => $cover['config_key']], [
                'valor' => '',
                'categoria' => \App\Services\Branding\LoginCoverService::CATEGORIA,
                'tipo_dato' => 'file',
                'descripcion' => $label.' (ruta en MinIO/S3: '.$brandingDir.').',
            ]);
        }

        // --- GRUPO: FIRMA ELECTRÓNICA ---
        // firstOrCreate para preservar la configuración visual realizada por el administrador.
        $firmaSettings = [
            [
                'clave' => 'firma_electronica_enabled',
                'valor' => 'true',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Habilita o deshabilita globalmente el módulo de Firma Electrónica Avanzada.',
            ],
            [
                'clave' => 'firma_electronica_driver',
                'valor' => 'openssl_efirma',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Motor criptográfico activo (ej. openssl_efirma, local_mock).',
            ],
            [
                'clave' => 'firma_electronica_require_rfc_match',
                'valor' => 'true',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir que el RFC del certificado X.509 coincida con el del usuario firmante.',
            ],
            [
                'clave' => 'firma_electronica_require_curp_match',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Exigir que la CURP del certificado X.509 coincida con la del usuario firmante.',
            ],
            [
                'clave' => 'firma_electronica_verify_ca_chain',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Validar la cadena de confianza del certificado contra el bundle CA cargado en MinIO.',
            ],
            [
                'clave' => 'firma_electronica_ca_bundle_path',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Ruta en MinIO/S3 del bundle PEM de certificados raíz/intermedios de la Autoridad Certificadora.',
            ],
            [
                'clave' => 'firma_electronica_certificado_alerta_vencimiento_dias',
                'valor' => '30',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'number',
                'descripcion' => 'Días previos al vencimiento para mostrar alerta de certificado próximo a vencer.',
            ],
            [
                'clave' => 'firma_electronica_default_algorithm',
                'valor' => 'SHA-256',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Algoritmo de digestión por defecto para firmas electrónicas (SHA-256, SHA-384, SHA-512).',
            ],
            [
                'clave' => 'firma_electronica_allowed_algorithms',
                'valor' => '["SHA-256","SHA-384","SHA-512"]',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'array',
                'descripcion' => 'Lista de algoritmos criptográficos permitidos.',
            ],
            [
                'clave' => 'firma_electronica_allow_server_side_mode',
                'valor' => 'true',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Permitir firma efímera en memoria del lado del servidor.',
            ],
            [
                'clave' => 'firma_electronica_allow_client_side_mode',
                'valor' => 'true',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Permitir firma zero-knowledge en navegador (WebCrypto) con verificación en servidor.',
            ],
            [
                'clave' => 'firma_electronica_revocation_enabled',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Habilitar verificación de revocación de certificados ante CA (OCSP/CRL).',
            ],
            [
                'clave' => 'firma_electronica_revocation_driver',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Verificador de revocación activo (http_ocsp_crl o vacío para null).',
            ],
            [
                'clave' => 'firma_electronica_ocsp_url',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'URL del respondedor OCSP de la Autoridad Certificadora.',
            ],
            [
                'clave' => 'firma_electronica_crl_url',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'URL de la Lista de Certificados Revocados (CRL) de la Autoridad Certificadora.',
            ],
            [
                'clave' => 'firma_electronica_ca_api_token',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Token de autenticación opcional para endpoints CA (almacenado cifrado).',
            ],
            [
                'clave' => 'firma_electronica_revocation_fail_open',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Permitir firmar cuando el endpoint OCSP/CRL no responda (false = fail-closed recomendado en producción).',
            ],
            [
                'clave' => 'firma_electronica_revocation_timeout_seconds',
                'valor' => '10',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'number',
                'descripcion' => 'Tiempo máximo de espera (segundos) para consultas OCSP/CRL.',
            ],
            [
                'clave' => 'firma_electronica_revocation_cache_ttl_seconds',
                'valor' => '3600',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'number',
                'descripcion' => 'Segundos de caché para el estado de revocación por número de serie.',
            ],
            [
                'clave' => 'firma_electronica_timestamp_enabled',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Habilitar sellado de tiempo RFC 3161 / PSC NOM-151.',
            ],
            [
                'clave' => 'firma_electronica_timestamp_required',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Requerir constancia de sellado de tiempo obligatoria para completar firmas.',
            ],
            [
                'clave' => 'firma_electronica_timestamp_driver',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Driver de sellado de tiempo (rfc3161_http o vacío para null).',
            ],
            [
                'clave' => 'firma_electronica_tsa_url',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'URL del servidor de sellado de tiempo (TSA / PSC NOM-151).',
            ],
            [
                'clave' => 'firma_electronica_tsa_username',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Usuario de autenticación HTTP Basic para el servidor TSA.',
            ],
            [
                'clave' => 'firma_electronica_tsa_password',
                'valor' => '',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'string',
                'descripcion' => 'Contraseña del servidor TSA (almacenada cifrada).',
            ],
            [
                'clave' => 'firma_electronica_timestamp_timeout_seconds',
                'valor' => '15',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'number',
                'descripcion' => 'Tiempo máximo de espera (segundos) para solicitudes al servidor TSA.',
            ],
            [
                'clave' => 'firma_electronica_store_user_certificates',
                'valor' => 'true',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Permitir bóveda personal de certificados públicos (.cer) por usuario en MinIO.',
            ],
            [
                'clave' => 'firma_electronica_store_timestamp_tokens',
                'valor' => 'false',
                'categoria' => \App\Services\FirmaElectronica\FirmaElectronicaConfigResolver::CATEGORIA,
                'tipo_dato' => 'boolean',
                'descripcion' => 'Respaldar archivos de constancia de tiempo (.tst) en MinIO.',
            ],
        ];

        foreach ($firmaSettings as $firmaSetting) {
            ConfiguracionSistema::firstOrCreate(['clave' => $firmaSetting['clave']], $firmaSetting);
        }

    }
}
