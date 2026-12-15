<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Revocacion;

use App\Contracts\FirmaElectronica\RevocacionVerifier;
use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\RevocacionResultadoData;
use Carbon\CarbonImmutable;

class NullRevocacionVerifier implements RevocacionVerifier
{
    public function verificar(CertificadoInfoData $certificado): RevocacionResultadoData
    {
        return new RevocacionResultadoData(
            estado: EstadoRevocacionCertificado::NO_VERIFICADO,
            verificadoEn: CarbonImmutable::now(),
            fuente: 'null',
            detalle: 'Verificación de revocación deshabilitada.',
        );
    }
}
