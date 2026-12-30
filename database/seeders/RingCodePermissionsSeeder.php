<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RingCodePermissionsSeeder extends Seeder
{
    public const DEFAULT_ROLE_NAME = 'Usuario RingCode';

    /**
     * Definición canónica de permisos del módulo Ring Code.
     *
     * @return array<string, array{name: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            'ringcode.doorbells.view' => [
                'name' => 'Ver timbres Ring Code',
                'description' => 'Consultar timbres propios y compartidos, así como visualizar y descargar sus códigos QR.',
            ],
            'ringcode.doorbells.manage' => [
                'name' => 'Administrar timbres Ring Code',
                'description' => 'Crear, editar, configurar geovalla, pausar/reanudar, administrar unidades de condominio y eliminar timbres propios.',
            ],
            'ringcode.members.manage' => [
                'name' => 'Gestionar miembros de timbres',
                'description' => 'Consultar miembros, invitar usuarios por correo, generar códigos de 8 dígitos y desvincular miembros.',
            ],
            'ringcode.invitations.manage' => [
                'name' => 'Gestionar invitaciones Ring Code',
                'description' => 'Consultar bandeja de invitaciones recibidas, aceptar, rechazar y canjear códigos temporales de 8 dígitos.',
            ],
            'ringcode.calls.manage' => [
                'name' => 'Atender llamadas y ver bitácora Ring Code',
                'description' => 'Contestar o rechazar llamadas, enviar señalización WebRTC, consultar historial y ver snapshots de visitantes.',
            ],
            'ringcode.devices.manage' => [
                'name' => 'Gestionar dispositivos y tokens FCM',
                'description' => 'Registrar, actualizar tokens push (FCM) y administrar los dispositivos vinculados a la cuenta.',
            ],
        ];
    }

    /**
     * Garantiza la existencia de los permisos de Ring Code y del rol por defecto
     * para usuarios registrados desde la aplicación, devolviendo dicho rol.
     */
    public static function ensureDefaultRole(): Role
    {
        $ringCodePermissionIds = [];

        foreach (self::definitions() as $slug => $meta) {
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $meta['name'],
                    'description' => $meta['description'],
                    'module' => 'Ring Code',
                    'auditable' => true,
                ]
            );
            $ringCodePermissionIds[] = $permission->id;
        }

        // Permiso de edición de perfil para el panel web (sin otorgar acceso administrativo del framework)
        $profilePermission = Permission::query()->firstOrCreate(
            ['slug' => 'edicion.perfil'],
            [
                'name' => 'Permitir edición del perfil',
                'module' => 'Gestión de Usuarios',
                'auditable' => true,
            ]
        );

        $rawRoleName = config('ringcode.default_app_role', self::DEFAULT_ROLE_NAME);
        $roleName = is_string($rawRoleName) && trim($rawRoleName) !== ''
            ? trim($rawRoleName)
            : self::DEFAULT_ROLE_NAME;

        $appRole = Role::query()->firstOrCreate(
            ['name' => $roleName],
            [
                'description' => 'Rol asignado automáticamente a usuarios registrados desde la aplicación Ring Code con permisos para administrar sus timbres, miembros, invitaciones, llamadas y dispositivos.',
            ]
        );

        $appRole->permissions()->syncWithoutDetaching([
            ...$ringCodePermissionIds,
            $profilePermission->id,
        ]);

        // Sincronizar los permisos de Ring Code también al rol Super Admin si existe
        $superAdmin = Role::query()->where('name', 'Super Admin')->first();
        if ($superAdmin instanceof Role) {
            $superAdmin->permissions()->syncWithoutDetaching($ringCodePermissionIds);
        }

        return $appRole;
    }

    public function run(): void
    {
        $appRole = self::ensureDefaultRole();

        if ($this->command !== null) {
            $this->command->info("ACL Ring Code: permisos poblados y rol '{$appRole->name}' configurado correctamente.");
        }
    }
}
