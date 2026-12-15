<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use Throwable;

class CertificadoRevocadoException extends FirmaElectronicaException
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        string $message = 'El certificado X.509 se encuentra revocado ante la Autoridad Certificadora.',
        string $codigoAuditable = 'certificado_revocado',
        array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $codigoAuditable, $metadatos, $code, $previous);
    }
}
