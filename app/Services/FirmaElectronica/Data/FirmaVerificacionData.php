<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\AlgoritmoFirma;

final readonly class FirmaVerificacionData
{
    public function __construct(
        public string $cadenaOriginal,
        public string $firmaBase64,
        public string $certificadoPem,
        public AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256,
        public bool $verificarRevocacion = false,
        public bool $verificarCadenaCa = false,
    ) {}
}
