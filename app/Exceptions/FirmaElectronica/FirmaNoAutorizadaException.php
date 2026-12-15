<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use Throwable;

class FirmaNoAutorizadaException extends FirmaElectronicaException
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        string $message = 'El actor no está autorizado para realizar esta operación de firma electrónica.',
        string $codigoAuditable = 'no_autorizado',
        array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $codigoAuditable, $metadatos, $code, $previous);
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
