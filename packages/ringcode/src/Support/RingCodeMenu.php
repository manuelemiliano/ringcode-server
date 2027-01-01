<?php

declare(strict_types=1);

namespace RingCode\Support;

final class RingCodeMenu
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function items(): array
    {
        return [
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
                'title' => 'Visitantes Bloqueados',
                'icon' => 'ki-shield-cross',
                'route' => 'ringcode.blocked-callers.index',
                'active_prefixes' => ['ringcode.blocked-callers'],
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
