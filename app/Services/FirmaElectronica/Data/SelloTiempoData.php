<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use Carbon\CarbonImmutable;

final readonly class SelloTiempoData
{
    /**
     * @param array<string, mixed> $metadatos
     */
    public function __construct(
        public string $tokenBase64,
        public CarbonImmutable $selladoEn,
        public ?string $autoridad = null,
        public ?string $numeroSerieSello = null,
        public ?string $storagePath = null,
        public array $metadatos = [],
    ) {}
}
