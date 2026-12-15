<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

final readonly class DiagnosticoConexionData
{
    /**
     * @param array<string, mixed> $detalles
     */
    public function __construct(
        public bool $exitoso,
        public string $servicio,
        public string $endpoint,
        public ?int $httpStatus = null,
        public ?float $latenciaMs = null,
        public string $mensaje = '',
        public array $detalles = [],
    ) {}
}
