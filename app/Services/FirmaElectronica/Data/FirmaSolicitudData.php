<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Enums\FirmaElectronica\AlgoritmoFirma;

final readonly class FirmaSolicitudData
{
    /**
     * @param array<string, mixed> $opciones
     */
    public function __construct(
        public string $contexto,
        public FirmaActor $actor,
        public Firmable $objetivo,
        public AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
        public ?string $driver = null,
        public ?string $ip = null,
        public ?string $userAgent = null,
        public array $opciones = [],
    ) {}
}
