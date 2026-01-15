<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;

class AdminPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Crear el permiso de gestión de sesiones
        $permisoSession = Permission::firstOrCreate(
            ['slug' => 'sessions.manage'],
            [
                'name' => 'Gestionar Sesiones Activas',
                'description' => 'Ver y desconectar usuarios logueados',
                'module' => 'Seguridad',
                'auditable' => true // ¡Para probar que se audite la expulsión!
            ]
        );
        $permisoAudit = Permission::firstOrCreate(
            ['slug' => 'audit.view'], // La llave que pusimos en el middleware
            [
                'name' => 'Ver Bitácora de Accesos',
                'description' => 'Permite visualizar el historial de logins y seguridad.',
                'module' => 'Auditoría', // Agrupador para tu futura vista de roles
                'auditable' => true // Para que quede registro de quién vio los logs
            ]
        );
        $permisoEditPerfil = Permission::firstOrCreate(
            ['slug' => 'edicion.perfil'], // La llave que pusimos en el middleware
            [
                'name' => 'Permitir edición del perfil',
                'description' => 'Permite editar el perfil del propio usuario.',
                'module' => 'Gestión de Usuarios', // Agrupador para tu futura vista de roles
                'auditable' => true // Para que quede registro de quién vio los logs
            ]
        );

        // 2. Crear el Rol "Super Admin"
        $rolAdmin = Role::firstOrCreate(
            ['name' => 'Super Admin'],
            ['description' => 'Acceso total al sistema']
        );

        // 3. Asignar permiso al Rol
        // syncWithoutDetaching evita borrar otros permisos si ya tuviera
        $rolAdmin->permissions()->syncWithoutDetaching([$permisoSession->id]);
        $rolAdmin->permissions()->syncWithoutDetaching([$permisoAudit->id]);
        $rolAdmin->permissions()->syncWithoutDetaching([$permisoEditPerfil->id]);

        // 4. Asignar Rol al Usuario ID 1 (Tú)
        $usuario = Usuario::find(1);
        if ($usuario) {
            $usuario->roles()->syncWithoutDetaching([$rolAdmin->id]);
        }
    }
}