<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\ConfiguracionSistema;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Support\Facades\Cache;

class ConfiguracionSistemaObserver
{
    /**
     * Claves de configuracion_sistema que impactan la política global de auditoría.
     *
     * @var list<string>
     */
    private const AUDIT_RELATED_KEYS = [
        'security_pii_fields',
        'security_log_retention_days',
    ];

    public function __construct(
        private readonly AuditPolicyResolver $resolver,
    ) {}

    public function saved(ConfiguracionSistema $config): void
    {
        $this->invalidate($config);
    }

    public function deleted(ConfiguracionSistema $config): void
    {
        $this->invalidate($config);
    }

    private function invalidate(ConfiguracionSistema $config): void
    {
        Cache::forget("sys_config_{$config->clave}");
        Cache::forget('global_site_config');

        if (
            str_starts_with($config->clave, 'audit_')
            || in_array($config->clave, self::AUDIT_RELATED_KEYS, true)
        ) {
            $this->resolver->flushCache();
        }

        if (str_starts_with($config->clave, 'firma_electronica_')) {
            app(FirmaElectronicaConfigResolver::class)->flushCache();
        }
    }
}
