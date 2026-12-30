<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\AuditPolicy;
use App\Services\Audit\AuditPolicyResolver;

class AuditPolicyObserver
{
    public function __construct(
        private readonly AuditPolicyResolver $resolver,
    ) {}

    public function saved(AuditPolicy $auditPolicy): void
    {
        $this->resolver->flushCache();
    }

    public function deleted(AuditPolicy $auditPolicy): void
    {
        $this->resolver->flushCache();
    }
}
