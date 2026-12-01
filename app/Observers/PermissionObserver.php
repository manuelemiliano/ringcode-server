<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Permission;
use App\Services\Audit\AuditPolicyResolver;
use Illuminate\Support\Facades\Cache;

class PermissionObserver
{
    public function __construct(
        private readonly AuditPolicyResolver $resolver,
    ) {}

    public function saved(Permission $permission): void
    {
        $this->invalidate($permission);
    }

    public function deleted(Permission $permission): void
    {
        $this->invalidate($permission);
    }

    private function invalidate(Permission $permission): void
    {
        Cache::forget("audit_check_{$permission->slug}");

        $originalSlug = $permission->getOriginal('slug');
        if (is_string($originalSlug) && $originalSlug !== '' && $originalSlug !== $permission->slug) {
            Cache::forget("audit_check_{$originalSlug}");
        }

        $this->resolver->flushCache();
    }
}
