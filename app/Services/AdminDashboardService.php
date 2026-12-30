<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\Login;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemErrorLog;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class AdminDashboardService
{
    public function __construct(
        private readonly ?FrameworkConfigInspectorService $configInspector = null
    ) {}

    /**
     * Construye todos los indicadores, catálogos, documentos, parámetros y salud del sistema
     * para el dashboard principal de administración.
     *
     * @param Usuario|null $currentUser
     * @return array<string, mixed>
     */
    public function getDashboardData(?Usuario $currentUser = null): array
    {
        $sqlConnected = true;
        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $sqlConnected = false;
        }

        // 1. Métricas de Usuarios, Roles y Permisos
        $usersTotal = Usuario::count();
        $estatusActivoId = Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');
        $usersActive = is_numeric($estatusActivoId)
            ? Usuario::where('cat_status', (int) $estatusActivoId)->count()
            : $usersTotal;
        $usersWith2fa = Usuario::whereNotNull('two_factor_confirmed_at')->count();
        $usersMustChangePassword = Usuario::where('must_change_password', true)->count();

        $rolesTotal = Role::count();
        $permissionsTotal = Permission::count();
        $activeSessions = Login::where('open', true)->count();
        $failedLogins24h = LoginLog::where('exitoso', false)
            ->where('created_at', '>=', Carbon::now()->subDay())
            ->count();

        // 2. Último logueo (global y del usuario actual)
        $lastLogin = $this->getLastLoginInfo($currentUser);

        // 3. MongoDB: Auditoría (audit_logs) y Errores del Sistema (system_errors)
        $mongoData = $this->getMongoMetrics();

        // 4. Relación de Catálogos
        $catalogsRoot = Catalogo::whereNull('catalogo_id')
            ->withCount('hijos')
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $catalogsList = [];
        foreach ($catalogsRoot as $cat) {
            /** @var Catalogo $cat */
            $hijosCountRaw = $cat->getAttribute('hijos_count');
            $hijosCount = is_numeric($hijosCountRaw) ? (int) $hijosCountRaw : 0;

            $catalogsList[] = [
                'id' => $cat->id,
                'catalogo' => $cat->catalogo,
                'etiqueta' => $cat->etiqueta,
                'hijos_count' => $hijosCount,
                'activo' => $cat->activo === 'true' || $cat->activo === '1',
                'orden' => $cat->orden,
            ];
        }

        $catalogsTotalItems = Catalogo::count();
        $catalogsActiveItems = Catalogo::whereIn('activo', ['true', '1'])->count();

        // 5. Documentos Legales
        $legalData = $this->getLegalMetrics();

        // 6. Estado de Redis
        $redisConnected = $this->checkRedisConnection();

        // 7. Parámetros del entorno requeridos por README.md
        $readmeParams = $this->getReadmeParameters($sqlConnected, $mongoData['connected'], $redisConnected);

        // 8. Configuración del framework (tabla configuracion_sistema)
        $frameworkConfig = $this->getFrameworkConfiguration();

        // 9. Requisitos de servidor (extensiones PHP y permisos de escritura del README)
        $serverRequirements = $this->getServerRequirements();

        // 10. Resumen de salud de servicios
        $servicesHealth = $this->buildServicesHealth($sqlConnected, $mongoData, $redisConnected);

        // 11. Auditoría de archivos de configuración del servidor (Nginx, Supervisor, MinIO, .env)
        $configAudit = ($this->configInspector ?? app(FrameworkConfigInspectorService::class))->inspect();

        return [
            'kpis' => [
                'users_total' => $usersTotal,
                'users_active' => $usersActive,
                'users_2fa' => $usersWith2fa,
                'users_must_change_password' => $usersMustChangePassword,
                'roles_total' => $rolesTotal,
                'permissions_total' => $permissionsTotal,
                'active_sessions' => $activeSessions,
                'failed_logins_24h' => $failedLogins24h,
                'audit_total' => $mongoData['audit_total'],
                'audit_today' => $mongoData['audit_today'],
                'audit_last_7_days' => $mongoData['audit_last_7_days'],
                'system_errors_total' => $mongoData['errors_total'],
                'system_errors_24h' => $mongoData['errors_24h'],
                'catalogs_root_total' => count($catalogsList),
                'catalogs_items_total' => $catalogsTotalItems,
                'catalogs_active_total' => $catalogsActiveItems,
                'legal_total' => $legalData['total'],
                'legal_published' => $legalData['published'],
                'legal_mandatory' => $legalData['mandatory'],
                'legal_drafts' => $legalData['drafts'],
                'legal_acceptances' => $legalData['acceptances'],
            ],
            'lastLogin' => $lastLogin,
            'auditChart' => [
                'connected' => $mongoData['connected'],
                'labels' => $mongoData['chart_labels'],
                'series' => $mongoData['chart_series'],
                'recent' => $mongoData['recent'],
            ],
            'catalogs' => $catalogsList,
            'legalDocuments' => $legalData['documents'],
            'servicesHealth' => $servicesHealth,
            'readmeParams' => $readmeParams,
            'frameworkConfig' => $frameworkConfig,
            'serverRequirements' => $serverRequirements,
            'configAudit' => $configAudit,
        ];
    }

    /**
     * Obtiene la información del último logueo global y del usuario autenticado.
     *
     * @param Usuario|null $currentUser
     * @return array<string, array<string, mixed>|null>
     */
    private function getLastLoginInfo(?Usuario $currentUser): array
    {
        $systemLast = null;

        /** @var Login|null $latestLogin */
        $latestLogin = Login::with('usuario')->latest('created_at')->first();

        if ($latestLogin && $latestLogin->created_at) {
            $usr = $latestLogin->usuario;
            $systemLast = [
                'usuario' => $usr ? $usr->usuario : 'Usuario',
                'nombre' => $usr ? trim($usr->nombres.' '.$usr->apellido_paterno) : 'Desconocido',
                'fecha' => $latestLogin->created_at->format('d/m/Y H:i:s'),
                'human' => $latestLogin->created_at->diffForHumans(),
                'ip' => $latestLogin->ip_address ?? 'N/A',
                'open' => (bool) $latestLogin->open,
            ];
        } else {
            /** @var LoginLog|null $latestLog */
            $latestLog = LoginLog::with('usuario')
                ->where('exitoso', true)
                ->latest('created_at')
                ->first();

            if ($latestLog && $latestLog->created_at) {
                $usr = $latestLog->usuario;
                $systemLast = [
                    'usuario' => $usr ? $usr->usuario : ($latestLog->usuario_input ?? 'Usuario'),
                    'nombre' => $usr ? trim($usr->nombres.' '.$usr->apellido_paterno) : ($latestLog->usuario_input ?? 'Desconocido'),
                    'fecha' => $latestLog->created_at->format('d/m/Y H:i:s'),
                    'human' => $latestLog->created_at->diffForHumans(),
                    'ip' => $latestLog->ip_address,
                    'open' => false,
                ];
            }
        }

        $currentUserLast = null;
        if ($currentUser) {
            /** @var Login|null $myLogin */
            $myLogin = Login::where('usuario_id', $currentUser->id)
                ->latest('created_at')
                ->first();

            if ($myLogin && $myLogin->created_at) {
                $currentUserLast = [
                    'fecha' => $myLogin->created_at->format('d/m/Y H:i:s'),
                    'human' => $myLogin->created_at->diffForHumans(),
                    'ip' => $myLogin->ip_address ?? 'N/A',
                ];
            }
        }

        return [
            'system' => $systemLast,
            'currentUser' => $currentUserLast,
        ];
    }

    /**
     * Obtiene conteos y serie de los últimos 7 días de MongoDB (auditoría y errores).
     *
     * @return array{
     *     connected: bool,
     *     audit_total: int,
     *     audit_today: int,
     *     audit_last_7_days: int,
     *     errors_total: int,
     *     errors_24h: int,
     *     chart_labels: list<string>,
     *     chart_series: list<int>,
     *     recent: list<array<string, mixed>>
     * }
     */
    private function getMongoMetrics(): array
    {
        $labels = [];
        $series = [];
        $today = Carbon::today();

        for ($i = 6; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $labels[] = $day->format('d/m');
            $series[] = 0;
        }

        try {
            $auditTotal = AuditLog::count();
            $auditToday = AuditLog::where('created_at', '>=', $today)->count();

            $auditLast7Days = 0;
            for ($i = 6; $i >= 0; $i--) {
                $dayStart = $today->copy()->subDays($i)->startOfDay();
                $dayEnd = $dayStart->copy()->endOfDay();
                $dayCount = AuditLog::whereBetween('created_at', [$dayStart, $dayEnd])->count();
                $series[6 - $i] = $dayCount;
                $auditLast7Days += $dayCount;
            }

            $errorsTotal = SystemErrorLog::count();
            $errors24h = SystemErrorLog::where('datetime', '>=', Carbon::now()->subDay())->count();

            $recentLogs = AuditLog::orderBy('created_at', 'desc')->take(5)->get();
            $recent = [];
            foreach ($recentLogs as $log) {
                /** @var AuditLog $log */
                $recent[] = [
                    'usuario' => $log->usuario_nombre ?? 'Invitado',
                    'permiso' => $log->permiso ?? '-',
                    'metodo' => strtoupper($log->metodo ?? 'GET'),
                    'url' => \Illuminate\Support\Str::limit((string) $log->url, 42),
                    'status' => $log->status ?? 200,
                    'fecha' => $log->created_at->format('d/m H:i'),
                    'human' => $log->created_at->diffForHumans(),
                ];
            }

            return [
                'connected' => true,
                'audit_total' => $auditTotal,
                'audit_today' => $auditToday,
                'audit_last_7_days' => $auditLast7Days,
                'errors_total' => $errorsTotal,
                'errors_24h' => $errors24h,
                'chart_labels' => $labels,
                'chart_series' => array_values($series),
                'recent' => $recent,
            ];
        } catch (\Throwable) {
            return [
                'connected' => false,
                'audit_total' => 0,
                'audit_today' => 0,
                'audit_last_7_days' => 0,
                'errors_total' => 0,
                'errors_24h' => 0,
                'chart_labels' => $labels,
                'chart_series' => array_values($series),
                'recent' => [],
            ];
        }
    }

    /**
     * Obtiene el resumen y listado reciente de documentos legales.
     *
     * @return array{
     *     total: int,
     *     published: int,
     *     mandatory: int,
     *     drafts: int,
     *     acceptances: int,
     *     documents: list<array<string, mixed>>
     * }
     */
    private function getLegalMetrics(): array
    {
        $docs = Documento::with(['tipo', 'versionActual', 'ultimaVersion.estatus', 'roles'])
            ->latest('updated_at')
            ->get();

        $total = $docs->count();
        $published = 0;
        $mandatory = 0;
        $drafts = 0;
        $list = [];

        foreach ($docs as $doc) {
            /** @var Documento $doc */
            if ($doc->obligatorio) {
                $mandatory++;
            }

            $versionActual = $doc->versionActual;
            $ultimaVersion = $doc->ultimaVersion;

            if ($versionActual !== null) {
                $published++;
            } else {
                $drafts++;
            }

            if (count($list) < 6) {
                $estatusObj = $ultimaVersion?->estatus;
                $estatusCatalogo = $estatusObj !== null ? $estatusObj->catalogo : 'SIN_VERSION';
                $estatusEtiqueta = $estatusObj !== null ? $estatusObj->etiqueta : 'Sin versión';
                $tipoObj = $doc->tipo;

                $list[] = [
                    'id' => $doc->id,
                    'nombre' => $doc->nombre,
                    'slug' => $doc->slug,
                    'tipo' => $tipoObj !== null ? $tipoObj->etiqueta : 'General',
                    'obligatorio' => (bool) $doc->obligatorio,
                    'version_publicada' => $versionActual?->version,
                    'ultima_version' => $ultimaVersion?->version,
                    'estatus_code' => $estatusCatalogo,
                    'estatus' => $estatusEtiqueta,
                    'roles_count' => $doc->roles->count(),
                ];
            }
        }

        return [
            'total' => $total,
            'published' => $published,
            'mandatory' => $mandatory,
            'drafts' => $drafts,
            'acceptances' => DocumentoAceptacion::count(),
            'documents' => $list,
        ];
    }

    /**
     * Verifica la conectividad actual con Redis.
     */
    private function checkRedisConnection(): bool
    {
        try {
            Redis::connection()->ping();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Recopila los parámetros de entorno y servicios documentados en README.md
     * sin exponer secretos o contraseñas.
     *
     * @return array<string, list<array{key: string, label: string, value: string, status: string}>>
     */
    private function getReadmeParameters(bool $sqlConnected, bool $mongoConnected, bool $redisConnected): array
    {
        $appName = $this->configString('app.name', 'Laravel');
        $appEnv = $this->configString('app.env', 'production');
        $appDebug = (bool) config('app.debug', false);
        $appUrl = $this->configString('app.url', '-');
        $appKeySet = $this->configString('app.key', '') !== '';
        $ssoMode = $this->configString('sso.mode', 'local');
        $ssoBaseUrl = $this->configString('sso.base_url', '');

        $dbConn = $this->configString('database.default', 'mysql');
        $dbHost = $this->configString("database.connections.{$dbConn}.host", '-');
        $dbPort = $this->configString("database.connections.{$dbConn}.port", '3306');
        $dbName = $this->configString("database.connections.{$dbConn}.database", '-');

        $mongoHost = $this->configString('database.connections.mongodb.host', '127.0.0.1');
        $mongoPort = $this->configString('database.connections.mongodb.port', '27017');
        $mongoDb = $this->configString('database.connections.mongodb.database', 'framedev_logs');
        $mongoDsnSet = $this->configString('database.connections.mongodb.dsn', '') !== '';

        $redisClient = $this->configString('database.redis.client', 'phpredis');
        $redisHost = $this->configString('database.redis.default.host', '127.0.0.1');
        $redisPort = $this->configString('database.redis.default.port', '6379');

        $queueDriver = $this->configString('queue.default', 'sync');
        $sessionDriver = $this->configString('session.driver', 'file');
        $cacheDriver = $this->configString('cache.default', 'file');

        $fsDisk = $this->configString('filesystems.default', 'local');
        $s3Bucket = $this->configString('filesystems.disks.s3.bucket', '-');
        $s3Endpoint = $this->configString('filesystems.disks.s3.endpoint', '-');
        $s3Region = $this->configString('filesystems.disks.s3.region', '-');
        $s3PathStyle = (bool) config('filesystems.disks.s3.use_path_style_endpoint', false);
        $s3KeySet = $this->configString('filesystems.disks.s3.key', '') !== ''
            && $this->configString('filesystems.disks.s3.secret', '') !== '';

        $mailMailer = $this->configString('mail.default', 'log');
        $mailHost = $this->configString('mail.mailers.smtp.host', '-');
        $mailPort = $this->configString('mail.mailers.smtp.port', '-');
        $mailFrom = $this->configString('mail.from.address', '-');

        $broadcastDriver = $this->configString('broadcasting.default', 'null');
        $reverbHost = $this->configString('reverb.apps.apps.0.options.host', '-');
        $reverbPort = $this->configString('reverb.apps.apps.0.options.port', '8080');
        $reverbScheme = $this->configString('reverb.apps.apps.0.options.scheme', 'http');

        $appSection = [
            ['key' => 'APP_NAME', 'label' => 'Aplicación', 'value' => $appName, 'status' => 'info'],
            ['key' => 'APP_ENV / DEBUG', 'label' => 'Entorno / Debug', 'value' => strtoupper($appEnv).' / '.($appDebug ? 'ON' : 'OFF'), 'status' => ($appEnv === 'production' && $appDebug) ? 'warning' : 'success'],
            ['key' => 'APP_URL', 'label' => 'URL Base', 'value' => $appUrl, 'status' => $appUrl !== '-' ? 'info' : 'warning'],
            ['key' => 'APP_KEY', 'label' => 'Llave de Cifrado', 'value' => $appKeySet ? 'Configurada' : 'Faltante', 'status' => $appKeySet ? 'success' : 'destructive'],
            ['key' => 'RUNTIME', 'label' => 'PHP / Laravel', 'value' => 'PHP '.PHP_VERSION.' · Laravel '.app()->version(), 'status' => 'info'],
            ['key' => 'AUTH_MODE', 'label' => 'Modo Autenticación', 'value' => $ssoMode === 'remote' ? 'SSO Remoto ('.($ssoBaseUrl !== '' ? $ssoBaseUrl : 'sin URL').')' : 'Local', 'status' => 'info'],
        ];

        $dataSection = [
            ['key' => 'DB_CONNECTION', 'label' => 'Motor SQL', 'value' => "{$dbConn} · {$dbHost}:{$dbPort} / {$dbName}", 'status' => $sqlConnected ? 'success' : 'destructive'],
            ['key' => 'MONGODB', 'label' => 'MongoDB Auditoría', 'value' => ($mongoDsnSet ? 'DSN configurado · ' : "{$mongoHost}:{$mongoPort} · ").$mongoDb, 'status' => $mongoConnected ? 'success' : 'destructive'],
            ['key' => 'REDIS', 'label' => 'Redis', 'value' => "{$redisClient} · {$redisHost}:{$redisPort}", 'status' => $redisConnected ? 'success' : 'destructive'],
            ['key' => 'DRIVERS', 'label' => 'Queue / Session / Cache', 'value' => "{$queueDriver} / {$sessionDriver} / {$cacheDriver}", 'status' => 'info'],
        ];

        $infraSection = [
            ['key' => 'FILESYSTEM_DISK', 'label' => 'Almacenamiento / MinIO', 'value' => "{$fsDisk} · Bucket: {$s3Bucket} ({$s3Region})", 'status' => $s3KeySet ? 'success' : 'warning'],
            ['key' => 'AWS_ENDPOINT', 'label' => 'Endpoint MinIO (S3)', 'value' => $s3Endpoint.($s3PathStyle ? ' · Path-Style' : ''), 'status' => $s3Endpoint !== '-' ? 'info' : 'warning'],
            ['key' => 'MAIL_MAILER', 'label' => 'Correo SMTP', 'value' => "{$mailMailer} · {$mailHost}:{$mailPort} ({$mailFrom})", 'status' => $mailHost !== '-' ? 'info' : 'warning'],
            ['key' => 'REVERB / WS', 'label' => 'Broadcasting / Reverb', 'value' => "{$broadcastDriver} · {$reverbScheme}://{$reverbHost}:{$reverbPort}", 'status' => $broadcastDriver === 'reverb' ? 'success' : 'info'],
        ];

        return [
            'Aplicación y Runtime' => $appSection,
            'Datos, Caché y Colas' => $dataSection,
            'Almacenamiento, Correo y WebSockets' => $infraSection,
        ];
    }

    /**
     * Obtiene los parámetros configurables del framework agrupados por categoría,
     * protegiendo valores sensibles.
     *
     * @return array<string, list<array{clave: string, label: string, valor: string, tipo: string}>>
     */
    private function getFrameworkConfiguration(): array
    {
        $rows = ConfiguracionSistema::orderBy('categoria')->orderBy('id')->get();
        $grouped = [];

        foreach ($rows as $row) {
            /** @var ConfiguracionSistema $row */
            $categoria = $row->categoria ?? 'General';
            $claveLower = strtolower($row->clave);

            $isSensitive = str_contains($claveLower, 'password')
                && ! str_contains($claveLower, 'security_password_')
                || str_contains($claveLower, 'secret')
                || str_contains($claveLower, 'token');

            if ($isSensitive) {
                $displayVal = ($row->valor !== null && $row->valor !== '') ? 'Configurada' : 'Sin definir';
            } elseif ($row->tipo_dato === 'boolean') {
                $boolVal = $row->valor === 'true' || $row->valor === '1';
                $displayVal = $boolVal ? 'Activo' : 'Inactivo';
            } elseif ($row->tipo_dato === 'array') {
                $decoded = json_decode((string) $row->valor, true);
                $displayVal = is_array($decoded) ? implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $decoded)) : '-';
            } else {
                $displayVal = ($row->valor !== null && $row->valor !== '') ? $row->valor : '-';
            }

            $grouped[$categoria][] = [
                'clave' => $row->clave,
                'label' => $row->descripcion ?: $row->clave,
                'valor' => $displayVal,
                'tipo' => $row->tipo_dato,
            ];
        }

        return $grouped;
    }

    /**
     * Verifica extensiones PHP y permisos de directorios requeridos en el README.md.
     *
     * @return array{
     *     extensions: list<array{name: string, loaded: bool}>,
     *     extensions_ok: int,
     *     extensions_total: int,
     *     paths: list<array{label: string, path: string, writable: bool}>
     * }
     */
    private function getServerRequirements(): array
    {
        $requiredExtensions = [
            'pdo_mysql',
            'mongodb',
            'redis',
            'pdo_sqlite',
            'soap',
            'mbstring',
            'xml',
            'curl',
            'zip',
            'bcmath',
            'intl',
            'gd',
        ];

        $extensions = [];
        $loadedCount = 0;

        foreach ($requiredExtensions as $ext) {
            $loaded = extension_loaded($ext);
            if ($loaded) {
                $loadedCount++;
            }
            $extensions[] = [
                'name' => $ext,
                'loaded' => $loaded,
            ];
        }

        $paths = [
            ['label' => 'storage/', 'path' => storage_path(), 'writable' => is_writable(storage_path())],
            ['label' => 'bootstrap/cache/', 'path' => base_path('bootstrap/cache'), 'writable' => is_writable(base_path('bootstrap/cache'))],
        ];

        return [
            'extensions' => $extensions,
            'extensions_ok' => $loadedCount,
            'extensions_total' => count($requiredExtensions),
            'paths' => $paths,
        ];
    }

    /**
     * Construye el resumen visual de estado de servicios críticos.
     *
     * @param array{connected: bool, audit_total: int, errors_total: int} $mongoData
     * @return list<array{name: string, ok: bool, detail: string}>
     */
    private function buildServicesHealth(bool $sqlConnected, array $mongoData, bool $redisConnected): array
    {
        $s3Configured = $this->configString('filesystems.disks.s3.endpoint', '') !== ''
            && $this->configString('filesystems.disks.s3.bucket', '') !== '';
        $maintenanceMode = (bool) ConfiguracionSistema::getValor('system_maintenance_mode', false);

        return [
            [
                'name' => 'MariaDB',
                'ok' => $sqlConnected,
                'detail' => $sqlConnected ? 'Conectado' : 'Error',
            ],
            [
                'name' => 'MongoDB',
                'ok' => $mongoData['connected'],
                'detail' => $mongoData['connected'] ? 'Conectado' : 'Sin conexión',
            ],
            [
                'name' => 'Redis',
                'ok' => $redisConnected,
                'detail' => $redisConnected ? 'Operativo' : 'Sin conexión',
            ],
            [
                'name' => 'MinIO / S3',
                'ok' => $s3Configured,
                'detail' => $s3Configured ? 'Configurado' : 'Pendiente',
            ],
            [
                'name' => 'Mantenimiento',
                'ok' => ! $maintenanceMode,
                'detail' => $maintenanceMode ? 'Activo' : 'Normal',
            ],
        ];
    }

    /**
     * Lee un valor de configuración como string seguro para PHPStan nivel 9.
     */
    private function configString(string $key, string $default = ''): string
    {
        $val = config($key);

        if (is_string($val)) {
            return $val;
        }

        if (is_int($val) || is_float($val)) {
            return (string) $val;
        }

        return $default;
    }
}
