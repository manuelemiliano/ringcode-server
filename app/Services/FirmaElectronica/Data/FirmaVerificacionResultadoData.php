<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use Carbon\CarbonImmutable;

final readonly class FirmaVerificacionResultadoData
{
    /**
     * @param array<string, mixed> $detalles
     */
    public function __construct(
        public bool $valida,
        public bool $firmaCriptograficaValida,
        public bool $certificadoVigente,
        public EstadoRevocacionCertificado $estadoRevocacion,
        public CarbonImmutable $verificadoEn,
        public ?CertificadoInfoData $certificado = null,
        public ?string $mensaje = null,
        public ?string $registroUuid = null,
        public array $detalles = [],
    ) {}
}
