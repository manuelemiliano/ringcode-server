<?php

declare(strict_types=1);

namespace App\Enums\FirmaElectronica;

enum EstadoRevocacionCertificado: string
{
    case NO_VERIFICADO = 'no_verificado';
    case VIGENTE = 'vigente';
    case REVOCADO = 'revocado';
    case DESCONOCIDO = 'desconocido';

    /**
     * Etiqueta legible para interfaces administrativas y de usuario.
     */
    public function label(): string
    {
        return match ($this) {
            self::NO_VERIFICADO => 'No verificado',
            self::VIGENTE => 'Vigente (no revocado)',
            self::REVOCADO => 'Revocado',
            self::DESCONOCIDO => 'Desconocido',
        };
    }

    /**
     * Indica si el estado permite continuar con operaciones de firma bajo la política indicada.
     */
    public function esUtilizable(bool $failOpen = false): bool
    {
        return match ($this) {
            self::VIGENTE, self::NO_VERIFICADO => true,
            self::DESCONOCIDO => $failOpen,
            self::REVOCADO => false,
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
            static fn (self $estado): string => $estado->value,
            self::cases(),
        );
    }
}
