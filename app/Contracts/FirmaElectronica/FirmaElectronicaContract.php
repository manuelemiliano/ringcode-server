<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionResultadoData;
use Closure;

/**
 * Contrato principal del servicio de Firma Electrónica Avanzada de Mañutí.
 */
interface FirmaElectronicaContract
{
    public function firmar(FirmaSolicitudData $solicitud, CredencialesFirmaData $credenciales): FirmaResultadoData;

    public function previsualizarCertificado(string $contenidoCer): CertificadoInfoData;

    public function verificarRegistro(string $uuidOHash): FirmaVerificacionResultadoData;

    public function verificarFirmaExterna(FirmaVerificacionData $verificacion): FirmaVerificacionResultadoData;

    /**
     * @param Closure(FirmaActor, Firmable, array<string, mixed>): bool $callback
     */
    public function registerAuthorizer(string $contexto, Closure $callback): void;

    public function registerPostProcessor(string $contexto, FirmaPostProcessor|string $processor): void;
}
