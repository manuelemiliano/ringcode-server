<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Models\ConfiguracionSistema;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

class FirmaElectronicaConfigResolver
{
    public const CATEGORIA = 'Firma Electrónica';

    public const CACHE_KEY = 'firma_electronica_resolved_config';

    private const CACHE_TTL_SECONDS = 3600;

    /**
     * Claves de configuracion_sistema que almacenan secretos cifrados con Crypt.
     *
     * @var list<string>
     */
    private const SECRET_KEYS = [
        'firma_electronica_tsa_password',
        'firma_electronica_ca_api_token',
    ];

    public function isEnabled(): bool
    {
        return $this->getBool('firma_electronica_enabled', (bool) config('firma_electronica.enabled', true));
    }

    public function defaultDriver(): string
    {
        return $this->getString(
            'firma_electronica_driver',
            $this->stringFromConfig('firma_electronica.default', 'openssl_efirma'),
        );
    }

    public function requireRfcMatch(): bool
    {
        return $this->getBool('firma_electronica_require_rfc_match', (bool) config('firma_electronica.policies.require_rfc_match', true));
    }

    public function requireCurpMatch(): bool
    {
        return $this->getBool('firma_electronica_require_curp_match', (bool) config('firma_electronica.policies.require_curp_match', false));
    }

    public function verifyCaChain(): bool
    {
        return $this->getBool('firma_electronica_verify_ca_chain', (bool) config('firma_electronica.policies.verify_ca_chain', false));
    }

    public function caBundlePath(): ?string
    {
        return $this->getNullableString('firma_electronica_ca_bundle_path', $this->nullableConfigString('firma_electronica.policies.ca_bundle_path'));
    }

    public function certificadoAlertaVencimientoDias(): int
    {
        return max(0, $this->getInt(
            'firma_electronica_certificado_alerta_vencimiento_dias',
            $this->intFromConfig('firma_electronica.policies.certificado_alerta_vencimiento_dias', 30),
        ));
    }

    public function defaultAlgorithm(): AlgoritmoFirma
    {
        $raw = $this->getString(
            'firma_electronica_default_algorithm',
            $this->stringFromConfig('firma_electronica.policies.default_algorithm', AlgoritmoFirma::SHA256->value),
        );

        return AlgoritmoFirma::tryFromNormalized($raw) ?? AlgoritmoFirma::SHA256;
    }

    /**
     * @return list<AlgoritmoFirma>
     */
    public function allowedAlgorithms(): array
    {
        $rawList = $this->getArray(
            'firma_electronica_allowed_algorithms',
            $this->stringListFromConfig('firma_electronica.policies.allowed_algorithms', AlgoritmoFirma::values()),
        );

        $resolved = [];
        foreach ($rawList as $item) {
            $algo = AlgoritmoFirma::tryFromNormalized($item);
            if ($algo !== null && ! in_array($algo, $resolved, true)) {
                $resolved[] = $algo;
            }
        }

        return $resolved !== [] ? $resolved : [AlgoritmoFirma::SHA256];
    }

    public function allowServerSideMode(): bool
    {
        return $this->getBool('firma_electronica_allow_server_side_mode', (bool) config('firma_electronica.policies.allow_server_side_mode', true));
    }

    public function allowClientSideMode(): bool
    {
        return $this->getBool('firma_electronica_allow_client_side_mode', (bool) config('firma_electronica.policies.allow_client_side_mode', true));
    }

    public function isModoPermitido(ModoFirmaElectronica $modo): bool
    {
        return match ($modo) {
            ModoFirmaElectronica::SERVIDOR => $this->allowServerSideMode(),
            ModoFirmaElectronica::CLIENTE => $this->allowClientSideMode(),
        };
    }

    public function revocationEnabled(): bool
    {
        return $this->getBool('firma_electronica_revocation_enabled', (bool) config('firma_electronica.policies.revocation.enabled', false));
    }

