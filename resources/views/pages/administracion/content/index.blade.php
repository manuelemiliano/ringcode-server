@php
    $kpis = $dashboard['kpis'] ?? [];
    $lastLogin = $dashboard['lastLogin'] ?? ['system' => null, 'currentUser' => null];
    $auditChart = $dashboard['auditChart'] ?? ['connected' => false, 'labels' => [], 'series' => [], 'recent' => []];
    $catalogs = $dashboard['catalogs'] ?? [];
    $legalDocuments = $dashboard['legalDocuments'] ?? [];
    $servicesHealth = $dashboard['servicesHealth'] ?? [];
    $readmeParams = $dashboard['readmeParams'] ?? [];
    $frameworkConfig = $dashboard['frameworkConfig'] ?? [];
    $serverRequirements = $dashboard['serverRequirements'] ?? ['extensions' => [], 'extensions_ok' => 0, 'extensions_total' => 0, 'paths' => []];
    $configAudit = $dashboard['configAudit'] ?? ['available' => false, 'error' => null, 'context' => [], 'summary' => [], 'sections' => []];
    $configAuditSummary = $configAudit['summary'] ?? ['total' => 0, 'ok' => 0, 'warning' => 0, 'error' => 0, 'status' => 'warning'];
    $configAuditContext = $configAudit['context'] ?? [];
    $configAuditSections = $configAudit['sections'] ?? [];

    $usersTotal = (int) ($kpis['users_total'] ?? 0);
    $usersActive = (int) ($kpis['users_active'] ?? 0);
    $usersActivePct = $usersTotal > 0 ? (int) round(($usersActive / $usersTotal) * 100) : 0;
    $users2faPct = $usersTotal > 0 ? (int) round((((int) ($kpis['users_2fa'] ?? 0)) / $usersTotal) * 100) : 0;

    $extTotal = max(1, (int) ($serverRequirements['extensions_total'] ?? 1));
    $extOk = (int) ($serverRequirements['extensions_ok'] ?? 0);
    $extPct = (int) round(($extOk / $extTotal) * 100);
@endphp

