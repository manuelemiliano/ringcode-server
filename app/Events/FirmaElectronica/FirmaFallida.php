<?php

declare(strict_types=1);

namespace App\Events\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaActor;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento despachado cuando falla un proceso de firma electrónica.
 * Nunca transporta credenciales privadas ni contraseñas.
 */
final class FirmaFallida
{
    use Dispatchable;

    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        public readonly string $contexto,
        public readonly FirmaActor $actor,
        public readonly string $codigoMotivo,
        public readonly string $mensajeAuditable,
        public readonly array $metadatos = [],
    ) {}
}