    public function revocationDriver(): ?string
    {
        return $this->getNullableString('firma_electronica_revocation_driver', $this->nullableConfigString('firma_electronica.policies.revocation.driver'));
    }

    public function ocspUrl(): ?string
    {
        return $this->getNullableString('firma_electronica_ocsp_url', $this->nullableConfigString('firma_electronica.policies.revocation.ocsp_url'));
    }

    public function crlUrl(): ?string
    {
        return $this->getNullableString('firma_electronica_crl_url', $this->nullableConfigString('firma_electronica.policies.revocation.crl_url'));
    }

    public function caApiToken(): ?string
    {
        return $this->getSecret('firma_electronica_ca_api_token', $this->nullableConfigString('firma_electronica.policies.revocation.ca_api_token'));
    }

    public function revocationFailOpen(): bool
    {
        return $this->getBool('firma_electronica_revocation_fail_open', (bool) config('firma_electronica.policies.revocation.fail_open', false));
    }

    public function revocationTimeoutSeconds(): int
    {
        return max(1, $this->getInt(
            'firma_electronica_revocation_timeout_seconds',
            $this->intFromConfig('firma_electronica.policies.revocation.timeout_seconds', 10),
        ));
    }

    public function revocationCacheTtlSeconds(): int
    {
        return max(0, $this->getInt(
            'firma_electronica_revocation_cache_ttl_seconds',
            $this->intFromConfig('firma_electronica.policies.revocation.cache_ttl_seconds', 3600),
        ));
    }

    public function revocationCacheStore(): ?string
    {
        return $this->nullableConfigString('firma_electronica.policies.revocation.cache_store');
    }

    public function timestampEnabled(): bool
    {
        return $this->getBool('firma_electronica_timestamp_enabled', (bool) config('firma_electronica.policies.timestamp.enabled', false));
    }

    public function timestampRequired(): bool
    {
        return $this->getBool('firma_electronica_timestamp_required', (bool) config('firma_electronica.policies.timestamp.required', false));
    }

    public function timestampDriver(): ?string
    {
        return $this->getNullableString('firma_electronica_timestamp_driver', $this->nullableConfigString('firma_electronica.policies.timestamp.driver'));
    }

    public function tsaUrl(): ?string
    {
        return $this->getNullableString('firma_electronica_tsa_url', $this->nullableConfigString('firma_electronica.policies.timestamp.tsa_url'));
    }

    public function tsaUsername(): ?string
    {
        return $this->getNullableString('firma_electronica_tsa_username', $this->nullableConfigString('firma_electronica.policies.timestamp.tsa_username'));
    }

    public function tsaPassword(): ?string
    {
        return $this->getSecret('firma_electronica_tsa_password', $this->nullableConfigString('firma_electronica.policies.timestamp.tsa_password'));
    }

    public function timestampTimeoutSeconds(): int
    {
        return max(1, $this->getInt(
            'firma_electronica_timestamp_timeout_seconds',
            $this->intFromConfig('firma_electronica.policies.timestamp.timeout_seconds', 15),
        ));
    }

    public function storageDisk(): string
    {
        return $this->stringFromConfig('firma_electronica.storage.disk', 's3');
    }

    public function storageBaseDir(): string
    {
        return trim($this->stringFromConfig('firma_electronica.storage.base_dir', 'firma-electronica'), '/');
    }

    public function maxCertSizeKb(): int
    {
        return max(1, $this->intFromConfig('firma_electronica.storage.max_cert_size_kb', 512));
    }

    public function maxCaBundleSizeKb(): int
    {
        return max(1, $this->intFromConfig('firma_electronica.storage.max_ca_bundle_size_kb', 2048));
    }

    public function storeUserCertificates(): bool
    {
        return $this->getBool('firma_electronica_store_user_certificates', (bool) config('firma_electronica.storage.store_user_certificates', true));
    }

    public function storeTimestampTokens(): bool
    {
        return $this->getBool('firma_electronica_store_timestamp_tokens', (bool) config('firma_electronica.storage.store_timestamp_tokens', false));
    }

