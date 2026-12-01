<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditPolicyScope: string
{
    case Permission = 'permission';
    case Event = 'event';
    case Module = 'module';
    case Global = 'global';

    /**
     * Etiqueta legible para interfaces administrativas.
     */
    public function label(): string
    {
        return match ($this) {
            self::Permission => 'Permiso RBAC',
            self::Event => 'Evento Explícito',
            self::Module => 'Módulo',
            self::Global => 'Global',
        };
    }

    /**
     * Lista de valores válidos del enum.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $scope): string => $scope->value,
            self::cases(),
        );
    }
}
