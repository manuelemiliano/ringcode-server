<?php

declare(strict_types=1);

namespace App\Events\FirmaElectronica;

use App\Contracts\FirmaElectronica\Firmable;
use App\Models\FirmaElectronicaRegistro;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento despachado tras persistir la evidencia de firma electrónica y ejecutar
 * los post-procesadores registrados para el contexto.
 */
final class DocumentoFirmado
{
    use Dispatchable;

    public function __construct(
        public readonly FirmaElectronicaRegistro $registro,
        public readonly Firmable $objetivo,
        public readonly string $contexto,
        public readonly FirmaResultadoData $resultado,
    ) {}
}