@push('custom_css')
    <style>
        .channel-stats-bg {
            background-image: url('{{ asset('assets/media/images/2600x1600/bg-3.png') }}');
        }
        .dark .channel-stats-bg {
            background-image: url('{{ asset('assets/media/images/2600x1600/bg-3-dark.png') }}');
        }
        .admin-dashboard {
            overflow-x: clip;
        }
        .admin-dashboard .kt-card > .kt-card-header {
            height: auto !important;
            min-height: 3.75rem;
            padding-top: 0.875rem !important;
            padding-bottom: 0.875rem !important;
            row-gap: 0.625rem;
            column-gap: 0.75rem;
            flex-wrap: wrap;
        }
        .admin-dashboard .kt-card > .kt-card-footer {
            height: auto !important;
            min-height: 3.25rem;
            padding-top: 0.75rem !important;
            padding-bottom: 0.75rem !important;
        }
        .admin-config-scroll {
            max-height: 380px;
            overflow-y: auto;
        }
        .admin-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .admin-break-word {
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        .admin-audit-chart {
            min-height: 240px;
        }
        .admin-config-val {
            max-width: 160px;
        }
        .admin-audit-url {
            max-width: 260px;
        }
        .admin-readme-row {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 0.25rem 0.75rem;
            padding: 0.625rem 0.875rem;
            align-items: start;
        }
        .admin-readme-key {
            grid-column: 1 / 2;
        }
        .admin-readme-status {
            grid-column: 2 / 3;
            grid-row: 1 / 2;
            justify-self: end;
        }
        .admin-readme-label {
            grid-column: 1 / -1;
        }
        .admin-readme-val {
            grid-column: 1 / -1;
        }
        @media (min-width: 768px) {
            .admin-readme-row {
                grid-template-columns: 170px minmax(110px, 0.85fr) minmax(0, 1.35fr) 76px;
                gap: 0.5rem 0.75rem;
                padding: 0.55rem 0.875rem;
                align-items: center;
            }
            .admin-readme-key {
                grid-column: 1 / 2;
            }
            .admin-readme-label {
                grid-column: 2 / 3;
            }
            .admin-readme-val {
                grid-column: 3 / 4;
            }
            .admin-readme-status {
                grid-column: 4 / 5;
                grid-row: auto;
                justify-self: end;
            }
        }
        @media (max-width: 767.98px) {
            .admin-config-val {
                max-width: 48%;
            }
            .admin-audit-url {
                max-width: 100%;
                white-space: normal;
                word-break: break-all;
            }
            .admin-dashboard .kt-card > .kt-card-header {
                padding-top: 1rem !important;
                padding-bottom: 1rem !important;
            }
        }
    </style>
@endpush

<div class="admin-dashboard">
<!-- Header Container -->
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center lg:items-end justify-between gap-4 pb-6 lg:pb-7.5">
        <div class="flex flex-col justify-center gap-2 min-w-0">
            <h1 class="text-xl font-medium leading-none text-mono">
                Dashboard de Administración
            </h1>
            <div class="flex items-center flex-wrap gap-2 text-xs sm:text-sm font-normal text-secondary-foreground">
                <span>{{ config('app.name') }}</span>
                <span class="text-muted-foreground">·</span>
                <span class="kt-badge kt-badge-sm kt-badge-outline {{ config('app.env') === 'production' ? 'kt-badge-success' : 'kt-badge-warning' }}">
                    {{ strtoupper((string) config('app.env')) }}
                </span>
                <span class="text-muted-foreground">·</span>
                <span>PHP {{ PHP_VERSION }} / Laravel {{ app()->version() }}</span>
            </div>
        </div>
        <div class="flex items-center flex-wrap gap-2 sm:gap-2.5 w-full sm:w-auto">
            @can('audit.search')
                <a class="kt-btn kt-btn-sm sm:kt-btn-md kt-btn-outline" href="{{ route('admin.auditoria.index') }}">
                    <i class="ki-filled ki-document text-base"></i>
                    Auditoría
                </a>
            @endcan
            @can('system.config')
                <a class="kt-btn kt-btn-sm sm:kt-btn-md kt-btn-outline" href="{{ route('admin.config.index') }}">
                    <i class="ki-filled ki-setting-2 text-base"></i>
                    Configuración
                </a>
            @endcan
            @can('edicion.perfil')
                <a class="kt-btn kt-btn-sm sm:kt-btn-md kt-btn-primary" href="{{ route('profile.edit') }}">
                    <i class="ki-filled ki-user text-base"></i>
                    Mi Perfil
                </a>
            @endcan
        </div>
    </div>
</div>
<!-- End Header Container -->

<!-- Main Content Container -->
<div class="kt-container-fixed pb-10">
    <div class="grid gap-5 lg:gap-7.5">

        <!-- FILA 1: 4 KPIs (Usuarios, Roles, Permisos, Auditoría Mongo) + Hero Último Logueo & Salud -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
            <div class="lg:col-span-1 min-w-0">
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-2 gap-3.5 sm:gap-5 lg:gap-7.5 h-full items-stretch">
                    <!-- KPI 1: Usuarios -->
                    <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                        <div class="flex items-center justify-between mt-4 px-4 sm:px-5">
                            <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-users text-lg sm:text-xl"></i>
                            </span>
                            @can('users.view')
                                <a href="{{ route('admin.users.index') }}" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost" title="Ver Usuarios">
                                    <i class="ki-filled ki-arrow-up-right text-sm"></i>
                                </a>
                            @endcan
                        </div>
                        <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5">
                            <span class="text-2xl sm:text-3xl font-semibold text-mono">
                                {{ number_format($usersTotal) }}
                            </span>
                            <span class="text-xs sm:text-sm font-normal text-secondary-foreground">
                                Usuarios ({{ number_format($usersActive) }} activos)
                            </span>
                        </div>
                    </div>

                    <!-- KPI 2: Roles -->
                    <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                        <div class="flex items-center justify-between mt-4 px-4 sm:px-5">
                            <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-green-50 dark:bg-green-950/30 text-green-600">
                                <i class="ki-filled ki-shield-tick text-lg sm:text-xl"></i>
                            </span>
                            @can('roles.view')
                                <a href="{{ route('admin.roles.index') }}" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost" title="Ver Roles">
                                    <i class="ki-filled ki-arrow-up-right text-sm"></i>
                                </a>
                            @endcan
                        </div>
                        <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5">
                            <span class="text-2xl sm:text-3xl font-semibold text-mono">
                                {{ number_format((int) ($kpis['roles_total'] ?? 0)) }}
                            </span>
                            <span class="text-xs sm:text-sm font-normal text-secondary-foreground">
                                Roles configurados
                            </span>
                        </div>
                    </div>

                    <!-- KPI 3: Permisos -->
                    <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                        <div class="flex items-center justify-between mt-4 px-4 sm:px-5">
                            <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-yellow-50 dark:bg-yellow-950/30 text-yellow-600">
                                <i class="ki-filled ki-key-square text-lg sm:text-xl"></i>
                            </span>
                            @can('permissions.view')
                                <a href="{{ route('admin.permissions.index') }}" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost" title="Ver Permisos">
                                    <i class="ki-filled ki-arrow-up-right text-sm"></i>
                                </a>
                            @endcan
                        </div>
                        <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5">
                            <span class="text-2xl sm:text-3xl font-semibold text-mono">
                                {{ number_format((int) ($kpis['permissions_total'] ?? 0)) }}
                            </span>
                            <span class="text-xs sm:text-sm font-normal text-secondary-foreground">
                                Permisos del sistema
                            </span>
                        </div>
                    </div>

                    <!-- KPI 4: Documentos en MongoDB (Auditoría) -->
                    <div class="kt-card flex-col justify-between gap-4 sm:gap-6 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                        <div class="flex items-center justify-between mt-4 px-4 sm:px-5">
                            <span class="inline-flex items-center justify-center size-9 sm:size-10 rounded-lg bg-violet-50 dark:bg-violet-950/30 text-violet-600">
                                <i class="ki-filled ki-data text-lg sm:text-xl"></i>
                            </span>
                            @can('audit.search')
                                <a href="{{ route('admin.auditoria.index') }}" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost" title="Ver Auditoría">
                                    <i class="ki-filled ki-arrow-up-right text-sm"></i>
                                </a>
                            @endcan
                        </div>
                        <div class="flex flex-col gap-1 pb-4 px-4 sm:px-5">
                            <span class="text-2xl sm:text-3xl font-semibold text-mono">
                                {{ number_format((int) ($kpis['audit_total'] ?? 0)) }}
                            </span>
                            <span class="text-xs sm:text-sm font-normal text-secondary-foreground">
                                Docs. Auditoría MongoDB
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hero Card: Último Logueo, Sesiones Activas y Salud de Servicios -->
            <div class="lg:col-span-2 min-w-0">
                <div class="kt-card h-full bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                    <div class="kt-card-content p-5 sm:p-7.5 lg:p-10 flex flex-col justify-between gap-5 sm:gap-6">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between flex-wrap gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="inline-flex items-center justify-center size-10 rounded-full bg-primary/10 text-primary shrink-0">
                                        <i class="ki-filled ki-entrance-left text-xl"></i>
                                    </span>
                                    <div class="flex flex-col min-w-0">
                                        <span class="text-xs uppercase font-semibold text-secondary-foreground">
                                            Control de Acceso y Sesiones
                                        </span>
                                        <h2 class="text-lg sm:text-xl font-semibold text-mono">
                                            Último logueo registrado
                                        </h2>
                                    </div>
                                </div>
                                <span class="kt-badge kt-badge-outline kt-badge-primary shrink-0">
                                    <span class="kt-badge-dot"></span>
                                    {{ number_format((int) ($kpis['active_sessions'] ?? 0)) }} sesión(es) activa(s)
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <!-- Último logueo global -->
                                <div class="rounded-lg bg-accent/50 p-4 border border-border flex flex-col gap-1.5 min-w-0">
                                    <span class="text-xs font-medium text-secondary-foreground flex items-center gap-1.5">
                                        <i class="ki-filled ki-calendar-tick text-primary shrink-0"></i>
                                        Último acceso del sistema
                                    </span>
                                    @if(!empty($lastLogin['system']))
                                        <span class="text-base sm:text-lg font-semibold text-mono">
                                            {{ $lastLogin['system']['fecha'] }}
                                        </span>
                                        <span class="text-xs text-secondary-foreground admin-break-word">
                                            Usuario: <strong class="text-foreground">{{ $lastLogin['system']['usuario'] }}</strong>
                                            ({{ $lastLogin['system']['nombre'] }})
                                        </span>
                                        <span class="text-xs text-muted-foreground admin-break-word">
                                            IP: {{ $lastLogin['system']['ip'] }} · {{ $lastLogin['system']['human'] }}
                                        </span>
                                    @else
                                        <span class="text-sm text-muted-foreground">Sin registros de acceso todavía</span>
                                    @endif
                                </div>

                                <!-- Último logueo del usuario actual -->
                                <div class="rounded-lg bg-accent/50 p-4 border border-border flex flex-col gap-1.5 min-w-0">
                                    <span class="text-xs font-medium text-secondary-foreground flex items-center gap-1.5">
                                        <i class="ki-filled ki-profile-circle text-green-600 shrink-0"></i>
                                        <span class="truncate">Tu última sesión ({{ auth()->user()->usuario ?? 'Actual' }})</span>
                                    </span>
                                    @if(!empty($lastLogin['currentUser']))
                                        <span class="text-base sm:text-lg font-semibold text-mono">
                                            {{ $lastLogin['currentUser']['fecha'] }}
                                        </span>
                                        <span class="text-xs text-secondary-foreground">
                                            IP: <strong class="text-foreground">{{ $lastLogin['currentUser']['ip'] }}</strong>
                                        </span>
                                        <span class="text-xs text-muted-foreground">
                                            {{ $lastLogin['currentUser']['human'] }}
                                        </span>
                                    @else
                                        <span class="text-sm text-muted-foreground">Sesión activa actual</span>
                                    @endif
                                </div>
                            </div>

                            <!-- Estado en vivo de los servicios del framework -->
                            <div class="flex items-center flex-wrap gap-2 pt-1">
                                @foreach($servicesHealth as $svc)
                                    <span class="kt-badge kt-badge-sm kt-badge-outline {{ $svc['ok'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                                        <span class="kt-badge-dot"></span>
                                        {{ $svc['name'] }}: {{ $svc['detail'] }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="kt-card-footer justify-center flex-wrap gap-3 sm:gap-6 px-5">
                        @can('sessions.manage')
                            <a class="kt-link kt-link-underlined kt-link-dashed text-xs sm:text-sm" href="{{ route('admin.sessions.index') }}">
                                Gestionar Sesiones Activas
                            </a>
                        @endcan
                        @can('audit.view')
                            <a class="kt-link kt-link-underlined kt-link-dashed text-xs sm:text-sm" href="{{ route('admin.logs.index') }}">
                                Ver Registro de Accesos
                            </a>
                        @endcan
                        @can('system.errors')
                            <a class="kt-link kt-link-underlined kt-link-dashed text-xs sm:text-sm" href="{{ route('admin.errors.index') }}">
                                Monitor de Errores ({{ number_format((int) ($kpis['system_errors_total'] ?? 0)) }})
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
        <!-- FIN FILA 1 -->

        <!-- FILA 2: Highlights de Seguridad/Módulos + Gráfica de Actividad de Auditoría MongoDB -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
            <!-- Highlights Card -->
            <div class="lg:col-span-1 min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Resumen Operativo
                        </h3>
                        <span class="kt-badge kt-badge-sm kt-badge-outline {{ $auditChart['connected'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                            {{ $auditChart['connected'] ? 'MongoDB OK' : 'MongoDB Off' }}
                        </span>
                    </div>
                    <div class="kt-card-content flex flex-col gap-4 p-5 lg:p-7.5 lg:pt-4">
                        <div class="flex flex-col gap-0.5">
                            <span class="text-sm font-normal text-secondary-foreground">
                                Documentos en MongoDB (Auditoría + Errores)
                            </span>
                            <div class="flex items-center flex-wrap gap-2.5">
                                <span class="text-2xl sm:text-3xl font-semibold text-mono">
                                    {{ number_format((int) ($kpis['audit_total'] ?? 0) + (int) ($kpis['system_errors_total'] ?? 0)) }}
                                </span>
                                <span class="kt-badge kt-badge-outline kt-badge-success kt-badge-sm">
                                    +{{ number_format((int) ($kpis['audit_today'] ?? 0)) }} hoy
                                </span>
                            </div>
                        </div>

                        <!-- Barra segmentada proporcional (suma normalizada a 100%) -->
                        @php
                            $segA = max(5, $usersActivePct);
                            $segB = max(5, $extPct);
                            $segC = max(5, $users2faPct);
                            $segSum = $segA + $segB + $segC;
                        @endphp
                        <div class="flex items-center gap-1 mb-1 w-full overflow-hidden">
                            <div class="bg-green-500 h-2 rounded-xs" style="width: {{ round(($segA / $segSum) * 100, 2) }}%" title="Usuarios activos: {{ $usersActivePct }}%"></div>
                            <div class="bg-violet-500 h-2 rounded-xs" style="width: {{ round(($segB / $segSum) * 100, 2) }}%" title="Extensiones PHP: {{ $extPct }}%"></div>
                            <div class="bg-yellow-500 h-2 rounded-xs" style="width: {{ round(($segC / $segSum) * 100, 2) }}%" title="Cobertura 2FA: {{ $users2faPct }}%"></div>
                        </div>

                        <div class="flex items-center flex-wrap gap-3 text-xs text-secondary-foreground">
                            <div class="flex items-center gap-1.5">
                                <span class="rounded-full size-2 bg-green-500"></span>
                                <span>Usuarios activos ({{ $usersActivePct }}%)</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="rounded-full size-2 bg-violet-500"></span>
                                <span>PHP Ext. ({{ $extOk }}/{{ $extTotal }})</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="rounded-full size-2 bg-yellow-500"></span>
                                <span>2FA ({{ $users2faPct }}%)</span>
                            </div>
                        </div>

                        <div class="border-b border-input"></div>

                        <div class="grid gap-3">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-category text-base text-muted-foreground"></i>
                                    <span class="text-sm font-normal text-mono">Catálogos (Padres / Total)</span>
                                </div>
                                <span class="text-sm font-medium text-foreground">
                                    {{ number_format((int) ($kpis['catalogs_root_total'] ?? 0)) }} / {{ number_format((int) ($kpis['catalogs_items_total'] ?? 0)) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-file-added text-base text-muted-foreground"></i>
                                    <span class="text-sm font-normal text-mono">Documentos Legales</span>
                                </div>
                                <span class="text-sm font-medium text-foreground">
                                    {{ number_format((int) ($kpis['legal_total'] ?? 0)) }}
                                    <span class="text-xs text-muted-foreground">({{ number_format((int) ($kpis['legal_published'] ?? 0)) }} pub.)</span>
                                </span>
                            </div>

                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-information-2 text-base text-muted-foreground"></i>
                                    <span class="text-sm font-normal text-mono">Errores del Sistema (Mongo)</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-medium text-foreground">
                                        {{ number_format((int) ($kpis['system_errors_total'] ?? 0)) }}
                                    </span>
                                    @if((int) ($kpis['system_errors_24h'] ?? 0) > 0)
                                        <span class="kt-badge kt-badge-xs kt-badge-outline kt-badge-destructive">
                                            {{ (int) $kpis['system_errors_24h'] }} / 24h
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-lock-2 text-base text-muted-foreground"></i>
                                    <span class="text-sm font-normal text-mono">Cambio de contraseña pendiente</span>
                                </div>
                                <span class="kt-badge kt-badge-sm kt-badge-outline {{ (int) ($kpis['users_must_change_password'] ?? 0) > 0 ? 'kt-badge-warning' : 'kt-badge-success' }}">
                                    {{ number_format((int) ($kpis['users_must_change_password'] ?? 0)) }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-shield-cross text-base text-muted-foreground"></i>
                                    <span class="text-sm font-normal text-mono">Accesos fallidos (24h)</span>
                                </div>
                                <span class="kt-badge kt-badge-sm kt-badge-outline {{ (int) ($kpis['failed_logins_24h'] ?? 0) > 0 ? 'kt-badge-destructive' : 'kt-badge-success' }}">
                                    {{ number_format((int) ($kpis['failed_logins_24h'] ?? 0)) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Gráfica de Auditoría MongoDB (últimos 7 días) -->
            <div class="lg:col-span-2 min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header flex-wrap gap-2">
                        <div class="flex flex-col min-w-0">
                            <h3 class="kt-card-title">
                                Actividad de Auditoría (MongoDB)
                            </h3>
                            <span class="text-xs text-secondary-foreground">
                                Registros en la colección <code>audit_logs</code> durante los últimos 7 días
                            </span>
                        </div>
                        <div class="flex items-center flex-wrap gap-2">
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">
                                Últimos 7 días: {{ number_format((int) ($kpis['audit_last_7_days'] ?? 0)) }}
                            </span>
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">
                                Total colección: {{ number_format((int) ($kpis['audit_total'] ?? 0)) }}
                            </span>
                        </div>
                    </div>
                    <div class="kt-card-content flex flex-col justify-between grow px-3 sm:px-4 py-3">
                        <div id="audit_activity_chart" class="w-full admin-audit-chart"></div>
                    </div>
                </div>
            </div>
        </div>
        <!-- FIN FILA 2 -->

        <!-- FILA 3: Documentos Legales + Relación de Catálogos -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
            <!-- Documentos Legales -->
            <div class="lg:col-span-1 min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Documentos Legales
                        </h3>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">
                            {{ number_format((int) ($kpis['legal_total'] ?? 0)) }} total
                        </span>
                    </div>
                    <div class="kt-card-content lg:p-7.5 lg:pt-5 p-5 flex flex-col gap-5">
                        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-2 gap-3 rounded-lg bg-accent/50 p-4">
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Publicados</span>
                                <span class="text-lg font-semibold text-mono">{{ number_format((int) ($kpis['legal_published'] ?? 0)) }}</span>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Obligatorios</span>
                                <span class="text-lg font-semibold text-mono">{{ number_format((int) ($kpis['legal_mandatory'] ?? 0)) }}</span>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Borradores</span>
                                <span class="text-lg font-semibold text-mono">{{ number_format((int) ($kpis['legal_drafts'] ?? 0)) }}</span>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-xs text-secondary-foreground">Aceptaciones</span>
                                <span class="text-lg font-semibold text-mono">{{ number_format((int) ($kpis['legal_acceptances'] ?? 0)) }}</span>
                            </div>
                        </div>

                        @if(count($legalDocuments) > 0)
                            <div class="flex flex-col gap-3">
                                @foreach($legalDocuments as $doc)
                                    <div class="flex items-center justify-between flex-wrap gap-2 @if(!$loop->last) pb-2.5 border-b border-border @endif">
                                        <div class="flex flex-col min-w-0 flex-1">
                                            <span class="text-sm font-medium text-mono truncate" title="{{ $doc['nombre'] }}">
                                                {{ $doc['nombre'] }}
                                            </span>
                                            <span class="text-xs text-secondary-foreground">
                                                {{ $doc['tipo'] }} ·
                                                @if($doc['version_publicada'])
                                                    v{{ $doc['version_publicada'] }}
                                                @elseif($doc['ultima_version'])
                                                    v{{ $doc['ultima_version'] }} (borrador)
                                                @else
                                                    Sin versión
                                                @endif
                                                · {{ $doc['roles_count'] }} rol(es)
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            @if($doc['obligatorio'])
                                                <span class="kt-badge kt-badge-xs kt-badge-outline kt-badge-warning">Obligatorio</span>
                                            @endif
                                            <span class="kt-badge kt-badge-xs kt-badge-outline {{ $doc['version_publicada'] ? 'kt-badge-success' : 'kt-badge-secondary' }}">
                                                {{ $doc['estatus'] }}
                                            </span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="flex flex-col items-center justify-center text-center py-5 gap-2 text-secondary-foreground">
                                <i class="ki-filled ki-document text-3xl text-muted-foreground"></i>
                                <span class="text-sm font-medium text-foreground">Sin documentos legales registrados</span>
                                <span class="text-xs">Crea avisos de privacidad o términos de uso desde el módulo legal.</span>
                            </div>
                        @endif
                    </div>
                    @can('legal.view')
                        <div class="kt-card-footer justify-center">
                            <a class="kt-link kt-link-underlined kt-link-dashed" href="{{ route('admin.legal.index') }}">
                                Ir a Documentos Legales
                            </a>
                        </div>
                    @endcan
                </div>
            </div>

            <!-- Relación de Catálogos -->
            <div class="lg:col-span-2 min-w-0">
                <div class="kt-card kt-card-grid h-full min-w-full">
                    <div class="kt-card-header flex-wrap gap-2">
                        <div class="flex flex-col min-w-0">
                            <h3 class="kt-card-title">
                                Relación de Catálogos
                            </h3>
                            <span class="text-xs text-secondary-foreground">
                                {{ number_format((int) ($kpis['catalogs_root_total'] ?? 0)) }} catálogos raíz · {{ number_format((int) ($kpis['catalogs_items_total'] ?? 0)) }} registros totales ({{ number_format((int) ($kpis['catalogs_active_total'] ?? 0)) }} activos)
                            </span>
                        </div>
                        @can('catalogos.view')
                            <a class="kt-btn kt-btn-sm kt-btn-outline shrink-0" href="{{ route('admin.catalogos.index') }}">
                                Administrar Catálogos
                            </a>
                        @endcan
                    </div>
                    <div class="kt-card-table" data-adaptive-table="true">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table kt-table-border">
                                <thead>
                                    <tr>
                                        <th class="min-w-[180px]" data-adaptive-mobile="subtitulo" data-adaptive-title="Clave">Clave</th>
                                        <th class="min-w-[200px]" data-adaptive-mobile="principal" data-adaptive-title="Etiqueta">Etiqueta</th>
                                        <th class="w-[120px] text-center" data-adaptive-mobile="detalle" data-adaptive-title="Elementos">Elementos</th>
                                        <th class="w-[100px] text-center" data-adaptive-mobile="acciones" data-adaptive-title="Estatus">Estatus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($catalogs as $cat)
                                        <tr>
                                            <td>
                                                <code class="text-xs font-semibold text-primary bg-primary/10 px-2 py-0.5 rounded">
                                                    {{ $cat['catalogo'] }}
                                                </code>
                                            </td>
                                            <td class="text-sm font-medium text-mono">
                                                {{ $cat['etiqueta'] }}
                                            </td>
                                            <td class="text-center">
                                                <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">
                                                    {{ number_format((int) $cat['hijos_count']) }}
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="kt-badge kt-badge-sm kt-badge-outline {{ $cat['activo'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                                                    {{ $cat['activo'] ? 'Activo' : 'Inactivo' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-sm text-muted-foreground py-5">
                                                No hay catálogos registrados.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- FIN FILA 3 -->

        <!-- FILA 4: Parámetros requeridos por README.md + Configuración del Framework y Requisitos del Servidor -->
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-5 lg:gap-7.5 items-stretch">
            <!-- Parámetros README.md -->
            <div class="lg:col-span-3 min-w-0">
                <div class="kt-card h-full">
                    <div class="kt-card-header flex-wrap gap-2">
                        <div class="flex flex-col min-w-0">
                            <h3 class="kt-card-title">
                                Parámetros del Framework (README.md)
                            </h3>
                            <span class="text-xs text-secondary-foreground">
                                Variables de entorno e infraestructura requeridas (credenciales ocultas por seguridad)
                            </span>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info shrink-0">
                            .env / config
                        </span>
                    </div>
                    <div class="kt-card-content p-4 sm:p-5 lg:p-7.5 flex flex-col gap-5">
                        @foreach($readmeParams as $groupTitle => $items)
                            <div class="flex flex-col gap-2 min-w-0">
                                <span class="text-xs font-semibold uppercase text-secondary-foreground">
                                    {{ $groupTitle }}
                                </span>
                                <div class="border border-border rounded-lg overflow-hidden divide-y divide-border">
                                    @foreach($items as $param)
                                        @php
                                            $badgeStyle = match ($param['status']) {
                                                'success' => 'kt-badge-success',
                                                'warning' => 'kt-badge-warning',
                                                'destructive' => 'kt-badge-destructive',
                                                default => 'kt-badge-info',
                                            };
                                            $statusText = match ($param['status']) {
                                                'success' => 'OK',
                                                'warning' => 'Revisar',
                                                'destructive' => 'Error',
                                                default => 'Info',
                                            };
                                        @endphp
                                        <div class="admin-readme-row">
                                            <span class="admin-readme-key admin-mono text-xs font-semibold text-foreground admin-break-word">
                                                {{ $param['key'] }}
                                            </span>
                                            <span class="admin-readme-label text-xs text-secondary-foreground">
                                                {{ $param['label'] }}
                                            </span>
                                            <span class="admin-readme-val text-xs text-mono admin-break-word">
                                                {{ $param['value'] }}
                                            </span>
                                            <span class="admin-readme-status">
                                                <span class="kt-badge kt-badge-xs kt-badge-outline {{ $badgeStyle }}">
                                                    {{ $statusText }}
                                                </span>
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Configuración Interna del Framework + Extensiones PHP / Permisos -->
            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-1 gap-5 lg:gap-7.5 min-w-0">
                <!-- Configuración del Sistema (BD) -->
                <div class="kt-card min-w-0">
                    <div class="kt-card-header flex-wrap gap-2">
                        <div class="flex flex-col">
                            <h3 class="kt-card-title">
                                Configuración del Sistema
                            </h3>
                            <span class="text-xs text-secondary-foreground">
                                Parámetros activos en <code>configuracion_sistema</code>
                            </span>
                        </div>
                        @can('system.config')
                            <a class="kt-btn kt-btn-sm kt-btn-outline" href="{{ route('admin.config.index') }}">
                                Editar
                            </a>
                        @endcan
                    </div>
                    <div class="kt-card-content p-5 flex flex-col gap-4 admin-config-scroll">
                        @forelse($frameworkConfig as $category => $settings)
                            <div class="flex flex-col gap-1.5">
                                <span class="text-xs font-semibold uppercase text-primary">
                                    {{ $category }}
                                </span>
                                <div class="flex flex-col divide-y divide-border rounded-lg border border-border px-3">
                                    @foreach($settings as $setting)
                                        <div class="flex items-center justify-between gap-3 py-2 text-xs">
                                            <div class="flex flex-col min-w-0">
                                                <span class="font-medium text-foreground truncate" title="{{ $setting['label'] }}">
                                                    {{ $setting['label'] }}
                                                </span>
                                                <span class="admin-mono text-[11px] text-muted-foreground">
                                                    {{ $setting['clave'] }}
                                                </span>
                                            </div>
                                            <span class="shrink-0 font-semibold text-mono text-right admin-config-val truncate" title="{{ $setting['valor'] }}">
                                                @if($setting['tipo'] === 'boolean')
                                                    <span class="kt-badge kt-badge-xs kt-badge-outline {{ $setting['valor'] === 'Activo' ? 'kt-badge-success' : 'kt-badge-secondary' }}">
                                                        {{ $setting['valor'] }}
                                                    </span>
                                                @else
                                                    {{ $setting['valor'] }}
                                                @endif
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <span class="text-sm text-muted-foreground">No hay parámetros registrados en configuración.</span>
                        @endforelse
                    </div>
                </div>

                <!-- Requisitos del Servidor (Extensiones PHP + Permisos de Directorio) -->
                <div class="kt-card grow">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Requisitos del Servidor (README)
                        </h3>
                        <span class="kt-badge kt-badge-sm kt-badge-outline {{ $extOk === $extTotal ? 'kt-badge-success' : 'kt-badge-warning' }}">
                            {{ $extOk }}/{{ $extTotal }} ext. PHP
                        </span>
                    </div>
                    <div class="kt-card-content p-5 flex flex-col gap-4">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($serverRequirements['extensions'] as $ext)
                                <span class="kt-badge kt-badge-xs kt-badge-outline {{ $ext['loaded'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                                    <i class="ki-filled {{ $ext['loaded'] ? 'ki-check' : 'ki-cross' }} text-[10px]"></i>
                                    {{ $ext['name'] }}
                                </span>
                            @endforeach
                        </div>
                        <div class="border-b border-input"></div>
                        <div class="flex flex-col gap-2">
                            <span class="text-xs font-semibold uppercase text-secondary-foreground">
                                Permisos de Escritura
                            </span>
                            @foreach($serverRequirements['paths'] as $dir)
                                <div class="flex items-center justify-between text-xs">
                                    <code class="text-foreground">{{ $dir['label'] }}</code>
                                    <span class="kt-badge kt-badge-xs kt-badge-outline {{ $dir['writable'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                                        {{ $dir['writable'] ? 'Escribible' : 'Sin permiso' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- FIN FILA 4 -->

        <!-- FILA 5: Auditoría de Archivos de Configuración e Infraestructura (Nginx, Supervisor, MinIO, .env) -->
        <div class="kt-card min-w-full">
            <div class="kt-card-header flex-wrap gap-3">
                <div class="flex flex-col gap-1 min-w-0">
                    <div class="flex items-center flex-wrap gap-2">
                        <h3 class="kt-card-title">
                            Auditoría de Infraestructura y Rutas (README.md)
                        </h3>
                        @php
                            $auditOverallStatus = $configAuditSummary['status'] ?? 'warning';
                            $auditOverallBadge = match ($auditOverallStatus) {
                                'ok' => 'kt-badge-success',
                                'error' => 'kt-badge-destructive',
                                default => 'kt-badge-warning',
                            };
                            $auditOverallLabel = match ($auditOverallStatus) {
                                'ok' => 'Todo Correcto',
                                'error' => 'Con Errores',
                                default => 'Requiere Revisión',
                            };
                        @endphp
                        @if(!empty($configAudit['available']))
                            <span class="kt-badge kt-badge-sm kt-badge-outline {{ $auditOverallBadge }}">
                                <span class="kt-badge-dot"></span>
                                {{ $auditOverallLabel }}
                            </span>
                        @endif
                    </div>
                    <span class="text-xs text-secondary-foreground admin-break-word">
                        Inspección de Nginx, Supervisor (Horizon/Reverb), MinIO y servicios base respecto a
                        <code class="admin-mono text-foreground">{{ $configAuditContext['project_path'] ?? base_path() }}</code>
                        · Host: <code class="admin-mono text-foreground">{{ $configAuditContext['app_host'] ?? '-' }}</code>
                        @if(!empty($configAuditContext['checked_at']))
                            · Verificado: {{ $configAuditContext['checked_at'] }}
                        @endif
                    </span>
                </div>
                <div class="flex items-center flex-wrap gap-2">
                    @if(!empty($configAudit['available']))
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-success">
                            {{ (int) ($configAuditSummary['ok'] ?? 0) }} OK
                        </span>
                        @if((int) ($configAuditSummary['warning'] ?? 0) > 0)
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-warning">
                                {{ (int) $configAuditSummary['warning'] }} Revisar
                            </span>
                        @endif
                        @if((int) ($configAuditSummary['error'] ?? 0) > 0)
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-destructive">
                                {{ (int) $configAuditSummary['error'] }} Error
                            </span>
                        @endif
                    @endif
                    <a class="kt-btn kt-btn-sm kt-btn-outline" href="{{ route('administracion.index', ['refresh_audit' => 1]) }}">
                        <i class="ki-filled ki-arrows-circle text-sm"></i>
                        Re-verificar
                    </a>
                </div>
            </div>

            <div class="kt-card-content p-4 sm:p-5 lg:p-7.5">
                @if(!empty($configAudit['available']) && count($configAuditSections) > 0)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
                        @foreach($configAuditSections as $sec)
                            @php
                                $secStatus = $sec['status'] ?? 'warning';
                                $secBadge = match ($secStatus) {
                                    'ok' => 'kt-badge-success',
                                    'error' => 'kt-badge-destructive',
                                    default => 'kt-badge-warning',
                                };
                                $secLabel = match ($secStatus) {
                                    'ok' => 'Correcto',
                                    'error' => 'Incorrecto',
                                    default => 'Revisar',
                                };
                                $secIconBg = match ($secStatus) {
                                    'ok' => 'bg-green-50 dark:bg-green-950/30 text-green-600',
                                    'error' => 'bg-destructive/5 text-destructive',
                                    default => 'bg-yellow-50 dark:bg-yellow-950/30 text-yellow-600',
                                };
                                $svcInfo = $sec['service'] ?? null;
                            @endphp
                            <div class="rounded-lg border border-border bg-background flex flex-col overflow-hidden min-w-0">
                                <!-- Encabezado del módulo auditado -->
                                <div class="flex items-center justify-between flex-wrap gap-2 px-4 py-3 bg-accent/50 border-b border-border">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="inline-flex items-center justify-center size-8 rounded-lg shrink-0 {{ $secIconBg }}">
                                            <i class="ki-filled {{ $sec['icon'] ?? 'ki-wrench' }} text-base"></i>
                                        </span>
                                        <div class="flex flex-col min-w-0">
                                            <span class="text-sm font-semibold text-mono truncate">
                                                {{ $sec['title'] ?? 'Módulo' }}
                                            </span>
                                            <span class="admin-mono text-[11px] text-muted-foreground truncate" title="{{ $sec['config_path'] ?? '' }}">
                                                {{ $sec['config_path'] ?? '-' }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if(is_array($svcInfo))
                                            <span class="kt-badge kt-badge-xs kt-badge-outline {{ !empty($svcInfo['active']) ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                                                <span class="kt-badge-dot"></span>
                                                {{ $svcInfo['status_label'] ?? (!empty($svcInfo['active']) ? 'Activo' : 'Inactivo') }}
                                            </span>
                                        @endif
                                        <span class="kt-badge kt-badge-xs kt-badge-outline {{ $secBadge }}">
                                            {{ $secLabel }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Lista de comprobaciones -->
                                <div class="flex flex-col divide-y divide-border px-4">
                                    @foreach(($sec['checks'] ?? []) as $chk)
                                        @php
                                            $chkStatus = $chk['status'] ?? 'warning';
                                            $chkBadge = match ($chkStatus) {
                                                'ok' => 'kt-badge-success',
                                                'error' => 'kt-badge-destructive',
                                                default => 'kt-badge-warning',
                                            };
                                            $chkLabel = match ($chkStatus) {
                                                'ok' => 'Correcto',
                                                'error' => 'Incorrecto',
                                                default => 'Revisar',
                                            };
                                        @endphp
                                        <div class="flex items-start justify-between gap-3 py-2.5 text-xs">
                                            <div class="flex flex-col gap-0.5 min-w-0">
                                                <span class="font-medium text-foreground">
                                                    {{ $chk['label'] ?? '-' }}
                                                </span>
                                                @if(!empty($chk['actual']))
                                                    <span class="admin-mono text-[11px] text-mono admin-break-word">
                                                        {{ $chk['actual'] }}
                                                    </span>
                                                @endif
                                                @if($chkStatus !== 'ok' && !empty($chk['expected']))
                                                    <span class="text-[11px] text-secondary-foreground admin-break-word">
                                                        Esperado: <code class="admin-mono text-foreground">{{ $chk['expected'] }}</code>
                                                    </span>
                                                @endif
                                                @if(!empty($chk['detail']))
                                                    <span class="text-[11px] text-muted-foreground admin-break-word">
                                                        {{ $chk['detail'] }}
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="kt-badge kt-badge-xs kt-badge-outline shrink-0 {{ $chkBadge }}">
                                                {{ $chkLabel }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg border border-border bg-accent/50 p-4 flex items-center gap-3 text-sm text-secondary-foreground">
                        <i class="ki-filled ki-information-2 text-xl text-yellow-600 shrink-0"></i>
                        <div class="flex flex-col gap-0.5">
                            <span class="font-medium text-foreground">No fue posible ejecutar el auditor de configuraciones del servidor</span>
                            <span class="text-xs text-muted-foreground">{{ $configAudit['error'] ?? 'Verifique que python3 esté disponible y con permisos de lectura.' }}</span>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        <!-- FIN FILA 5 -->

        <!-- FILA 6: Últimos Eventos de Auditoría (MongoDB) -->
        @if(count($auditChart['recent']) > 0)
            <div class="kt-card kt-card-grid min-w-full">
                <div class="kt-card-header flex-wrap gap-2">
                    <div class="flex flex-col">
                        <h3 class="kt-card-title">
                            Últimos Eventos de Auditoría
                        </h3>
                        <span class="text-xs text-secondary-foreground">
                            Eventos más recientes registrados en MongoDB (<code>audit_logs</code>)
                        </span>
                    </div>
                    @can('audit.search')
                        <a class="kt-btn kt-btn-sm kt-btn-outline" href="{{ route('admin.auditoria.index') }}">
                            Ver Auditoría Completa
                        </a>
                    @endcan
                </div>
                <div class="kt-card-table" data-adaptive-table="true">
                    <div class="kt-scrollable-x-auto">
                        <table class="kt-table kt-table-border text-sm">
                            <thead>
                                <tr>
                                    <th class="w-[150px]" data-adaptive-mobile="subtitulo" data-adaptive-title="Fecha">Fecha</th>
                                    <th class="min-w-[140px]" data-adaptive-mobile="detalle" data-adaptive-title="Usuario">Usuario</th>
                                    <th class="min-w-[160px]" data-adaptive-mobile="principal" data-adaptive-title="Permiso / Acción">Permiso / Acción</th>
                                    <th class="min-w-[220px]" data-adaptive-mobile="detalle" data-adaptive-title="Método / URL">Método / URL</th>
                                    <th class="w-[90px] text-center" data-adaptive-mobile="acciones" data-adaptive-title="Status">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($auditChart['recent'] as $event)
                                    <tr>
                                        <td>
                                            <div class="flex flex-col">
                                                <span class="font-medium text-mono text-xs">{{ $event['fecha'] }}</span>
                                                <span class="text-[11px] text-muted-foreground">{{ $event['human'] }}</span>
                                            </div>
                                        </td>
                                        <td class="text-xs font-semibold text-foreground">
                                            {{ $event['usuario'] }}
                                        </td>
                                        <td>
                                            <span class="kt-badge kt-badge-xs kt-badge-outline">
                                                {{ $event['permiso'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-2 text-xs">
                                                <span class="admin-mono font-semibold {{ $event['metodo'] === 'GET' ? 'text-primary' : ($event['metodo'] === 'POST' ? 'text-green-600' : 'text-yellow-600') }}">
                                                    {{ $event['metodo'] }}
                                                </span>
                                                <span class="text-secondary-foreground truncate admin-audit-url" title="{{ $event['url'] }}">
                                                    {{ $event['url'] }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @php
                                                $st = (int) $event['status'];
                                                $stClass = $st >= 200 && $st < 300
                                                    ? 'kt-badge-success'
                                                    : ($st >= 300 && $st < 400 ? 'kt-badge-warning' : 'kt-badge-destructive');
                                            @endphp
                                            <span class="kt-badge kt-badge-xs kt-badge-outline {{ $stClass }}">
                                                {{ $st }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
        <!-- FIN FILA 5 -->

    </div>
</div>
<!-- End Main Content Container -->
</div>

@push('page_js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const chartEl = document.getElementById('audit_activity_chart');
            if (!chartEl || typeof ApexCharts === 'undefined') {
                return;
            }

            const labels = @json($auditChart['labels']);
            const seriesData = @json($auditChart['series']);

            const options = {
                series: [{
                    name: 'Eventos auditados',
                    data: seriesData
                }],
                chart: {
                    type: 'area',
                    height: 260,
                    toolbar: { show: false },
                    fontFamily: 'Inter, sans-serif'
                },
                dataLabels: { enabled: false },
                stroke: {
                    curve: 'smooth',
                    width: 2.5,
                    colors: ['#1B84FF']
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.35,
                        opacityTo: 0.04,
                        stops: [0, 95, 100]
                    }
                },
                xaxis: {
                    categories: labels,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: {
                        style: {
                            colors: '#99A1B7',
                            fontSize: '12px'
                        }
                    }
                },
                yaxis: {
                    min: 0,
                    forceNiceScale: true,
                    labels: {
                        style: {
                            colors: '#99A1B7',
                            fontSize: '12px'
                        },
                        formatter: function (val) {
                            return Math.round(val);
                        }
                    }
                },
                grid: {
                    borderColor: 'rgba(153, 161, 183, 0.2)',
                    strokeDashArray: 4
                },
                tooltip: {
                    y: {
                        formatter: function (val) {
                            return val + ' documento(s)';
                        }
                    }
                },
                colors: ['#1B84FF'],
                responsive: [
                    {
                        breakpoint: 640,
                        options: {
                            chart: { height: 220 },
                            xaxis: {
                                labels: {
                                    rotate: -35,
                                    style: { fontSize: '10px', colors: '#99A1B7' }
                                }
                            },
                            yaxis: {
                                labels: {
                                    style: { fontSize: '10px', colors: '#99A1B7' }
                                }
                            }
                        }
                    }
                ]
            };

            const chart = new ApexCharts(chartEl, options);
            chart.render();
        });
    </script>
@endpush
