<?php

declare(strict_types=1);

namespace App\Services\Audit;

final readonly class SanitizationResult
{
    /**
     * @param array<string, mixed> $data
     * @param list<string> $redactedFields
     * @param list<string> $excludedFields
     */
    public function __construct(
        public array $data,
        public array $redactedFields = [],
        public array $excludedFields = [],
    ) {}
}
