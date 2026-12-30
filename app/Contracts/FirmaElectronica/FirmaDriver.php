<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use SensitiveParameter;

/**
 * Contrato para motores criptográficos de firma electrónica (ej. OpenSSL e.firma, HSM, mock local).
 */
interface FirmaDriver
{
    public function nombre(): string;

    public function parsearCertificado(string $contenidoCer): CertificadoInfoData;

    public function verificarCorrespondenciaLlave(
        string $certificadoContenido,
        #[SensitiveParameter] string $llaveContenido,
        #[SensitiveParameter] string $passphrase,
    ): bool;

    public function firmar(
        string $cadenaOriginal,
        CredencialesFirmaData $credenciales,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): FirmaResultadoData;

    public function verificarFirma(
        string $cadenaOriginal,
        string $firmaBase64,
        string $certificadoPem,
        AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
    ): bool;
}
