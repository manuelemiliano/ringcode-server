<?php

declare(strict_types=1);

namespace RingCode\Support;

final class RingCodePermissionDefinitions
{
    public const DEFAULT_ROLE_NAME = 'Usuario RingCode';

    /**
     * Definición canónica de permisos del módulo Ring Code.
     *
     * @var array<string, array{name: string, description: string}>
     */
    public const PERMISSIONS = [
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

    /**
     * @return array<string, array{name: string, description: string}>
     */
    public static function all(): array
    {
        return self::PERMISSIONS;
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::PERMISSIONS);
    }
}
