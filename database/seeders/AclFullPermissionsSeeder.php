<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class AclFullPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Asegurar la existencia del Rol Super Admin
        $rolAdmin = Role::firstOrCreate(
            ['name' => 'Super Admin'],
            ['description' => 'Acceso total al sistema']
        );

        $allPermissionIds = [];

        // --- MÓDULO: GESTIÓN DE USUARIOS ---
        $userPermissions = [
            'users.view' => 'Ver listado de Usuarios',
            'users.create' => 'Crear nuevos Usuarios',
            'users.edit' => 'Editar Usuarios y asignar Roles',
            'users.delete' => 'Eliminar/Suspender Usuarios',
            'edicion.perfil' => 'Permitir edición del perfil',
        ];

        foreach ($userPermissions as $slug => $name) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'module' => 'Gestión de Usuarios',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: ROLES Y PERMISOS ---
        $rolePermissions = [
            'roles.view' => 'Ver listado de Roles',
            'roles.create' => 'Crear nuevos Roles',
            'roles.edit' => 'Editar Roles y asignar permisos',
            'roles.delete' => 'Eliminar Roles',
            'permissions.view' => 'Ver listado de Permisos',
            'permissions.create' => 'Crear nuevos Permisos',
            'permissions.edit' => 'Editar Permisos',
            'permissions.delete' => 'Eliminar Permisos',
            'permissions.delegar' => 'Delegar Permisos',
        ];

        foreach ($rolePermissions as $slug => $name) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => 'Gestión administrativa de accesos',
                'module' => 'Roles y Permisos',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: LEGAL Y COMPLIANCE ---
        $legalPermissions = [
            'legal.view' => 'Ver documentos legales',
            'legal.create' => 'Crear/Redactar documentos',
            'legal.edit' => 'Editar documentos y versiones',
            'legal.delete' => 'Eliminar documentos',
            'legal.publish' => 'Publicar versiones (Hacer vigente)',
        ];

        foreach ($legalPermissions as $slug => $name) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'module' => 'Legal y Compliance',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: SISTEMA Y CONFIGURACIÓN (Incluye Catálogos) ---
        $systemPermissions = [
            'horizon.view' => ['name' => 'Acceder a Laravel Horizon', 'desc' => 'Panel de monitoreo de colas.'],
            'reverb.view' => ['name' => 'Ver Dashboard de WebSockets (Reverb)', 'desc' => 'Monitorear estado, conexiones y canales activos de Laravel Reverb.'],
            'reverb.manage' => ['name' => 'Gestionar y diagnosticar Reverb', 'desc' => 'Enviar eventos ping de diagnóstico y emitir señal de reinicio a Laravel Reverb.'],
            'system.config' => ['name' => 'Configurar Parámetros del Sistema', 'desc' => 'Modificar reglas globales y mantenimiento.'],
            'catalogos.view' => ['name' => 'Ver configuración de Catálogos', 'desc' => 'Visualizar maestros de datos.'],
            'catalogos.create' => ['name' => 'Crear nuevos Catálogos', 'desc' => 'Agregar nuevos registros maestros.'],
            'catalogos.edit' => ['name' => 'Editar Catálogos', 'desc' => 'Modificar registros existentes.'],
            'catalogos.delete' => ['name' => 'Eliminar Catálogos', 'desc' => 'Borrado de registros de sistema.'],
            'catalogos.cache' => ['name' => 'Limpiar Caché de Catálogos', 'desc' => 'Forzar actualización de datos cacheados.'],
            'system.errors' =>  ['name' => 'Ver Logs de Errores','description' => 'Permite visualizar las excepciones y fallos del sistema registrados en MongoDB.'],
            'architecture.view' => ['name' => 'Ver mapa de arquitectura', 'desc' => 'Permite visualizar el mapa de arquitectura del sistema.'],
            'backup.view' => ['name' => 'Ver Database Backup', 'desc' => 'Consultar el catálogo y estado de respaldos almacenados en MinIO.'],
            'backup.create' => ['name' => 'Crear respaldos', 'desc' => 'Generar respaldos seleccionados o completos de las bases de datos.'],
            'backup.restore' => ['name' => 'Restaurar respaldos', 'desc' => 'Restaurar bases de datos desde un respaldo privado de MinIO.'],
            'backup.delete' => ['name' => 'Eliminar respaldos', 'desc' => 'Eliminar respaldos y sus archivos privados de MinIO.']
        ];

        foreach ($systemPermissions as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['desc'] ?? null,
                'module' => 'Sistema y Configuración',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: SEGURIDAD Y AUDITORÍA ---
        $securityPermissions = [
            'sessions.manage' => ['name' => 'Gestionar Sesiones Activas', 'module' => 'Seguridad'],
            'audit.view' => ['name' => 'Ver Bitácora de Accesos y Tablero de Auditoría', 'module' => 'Auditoría'],
            'audit.search' => ['name' => 'Búsqueda avanzada e Inspección en Auditoría', 'module' => 'Auditoría'],
            'audit.export' => ['name' => 'Exportar Logs de Auditoría', 'module' => 'Auditoría'],
            'audit.policies.manage' => ['name' => 'Gestionar Políticas de Auditoría', 'module' => 'Auditoría'],
            'audit.retention.manage' => ['name' => 'Gestionar Retención y Legal Hold', 'module' => 'Auditoría'],
            'api.tokens.manage' => ['name' => 'Gestionar API Keys', 'module' => 'Seguridad'],
        ];

        foreach ($securityPermissions as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'module' => $data['module'],
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: PARAMETRIZACIÓN (Identidad gráfica y características configurables) ---
        $parametrizacionPermissions = [
            'parametrizacion.view' => ['name' => 'Ver Parametrización', 'desc' => 'Acceso al menú de Parametrización y consulta de los valores vigentes (logotipos, portada de login, etc.).'],
            'parametrizacion.logos.edit' => ['name' => 'Modificar logotipos del sistema', 'desc' => 'Cargar o restablecer los logotipos del menú lateral (tema claro y oscuro).'],
            'parametrizacion.login_cover.edit' => ['name' => 'Modificar imagen de portada del login', 'desc' => 'Cargar o restablecer la imagen de portada de la pantalla de inicio de sesión (tema claro y oscuro).'],
        ];

        foreach ($parametrizacionPermissions as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['desc'],
                'module' => 'Parametrización',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: ORGANIGRAMA ---
        $organigramaPermissions = [
            'organigrama.view' => ['name' => 'Ver Organigrama', 'desc' => 'Consultar el diagrama organizacional, versiones vigentes e históricas y descargar actas.'],
            'organigrama.mi_estructura.view' => ['name' => 'Ver Mi Organigrama (Solo lectura por alcance)', 'desc' => 'Visualizar únicamente la facción del organigrama correspondiente al área y subordinados del usuario, sin edición.'],
            'organigrama.edit' => ['name' => 'Editar Organigrama (Borrador)', 'desc' => 'Modificar la jerarquía, nodos y estructura organizacional en borrador.'],
            'organigrama.emit' => ['name' => 'Emitir Versión Definitiva de Organigrama', 'desc' => 'Oficializar un borrador como versión definitiva inmutable adjuntando el Acta PDF y verificando contraseña.'],
            'organigrama.areas.manage' => ['name' => 'Gestionar Dependencias, Áreas y Adscripciones', 'desc' => 'Administrar dependencias, áreas y asignación de usuarios con sus puestos/cargos.'],
            'organigrama.scope.all' => ['name' => 'Alcance Global en Estructura Organizacional', 'desc' => 'Permite consultar recursos de todas las áreas sin restricción de encapsulamiento jerárquico.'],
            'organigrama.catalogos.manage' => ['name' => 'Gestionar Catálogos Organizacionales', 'desc' => 'Administrar el catálogo de Tipos de Unidad y el catálogo de Puestos y Cargos.'],
        ];

        foreach ($organigramaPermissions as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['desc'],
                'module' => 'Organigrama',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: FIRMA ELECTRÓNICA ---
        foreach (FirmaElectronicaPermissionsSeeder::definitions() as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['description'],
                'module' => 'Firma Electrónica',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // --- MÓDULO: RING CODE ---
        foreach (RingCodePermissionsSeeder::definitions() as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['description'],
                'module' => 'Ring Code',
                'auditable' => true,
            ]);
            $allPermissionIds[] = $perm->id;
        }

        // 2. Sincronizar todos los permisos al Super Admin
        $rolAdmin->permissions()->syncWithoutDetaching($allPermissionIds);

        // 2b. Asegurar rol por defecto para usuarios de la aplicación Ring Code
        RingCodePermissionsSeeder::ensureDefaultRole();

        // 3. Asignar el Rol al Usuario ID 1 (Manuel)
        $usuario = Usuario::find(1);
        if ($usuario) {
            $usuario->roles()->syncWithoutDetaching([$rolAdmin->id]);
        }

        $this->command->info('ACL: Todos los permisos han sido poblados y asignados al Super Admin.');
    }
}
