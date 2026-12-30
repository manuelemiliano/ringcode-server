<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\Data\SelloTiempoData;

/**
 * Contrato para autoridades de sellado de tiempo (TSA / RFC 3161 / PSC NOM-151).
 */
interface TimestampAuthority
{
    public function solicitarSello(
        string $hashDocumentoHex,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): SelloTiempoData;
}
