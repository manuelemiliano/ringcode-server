<?php

namespace App\View\Components\Backend;

use App\Services\Branding\LogoService;
use Illuminate\View\Component;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class Sidebar extends Component
{
    /**
     * @var array<int, array<string, mixed>>
     */
    public array $menu;
    public string $currentRoute;

    /**
     * URLs de los logotipos parametrizables (light / dark).
     *
     * @var array<string, string>
     */
    public array $logos;

    public function __construct()
    {
        $this->currentRoute = Route::currentRouteName() ?? '';
        $this->menu = $this->defineMenu();
        $this->logos = app(LogoService::class)->urls();
    }

    public function render()
    {
        return view('components.backend.sidebar');
    }

    /**
     * Define la estructura completa del menú.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defineMenu(): array
    {
        $organigramaSubmenu = [
            [
                'title' => 'Organigrama',
                'route' => 'admin.organigrama.index',
                'permission' => 'organigrama.view',
            ],
            [
                'title' => 'Mi organigrama',
                'route' => 'admin.organigrama.mi_estructura',
                'permission' => 'organigrama.mi_estructura.view',
            ],
            [
                'title' => 'Dependencias',
                'route' => 'admin.organigrama.dependencias.index',
                'permission' => 'organigrama.areas.manage',
            ],
            [
                'title' => 'Áreas',
                'route' => 'admin.organigrama.areas.index',
                'permission' => 'organigrama.areas.manage',
            ],
            [
                'title' => 'Puestos y cargos',
                'route' => 'admin.organigrama.puestos.index',
                'permission' => 'organigrama.areas.manage',
            ],
            [
                'title' => 'Asignaciones',
                'route' => 'admin.organigrama.asignaciones.index',
                'permission' => 'organigrama.areas.manage',
            ],
        ];

        if (! (config('sso.mode') === 'remote' && config('sso.organigrama_sync') === true)) {
            $organigramaSubmenu[] = [
                'title' => 'Importación',
                'route' => 'admin.organigrama.importacion.index',
                'permission' => 'organigrama.edit',
            ];
        }

        return [
            // SECCIÓN: FRAMEWORK
            [
                'type' => 'heading',
                'title' => 'Framework',
            ],

            // DASHBOARD
            [
                'title' => 'Dashboard',
                'icon' => 'ki-element-11',
                'route' => 'administracion.index',
            ],
            
            // SECCIÓN: PERSONAL
            [
                'title' => 'Personal',
                'icon' => 'ki-profile-circle',
                'any_permission' => ['edicion.perfil', 'firma_electronica.certificados.view'],
                'active_prefixes' => ['profile', 'firma-electronica.mis-certificados'], // Para mantener abierto el acordeón
                'submenu' => [
                    [
                        'title' => 'Mi Perfil',
                        'route' => 'profile.edit',
                        'permission' => 'edicion.perfil',
                    ],
                    [
                        'title' => 'Mi Firma Electrónica',
                        'route' => 'firma-electronica.mis-certificados.index',
                        'permission' => 'firma_electronica.certificados.view',
                    ],
                ]
            ],

            // SECCIÓN: ADMINISTRACIÓN
            [
                'title' => 'Administración',
                'icon' => 'ki-setting-4',
                'active_prefixes' => [
                    'admin.roles',
                    'admin.permissions',
                    'admin.config',
                    'architecture',
                    'admin.legal',
                    'admin.users',
                    'horizon',
                    'admin.reverb',
                    'admin.sessions',
                    'admin.auditoria',
                    'admin.errors',
                    'admin.logs',
                    'admin.catalogos',
                    'admin.backups',
                    'admin.firma-electronica',
                ],
                // Lista de permisos: Si el usuario tiene ALGUNO de estos, ve el padre
                'any_permission' => [
                    'roles.view', 'permissions.view', 'system.config', 'legal.view',
                    'users.view', 'horizon.view', 'reverb.view', 'sessions.manage', 'audit.search',
                    'audit.view', 'audit.policies.manage', 'audit.retention.manage',
                    'catalogos.view', 'system.errors', 'architecture.view', 'backup.view',
                    'firma_electronica.config.view', 'firma_electronica.registros.view',
                ],
                'submenu' => [
                    // SUB-NIVEL: ROLES Y PERMISOS (Nivel 3)
                    [
                        'title' => 'Roles & Permisos',
                        'active_prefixes' => ['admin.roles', 'admin.permissions'],
                        'any_permission' => ['roles.view', 'permissions.view'],
                        'submenu' => [
                            [
                                'title' => 'Roles',
                                'route' => 'admin.roles.index',
                                'permission' => 'roles.view',
                            ],
                            [
                                'title' => 'Permisos',
                                'route' => 'admin.permissions.index',
                                'permission' => 'permissions.view',
                            ],
                        ]
                    ],
                    // ITEMS NORMALES
                    ['title' => 'Sistema', 'route' => 'admin.config.index', 'permission' => 'system.config'],
                    ['title' => 'Arquitectura', 'route' => 'architecture.index', 'permission' => 'architecture.view'],
                    ['title' => 'Documentos legales', 'route' => 'admin.legal.index', 'permission' => 'legal.view'],
                    ['title' => 'Control de Usuarios', 'route' => 'admin.users.index', 'permission' => 'users.view'],
                    ['title' => 'Laravel Horizon', 'route' => 'horizon.index', 'permission' => 'horizon.view'],
                    ['title' => 'WebSockets (Reverb)', 'route' => 'admin.reverb.index', 'permission' => 'reverb.view'],
                    ['title' => 'Control de Sesiones', 'route' => 'admin.sessions.index', 'permission' => 'sessions.manage'],
                    // SUB-NIVEL: SEGURIDAD Y AUDITORÍA UNIVERSAL
                    [
                        'title' => 'Auditoría Universal',
                        'active_prefixes' => ['admin.auditoria'],
                        'any_permission' => ['audit.view', 'audit.search', 'audit.policies.manage', 'audit.retention.manage'],
                        'submenu' => [
                            [
                                'title' => 'Tablero y Salud',
                                'route' => 'admin.auditoria.dashboard',
                                'permission' => 'audit.view',
                            ],
                            [
                                'title' => 'Explorador Forense',
                                'route' => 'admin.auditoria.bitacora',
                                'permission' => 'audit.search',
                            ],
                            [
                                'title' => 'Políticas de Captura',
                                'route' => 'admin.auditoria.politicas.index',
                                'permission' => 'audit.policies.manage',
                            ],
                            [
                                'title' => 'Retención y Legal Hold',
                                'route' => 'admin.auditoria.retencion.index',
                                'permission' => 'audit.retention.manage',
                            ],
                        ],
                    ],
                    ['title' => 'Errores del Sistema', 'route' => 'admin.errors.index', 'permission' => 'system.errors'],
                    ['title' => 'Registro de accesos', 'route' => 'admin.logs.index', 'permission' => 'audit.view'],
                    ['title' => 'Catálogos', 'route' => 'admin.catalogos.index', 'permission' => 'catalogos.view'],
                    ['title' => 'Database Backup', 'route' => 'admin.backups.index', 'permission' => 'backup.view', 'active_prefixes' => ['admin.backups']],
                    [
                        'title' => 'Firma Electrónica',
                        'active_prefixes' => ['admin.firma-electronica'],
                        'any_permission' => ['firma_electronica.config.view', 'firma_electronica.registros.view'],
                        'submenu' => [
                            [
                                'title' => 'Configuración (CA / TSA)',
                                'route' => 'admin.firma-electronica.config.index',
                                'permission' => 'firma_electronica.config.view',
                            ],
                            [
                                'title' => 'Bitácora de Firmas',
                                'route' => 'admin.firma-electronica.registros.index',
                                'permission' => 'firma_electronica.registros.view',
                            ],
                        ],
                    ],
                ]
            ],

            // SECCIÓN: PARAMETRIZACIÓN
            [
                'title' => 'Parametrización',
                'icon' => 'ki-brush',
                'active_prefixes' => ['admin.parametrizacion'],
                'any_permission' => ['parametrizacion.view', 'parametrizacion.logos.edit', 'parametrizacion.login_cover.edit'],
                'submenu' => [
                    ['title' => 'Logotipos', 'route' => 'admin.parametrizacion.logos.index', 'permission' => 'parametrizacion.view'],
                    ['title' => 'Imagen de login', 'route' => 'admin.parametrizacion.login-cover.index', 'permission' => 'parametrizacion.view'],
                ]
            ],

            // SECCIÓN: ORGANIGRAMA
            [
                'title' => 'Organigrama',
                'icon' => 'ki-abstract-26',
                'active_prefixes' => ['admin.organigrama'],
                'any_permission' => [
                    'organigrama.view',
                    'organigrama.mi_estructura.view',
                    'organigrama.edit',
                    'organigrama.emit',
                    'organigrama.areas.manage',
                ],
                'submenu' => $organigramaSubmenu,
            ],

            // SECCIÓN: RING CODE (Debajo de Framework)
            [
                'type' => 'heading',
                'title' => 'Ring Code',
                'any_permission' => [
                    'ringcode.doorbells.view',
                    'ringcode.doorbells.manage',
                    'ringcode.members.manage',
                    'ringcode.invitations.manage',
                    'ringcode.calls.manage',
                    'ringcode.devices.manage',
                ],
            ],
            [
                'title' => 'Mis Timbres',
                'icon' => 'ki-notification-bing',
                'route' => 'ringcode.doorbells.index',
                'active_prefixes' => ['ringcode.doorbells'],
                'permission' => 'ringcode.doorbells.view',
            ],
            [
                'title' => 'Invitaciones',
                'icon' => 'ki-sms',
                'route' => 'ringcode.invitations.index',
                'active_prefixes' => ['ringcode.invitations'],
                'permission' => 'ringcode.invitations.manage',
            ],
            [
                'title' => 'Bitácora de Llamadas',
                'icon' => 'ki-call',
                'route' => 'ringcode.calls.index',
                'active_prefixes' => ['ringcode.calls'],
                'permission' => 'ringcode.calls.manage',
            ],
            [
                'title' => 'Mis Dispositivos',
                'icon' => 'ki-phone',
                'route' => 'ringcode.devices.index',
                'active_prefixes' => ['ringcode.devices'],
                'permission' => 'ringcode.devices.manage',
            ],
        ];
    }
}
