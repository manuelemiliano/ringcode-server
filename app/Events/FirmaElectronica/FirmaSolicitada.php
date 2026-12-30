<?php

declare(strict_types=1);

namespace App\Events\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento despachado antes de iniciar operaciones criptográficas de firma.
 * Los listeners pueden validar precondiciones de dominio o abortar lanzando
 * una excepción controlada (p. ej. FirmaNoAutorizadaException).
 */
final class FirmaSolicitada
{
    use Dispatchable;

    public function __construct(
        public readonly FirmaSolicitudData $solicitud,
        public readonly string $contexto,
        public readonly FirmaActor $actor,
        public readonly Firmable $objetivo,
    ) {}
}
