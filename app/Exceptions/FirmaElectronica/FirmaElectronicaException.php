<?php

declare(strict_types=1);

namespace App\Exceptions\FirmaElectronica;

use RuntimeException;
use Throwable;

abstract class FirmaElectronicaException extends RuntimeException
{
    /**
     * @param array<string, mixed> $metadatos Metadatos seguros (sin secretos) para auditoría y evento FirmaFallida.
     */
    public function __construct(
        string $message,
        protected readonly string $codigoAuditable = 'firma_electronica_error',
        protected readonly array $metadatos = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Código estable para auditoría, respuestas HTTP y evento FirmaFallida.
     */
    public function codigoAuditable(): string
    {
        return $this->codigoAuditable;
    }

    /**
     * Metadatos no sensibles asociados al fallo.
     *
     * @return array<string, mixed>
     */
    public function metadatos(): array
    {
        return $this->metadatos;
    }

    /**
     * Código de estado HTTP sugerido para controladores.
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
