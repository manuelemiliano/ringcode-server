<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use Carbon\CarbonImmutable;

final readonly class RevocacionResultadoData
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        public EstadoRevocacionCertificado $estado,
        public CarbonImmutable $verificadoEn,
        public ?string $fuente = null,
        public ?string $detalle = null,
        public array $metadatos = [],
    ) {}
}
