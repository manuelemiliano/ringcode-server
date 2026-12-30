<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\RevocacionResultadoData;

/**
 * Contrato para verificadores de revocación ante Autoridad Certificadora (OCSP / CRL).
 */
interface RevocacionVerifier
{
    public function verificar(CertificadoInfoData $certificado): RevocacionResultadoData;
}
