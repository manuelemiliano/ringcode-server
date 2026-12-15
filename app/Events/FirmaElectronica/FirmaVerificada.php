<?php

declare(strict_types=1);

namespace App\Events\FirmaElectronica;

use App\Models\FirmaElectronicaRegistro;
use App\Services\FirmaElectronica\Data\FirmaVerificacionResultadoData;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento despachado tras verificar una firma electrónica almacenada o externa.
 */
final class FirmaVerificada
{
    use Dispatchable;

    public function __construct(
        public readonly FirmaVerificacionResultadoData $resultado,
        public readonly ?FirmaElectronicaRegistro $registro = null,
    ) {}
}
