<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Contracts\FirmaElectronica\Firmable;
use App\Enums\FirmaElectronica\AlgoritmoFirma;

final readonly class FirmaPayloadData implements Firmable
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        public string $tipo,
        public string|int $id,
        public string $cadenaOriginal,
        public array $metadatos = [],
    ) {}

    public function firmableTipo(): string
    {
        return $this->tipo;
    }

    public function firmableId(): int|string
    {
        return $this->id;
    }

    public function firmableCadenaOriginal(): string
    {
        return $this->cadenaOriginal;
    }

    public function firmableHashDocumento(AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256): string
    {
        return hash($algoritmo->hashAlgorithm(), $this->cadenaOriginal);
    }

    /**
     * @return array<string, mixed>
     */
    public function firmableMetadatos(): array
    {
        return $this->metadatos;
    }
}
