<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditCaptureMode: string
{
    case MetadataOnly = 'metadata_only';
    case PayloadFiltered = 'payload_filtered';
    case DiffAntesDespues = 'diff_antes_despues';
    case FullSanitized = 'full_sanitized';

    /**
     * Etiqueta legible para interfaces administrativas.
     */
    public function label(): string
    {
        return match ($this) {
            self::MetadataOnly => 'Solo Metadatos',
            self::PayloadFiltered => 'Payload Filtrado',
            self::DiffAntesDespues => 'Antes y Después (Diff)',
            self::FullSanitized => 'Completo Sanitizado',
        };
    }

    /**
     * Indica si el modo requiere captura de snapshot antes/después.
     */
    public function requiresDiff(): bool
    {
        return $this === self::DiffAntesDespues || $this === self::FullSanitized;
    }

    /**
     * Indica si el modo captura datos de entrada (payload).
     */
    public function capturesPayload(): bool
    {
        return $this === self::PayloadFiltered || $this === self::FullSanitized;
    }

    /**
     * Lista de valores válidos del enum.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $mode): string => $mode->value,
            self::cases(),
        );
    }
}
