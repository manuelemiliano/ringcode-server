<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use Throwable;

class IdentidadFirmanteNoCoincideException extends FirmaElectronicaException
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        string $message = 'La identidad del certificado (RFC/CURP) no coincide con el firmante autorizado.',
        string $codigoAuditable = 'rfc_no_coincide',
        array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $codigoAuditable, $metadatos, $code, $previous);
    }
}
