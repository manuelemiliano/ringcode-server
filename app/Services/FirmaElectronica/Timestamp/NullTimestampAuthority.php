<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Timestamp;

use App\Contracts\FirmaElectronica\TimestampAuthority;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\Data\SelloTiempoData;
use Carbon\CarbonImmutable;

class NullTimestampAuthority implements TimestampAuthority
{
    public function solicitarSello(
        string $hashDocumentoHex,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): SelloTiempoData {
        return new SelloTiempoData(
            tokenBase64: '',
            selladoEn: CarbonImmutable::now(),
            autoridad: 'null',
            metadatos: ['habilitado' => false],
        );
    }
}
