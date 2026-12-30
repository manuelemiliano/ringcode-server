<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use Throwable;

class FirmaInvalidaException extends FirmaElectronicaException
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        string $message = 'La firma electrónica no es criptográficamente válida para el documento indicado.',
        string $codigoAuditable = 'firma_invalida',
        array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $codigoAuditable, $metadatos, $code, $previous);
    }
}