    /**
     * Cifra un secreto para ser persistido de forma segura en configuracion_sistema.
     */
    public function encryptSecret(?string $plainValue): string
    {
        if ($plainValue === null || $plainValue === '') {
            return '';
        }

        return Crypt::encryptString($plainValue);
    }

    /**
     * Invalida la caché de configuración de Firma Electrónica.
     */
    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{valor: ?string, tipo_dato: string}>
     */
    private function loadDatabaseValues(): array
    {
        /** @var array<string, array{valor: ?string, tipo_dato: string}> $rows */
        $rows = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            try {
                if (! Schema::hasTable('configuracion_sistema')) {
                    return [];
                }

                $records = ConfiguracionSistema::query()
                    ->where('clave', 'like', 'firma_electronica_%')
                    ->get(['clave', 'valor', 'tipo_dato']);

                $mapped = [];
                foreach ($records as $record) {
                    $mapped[$record->clave] = [
                        'valor' => $record->valor,
                        'tipo_dato' => $record->tipo_dato,
                    ];
                }

                return $mapped;
            } catch (Throwable) {
                return [];
            }
        });

        return $rows;
    }

    private function getBool(string $key, bool $default): bool
    {
        $rows = $this->loadDatabaseValues();
        if (! array_key_exists($key, $rows)) {
            return $default;
        }

        $val = $rows[$key]['valor'];
        if ($val === null || $val === '') {
            return $default;
        }

        return in_array(strtolower(trim($val)), ['true', '1', 'yes', 'si', 'on'], true);
    }

    private function getInt(string $key, int $default): int
    {
        $rows = $this->loadDatabaseValues();
        if (! array_key_exists($key, $rows)) {
            return $default;
        }

        $val = $rows[$key]['valor'];
        if ($val === null || trim($val) === '' || ! is_numeric($val)) {
            return $default;
        }

        return (int) $val;
    }

    private function getString(string $key, string $default): string
    {
        $rows = $this->loadDatabaseValues();
        if (! array_key_exists($key, $rows)) {
            return $default;
        }

        $val = $rows[$key]['valor'];
        if ($val === null || trim($val) === '') {
            return $default;
        }

        return trim($val);
    }

    private function getNullableString(string $key, ?string $default): ?string
    {
        $rows = $this->loadDatabaseValues();
        if (! array_key_exists($key, $rows)) {
            return $default;
        }

        $val = $rows[$key]['valor'];
        if ($val === null || trim($val) === '') {
            return $default;
        }

        return trim($val);
    }

    private function getSecret(string $key, ?string $default): ?string
    {
        $raw = $this->getNullableString($key, null);
        if ($raw === null) {
            return $default;
        }

        if (in_array($key, self::SECRET_KEYS, true)) {
            try {
                return Crypt::decryptString($raw);
            } catch (DecryptException) {
                return $raw;
            }
        }

        return $raw;
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    private function getArray(string $key, array $default): array
    {
        $rows = $this->loadDatabaseValues();
        if (! array_key_exists($key, $rows)) {
            return $default;
        }

        $val = $rows[$key]['valor'];
        if ($val === null || trim($val) === '') {
            return $default;
        }

        $decoded = json_decode($val, true);
        if (! is_array($decoded)) {
            return $default;
        }

        $result = [];
        foreach ($decoded as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[] = trim($item);
            }
        }

        return $result !== [] ? $result : $default;
    }

    private function nullableConfigString(string $configKey): ?string
    {
        $value = config($configKey);
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function stringFromConfig(string $configKey, string $default): string
    {
        $value = config($configKey);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    private function intFromConfig(string $configKey, int $default): int
    {
        $value = config($configKey);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    private function stringListFromConfig(string $configKey, array $default): array
    {
        $value = config($configKey);
        if (! is_array($value)) {
            return $default;
        }

        $list = [];
        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $list[] = trim($item);
            }
        }

        return $list !== [] ? $list : $default;
    }
}
