<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AuditPolicyResolver
{
    public const CACHE_TAG = 'audit_policies';

    private const CACHE_VERSION_KEY = 'audit_policies_cache_version';

    /**
     * Resuelve la política efectiva siguiendo la jerarquía determinista:
     * 1. Evento explícito (event_key) o Permiso RBAC (permission_slug).
     * 2. Módulo (module explícito o inferido desde permissions.module).
     * 3. Política Global activa en audit_policies o Política Global por Defecto en configuracion_sistema.
     */
    public function resolve(
        ?string $permissionSlug = null,
        ?string $module = null,
        ?string $eventKey = null,
    ): ResolvedAuditPolicy {
        $normalizedPermission = $this->normalizeIdentifier($permissionSlug);
        $normalizedModule = $this->normalizeIdentifier($module);
        $normalizedEvent = $this->normalizeIdentifier($eventKey);

        $cacheKey = $this->buildResolutionCacheKey($normalizedPermission, $normalizedModule, $normalizedEvent);

        $cached = $this->remember($cacheKey, function () use ($normalizedPermission, $normalizedModule, $normalizedEvent): array {
            return $this->resolveUncached($normalizedPermission, $normalizedModule, $normalizedEvent)->toArray();
        });

        return ResolvedAuditPolicy::fromArray($cached);
    }

    /**
     * Atajo semántico para resolver por permiso RBAC.
     */
    public function resolveForPermission(string $permissionSlug, ?string $module = null): ResolvedAuditPolicy
    {
        return $this->resolve(permissionSlug: $permissionSlug, module: $module);
    }

    /**
     * Atajo semántico para resolver por evento explícito (ej. auditar:intento_login).
     */
    public function resolveForEvent(string $eventKey, ?string $module = null): ResolvedAuditPolicy
    {
        return $this->resolve(module: $module, eventKey: $eventKey);
    }

    /**
     * Atajo semántico para resolver por módulo.
     */
    public function resolveForModule(string $module): ResolvedAuditPolicy
    {
        return $this->resolve(module: $module);
    }

    /**
     * Resuelve la política global por defecto.
     */
    public function resolveGlobal(): ResolvedAuditPolicy
    {
        return $this->resolve();
    }

    /**
     * Invalida toda la caché de políticas de auditoría usando Cache::tags(['audit_policies']).
     */
    public function flushCache(): void
    {
        $store = $this->cacheRepository();

        if ($this->supportsTags($store)) {
            $store->tags([$this->cacheTag()])->flush();

            return;
        }

        $current = $store->get(self::CACHE_VERSION_KEY, 1);
        $nextVersion = is_numeric($current) ? ((int) $current) + 1 : 2;
        $store->forever(self::CACHE_VERSION_KEY, $nextVersion);
    }

    /**
     * Ejecuta la resolución determinista contra la base de datos y configuracion_sistema.
     */
    private function resolveUncached(
        ?string $permissionSlug,
        ?string $module,
        ?string $eventKey,
    ): ResolvedAuditPolicy {
        $resolvedModule = $module;
        if ($resolvedModule === null && $permissionSlug !== null) {
            $resolvedModule = $this->lookupPermissionModule($permissionSlug);
        }

        if ($this->auditPoliciesTableExists()) {
            // 1a. Regla específica por Evento explícito (mayor precedencia si ambos están presentes)
            if ($eventKey !== null) {
                $eventCandidates = $this->eventKeyCandidates($eventKey);
                $eventPolicy = AuditPolicy::query()
                    ->active()
                    ->where('scope_type', AuditPolicyScope::Event->value)
                    ->whereIn('event_key', $eventCandidates)
                    ->orderByRaw('CASE WHEN event_key = ? THEN 0 ELSE 1 END', [$eventKey])
                    ->orderByDesc('priority')
                    ->orderBy('id')
                    ->first();

                if ($eventPolicy instanceof AuditPolicy) {
                    return $this->hydrateFromModel($eventPolicy, AuditPolicyScope::Event->value, $permissionSlug, $resolvedModule, $eventKey);
                }
            }

            // 1b. Regla específica por Permiso RBAC
            if ($permissionSlug !== null) {
                $permissionPolicy = AuditPolicy::query()
                    ->active()
                    ->forPermission($permissionSlug)
                    ->orderByDesc('priority')
                    ->orderBy('id')
                    ->first();

                if ($permissionPolicy instanceof AuditPolicy) {
                    return $this->hydrateFromModel($permissionPolicy, AuditPolicyScope::Permission->value, $permissionSlug, $resolvedModule, $eventKey);
                }
            }

            // 2. Regla por Módulo
            if ($resolvedModule !== null) {
                $modulePolicy = AuditPolicy::query()
                    ->active()
                    ->forModule($resolvedModule)
                    ->orderByDesc('priority')
                    ->orderBy('id')
                    ->first();

                if ($modulePolicy instanceof AuditPolicy) {
                    return $this->hydrateFromModel($modulePolicy, AuditPolicyScope::Module->value, $permissionSlug, $resolvedModule, $eventKey);
                }
            }

            // 3a. Política Global explícita en la tabla audit_policies (si existe alguna activa)
            $globalPolicy = AuditPolicy::query()
                ->active()
                ->globalScope()
                ->orderByDesc('priority')
                ->orderBy('id')
                ->first();

            if ($globalPolicy instanceof AuditPolicy) {
                return $this->hydrateFromModel($globalPolicy, 'global_policy', $permissionSlug, $resolvedModule, $eventKey);
            }
        }

        // 3b. Política Global por Defecto desde configuracion_sistema (con respaldo en config/audit.php)
        return $this->buildGlobalConfigPolicy($permissionSlug, $resolvedModule, $eventKey);
    }

    /**
     * Convierte un registro Eloquent AuditPolicy en el DTO inmutable ResolvedAuditPolicy.
     */
    private function hydrateFromModel(
        AuditPolicy $policy,
        string $source,
        ?string $permissionSlug,
        ?string $module,
        ?string $eventKey,
    ): ResolvedAuditPolicy {
        $globalPii = $this->getGlobalPiiFields();
        $policyMasked = ResolvedAuditPolicy::normalizeStringList($policy->masked_fields);

        $maskedFields = $policy->inherit_global_pii
            ? array_values(array_unique(array_merge($globalPii, $policyMasked)))
            : $policyMasked;

        $denylist = $policy->denylist === null
            ? $this->getGlobalDefaultDenylist()
            : ResolvedAuditPolicy::normalizeStringList($policy->denylist);

        $retentionDays = ($policy->retention_days !== null && $policy->retention_days > 0)
            ? $policy->retention_days
            : $this->getGlobalRetentionDays();

        $captureMode = $policy->capture_mode;

        return new ResolvedAuditPolicy(
            policyId: $policy->id,
            source: $source,
            policyName: $policy->name,
            auditable: $policy->is_auditable,
            captureMode: $captureMode,
            allowlist: ResolvedAuditPolicy::normalizeStringList($policy->allowlist),
            denylist: $denylist,
            maskedFields: $maskedFields,
            samplingRate: max(1, min(100, $policy->sampling_rate)),
            retentionDays: $retentionDays,
            legalHoldDefault: $policy->legal_hold_default,
            permissionSlug: $policy->permission_slug ?? $permissionSlug,
            module: $policy->module ?? $module,
            eventKey: $policy->event_key ?? $eventKey,
        );
    }

    /**
     * Construye la política global por defecto desde configuracion_sistema y config/audit.php.
     */
    private function buildGlobalConfigPolicy(
        ?string $permissionSlug,
        ?string $module,
        ?string $eventKey,
    ): ResolvedAuditPolicy {
        $defaultEnabled = (bool) config('audit.defaults.enabled', true);
        $rawEnabled = $this->getSystemConfig('audit_enabled', $defaultEnabled);
        $enabled = is_bool($rawEnabled)
            ? $rawEnabled
            : filter_var($rawEnabled, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $defaultEnabled;

        $configDefaultMode = config('audit.defaults.capture_mode', AuditCaptureMode::PayloadFiltered->value);
        $fallbackMode = is_string($configDefaultMode)
            ? (AuditCaptureMode::tryFrom($configDefaultMode) ?? AuditCaptureMode::PayloadFiltered)
            : AuditCaptureMode::PayloadFiltered;

        $rawCaptureMode = $this->getSystemConfig('audit_default_capture_mode', $fallbackMode->value);
        $captureMode = is_string($rawCaptureMode)
            ? (AuditCaptureMode::tryFrom($rawCaptureMode) ?? $fallbackMode)
            : $fallbackMode;

        $configDefaultSampling = config('audit.defaults.sampling_rate', 100);
        $fallbackSampling = is_numeric($configDefaultSampling) ? (int) $configDefaultSampling : 100;
        $rawSampling = $this->getSystemConfig('audit_default_sampling_rate', $fallbackSampling);
        $samplingRate = is_numeric($rawSampling)
            ? max(1, min(100, (int) $rawSampling))
            : max(1, min(100, $fallbackSampling));

        return new ResolvedAuditPolicy(
            policyId: null,
            source: 'global_config',
            policyName: 'Política Global por Defecto',
            auditable: $enabled,
            captureMode: $captureMode,
            allowlist: [],
            denylist: $this->getGlobalDefaultDenylist(),
            maskedFields: $this->getGlobalPiiFields(),
            samplingRate: $samplingRate,
            retentionDays: $this->getGlobalRetentionDays(),
            legalHoldDefault: false,
            permissionSlug: $permissionSlug,
            module: $module,
            eventKey: $eventKey,
        );
    }

    /**
     * Busca el módulo asociado a un slug de permiso en la tabla permissions.
     */
    private function lookupPermissionModule(string $permissionSlug): ?string
    {
        if (! Schema::hasTable('permissions')) {
            return null;
        }

        $rawModule = Permission::query()
            ->where('slug', $permissionSlug)
            ->value('module');

        return is_string($rawModule) ? $this->normalizeIdentifier($rawModule) : null;
    }

    /**
     * @return list<string>
     */
    private function getGlobalPiiFields(): array
    {
        $rawPii = $this->getSystemConfig('security_pii_fields', []);

        return ResolvedAuditPolicy::normalizeStringList($rawPii);
    }

    /**
     * @return list<string>
     */
    private function getGlobalDefaultDenylist(): array
    {
        $fallback = ResolvedAuditPolicy::normalizeStringList(config('audit.defaults.denylist', []));
        $raw = $this->getSystemConfig('audit_default_denylist', $fallback);

        return ResolvedAuditPolicy::normalizeStringList($raw);
    }

    private function getGlobalRetentionDays(): int
    {
        $configDefault = config('audit.defaults.retention_days', 1825);
        $fallback = is_numeric($configDefault) ? max(1, (int) $configDefault) : 1825;

        $raw = $this->getSystemConfig('security_log_retention_days', $fallback);

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : $fallback;
    }

    private function getSystemConfig(string $key, mixed $default): mixed
    {
        if (! Schema::hasTable('configuracion_sistema')) {
            return $default;
        }

        return ConfiguracionSistema::getValor($key, $default);
    }

    private function auditPoliciesTableExists(): bool
    {
        return Schema::hasTable('audit_policies');
    }

    private function normalizeIdentifier(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Permite coincidir tanto con 'intento_login' como con 'auditar:intento_login'.
     *
     * @return list<string>
     */
    private function eventKeyCandidates(string $eventKey): array
    {
        if (str_starts_with($eventKey, 'auditar:')) {
            $stripped = substr($eventKey, strlen('auditar:'));

            return $stripped !== '' ? [$eventKey, $stripped] : [$eventKey];
        }

        return [$eventKey, 'auditar:' . $eventKey];
    }

    private function buildResolutionCacheKey(?string $permissionSlug, ?string $module, ?string $eventKey): string
    {
        $signature = implode('|', [
            'p=' . ($permissionSlug ?? ''),
            'm=' . ($module ?? ''),
            'e=' . ($eventKey ?? ''),
        ]);

        return 'audit_policy:resolved:' . hash('sha256', $signature);
    }

    /**
     * @param \Closure(): array<string, mixed> $callback
     * @return array<string, mixed>
     */
    private function remember(string $key, \Closure $callback): array
    {
        $store = $this->cacheRepository();
        $ttl = $this->cacheTtl();

        if ($this->supportsTags($store)) {
            return $store->tags([$this->cacheTag()])->remember($key, $ttl, $callback);
        }

        $rawVersion = $store->get(self::CACHE_VERSION_KEY, 1);
        $version = is_numeric($rawVersion) ? (int) $rawVersion : 1;
        $versionedKey = "v{$version}:{$key}";

        return $store->remember($versionedKey, $ttl, $callback);
    }

    private function cacheRepository(): CacheRepository
    {
        $configuredStore = config('audit.cache.store');

        if (is_string($configuredStore) && $configuredStore !== '') {
            return Cache::store($configuredStore);
        }

        return Cache::store();
    }

    private function supportsTags(CacheRepository $repository): bool
    {
        return $repository instanceof \Illuminate\Cache\Repository
            && $repository->getStore() instanceof TaggableStore;
    }

    private function cacheTag(): string
    {
        $tag = config('audit.cache.tag', self::CACHE_TAG);

        return is_string($tag) && $tag !== '' ? $tag : self::CACHE_TAG;
    }

    private function cacheTtl(): int
    {
        $ttl = config('audit.cache.ttl', 3600);

        return is_numeric($ttl) && (int) $ttl > 0 ? (int) $ttl : 3600;
    }
}
