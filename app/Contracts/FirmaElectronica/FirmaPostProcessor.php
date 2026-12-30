<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;

/**
 * Contrato para post-procesadores registrados por contexto tras una firma exitosa
 * (ej. estampado PAdES, congelamiento de artefacto o notificación).
 */
interface FirmaPostProcessor
{
    public function procesar(
        FirmaResultadoData $resultado,
        Firmable|FirmaPayloadData $objetivo,
        FirmaSolicitudData $solicitud,
    ): void;
}
