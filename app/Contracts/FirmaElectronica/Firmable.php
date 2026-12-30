<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;

/**
 * Contrato para cualquier entidad de dominio o payload capaz de ser firmado electrónicamente.
 */
interface Firmable
{
    public function firmableTipo(): string;

    public function firmableId(): int|string;

    public function firmableCadenaOriginal(): string;

    public function firmableHashDocumento(AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256): string;

    /**
     * @return array<string, mixed>
     */
    public function firmableMetadatos(): array;
}
