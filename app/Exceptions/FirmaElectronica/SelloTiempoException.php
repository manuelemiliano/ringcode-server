<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use Throwable;

class SelloTiempoException extends FirmaElectronicaException
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        string $message = 'No fue posible obtener o validar la constancia de sellado de tiempo (TSA).',
        string $codigoAuditable = 'sello_tiempo_error',
        array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $codigoAuditable, $metadatos, $code, $previous);
    }
}
