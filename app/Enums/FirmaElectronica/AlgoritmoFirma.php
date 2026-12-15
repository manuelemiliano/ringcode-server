<?php

declare(strict_types=1);

namespace App\Enums\FirmaElectronica;

enum AlgoritmoFirma: string
{
    case SHA256 = 'SHA-256';
    case SHA384 = 'SHA-384';
    case SHA512 = 'SHA-512';

    /**
     * Constante de algoritmo compatible con funciones OpenSSL de PHP.
     */
    public function openSslAlgorithm(): int
    {
        return match ($this) {
            self::SHA256 => OPENSSL_ALGO_SHA256,
            self::SHA384 => OPENSSL_ALGO_SHA384,
            self::SHA512 => OPENSSL_ALGO_SHA512,
        };
    }

    /**
     * Nombre del algoritmo para funciones hash() / hash_hmac() de PHP.
     */
    public function hashAlgorithm(): string
    {
        return match ($this) {
            self::SHA256 => 'sha256',
            self::SHA384 => 'sha384',
            self::SHA512 => 'sha512',
        };
    }

    /**
     * Etiqueta legible para interfaces administrativas.
     */
    public function label(): string
    {
        return $this->value;
    }

    /**
     * Intenta resolver un algoritmo aceptando variantes con o sin guiones.
     */
    public static function tryFromNormalized(string $value): ?self
    {
        $normalized = strtoupper(trim($value));

        return match ($normalized) {
            'SHA-256', 'SHA256' => self::SHA256,
            'SHA-384', 'SHA384' => self::SHA384,
            'SHA-512', 'SHA512' => self::SHA512,
            default => null,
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
            static fn (self $algoritmo): string => $algoritmo->value,
            self::cases(),
        );
    }
}
