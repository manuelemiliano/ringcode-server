<?php

declare(strict_types=1);

namespace App\Services\Audit;

final readonly class AuditDiffResult
{
    /**
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $despues
     * @param list<string> $camposModificados
     * @param list<string> $redactedFields
     * @param list<array{tipo: string, id: int|string|null, evento: string}> $entidades
     */
    public function __construct(
        public array $antes = [],
        public array $despues = [],
        public array $camposModificados = [],
        public array $redactedFields = [],
        public array $entidades = [],
    ) {}

    public function hasChanges(): bool
    {
        return $this->camposModificados !== [] || $this->antes !== [] || $this->despues !== [];
    }
}
