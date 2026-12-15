<?php

declare(strict_types=1);

namespace App\Enums\FirmaElectronica;

enum ModoFirmaElectronica: string
{
    case SERVIDOR = 'servidor';
    case CLIENTE = 'cliente';

    /**
     * Etiqueta legible para interfaces administrativas y de usuario.
     */
    public function label(): string
    {
        return match ($this) {
            self::SERVIDOR => 'Firma en Servidor (efímera en memoria)',
            self::CLIENTE => 'Firma en Cliente (WebCrypto / Zero-Knowledge)',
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
            static fn (self $modo): string => $modo->value,
            self::cases(),
        );
    }
}
