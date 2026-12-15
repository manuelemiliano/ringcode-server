<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use Carbon\CarbonImmutable;

final readonly class FirmaResultadoData
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        public string $firmaBase64,
        public string $hashDocumento,
        public string $cadenaOriginal,
        public AlgoritmoFirma $algoritmo,
        public ModoFirmaElectronica $modo,
        public string $driver,
        public CertificadoInfoData $certificado,
        public CarbonImmutable $firmadoEn,
        public ?RevocacionResultadoData $revocacion = null,
        public ?SelloTiempoData $selloTiempo = null,
        public ?string $registroUuid = null,
        public ?int $registroId = null,
        public array $metadatos = [],
    ) {}
}
