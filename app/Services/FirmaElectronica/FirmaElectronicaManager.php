<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaDriver;
use App\Contracts\FirmaElectronica\RevocacionVerifier;
use App\Contracts\FirmaElectronica\TimestampAuthority;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Services\FirmaElectronica\Drivers\LocalMockFirmaDriver;
use App\Services\FirmaElectronica\Drivers\OpenSslEfirmaDriver;
use App\Services\FirmaElectronica\Revocacion\HttpOcspCrlVerifier;
use App\Services\FirmaElectronica\Revocacion\NullRevocacionVerifier;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use App\Services\FirmaElectronica\Timestamp\NullTimestampAuthority;
use App\Services\FirmaElectronica\Timestamp\Rfc3161HttpTimestampAuthority;
use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class FirmaElectronicaManager
{
    /**
     * @var array<string, FirmaDriver>
     */
    private array $drivers = [];

    /**
     * @var array<string, Closure(Container): FirmaDriver>
     */
    private array $customCreators = [];

    /**
     * @var array<string, string>
     */
    private array $customLabels = [];

    public function __construct(
        private readonly Container $container,
        private readonly FirmaElectronicaConfigResolver $config,
    ) {}

    public function getDefaultDriver(): string
    {
        return $this->config->defaultDriver();
    }

    public function driver(?string $name = null): FirmaDriver
    {
        $driverName = $name !== null && trim($name) !== '' ? trim($name) : $this->getDefaultDriver();

        if (! isset($this->drivers[$driverName])) {
            $this->drivers[$driverName] = $this->createDriver($driverName);
        }

        return $this->drivers[$driverName];
    }

    /**
     * Registra un motor criptográfico personalizado (ej. desde un paquete consumidor).
     *
     * @param Closure(Container): FirmaDriver $creator
     */
    public function extend(string $driver, Closure $creator, ?string $label = null): self
    {
        $normalized = trim($driver);
        if ($normalized === '') {
            throw new InvalidArgumentException('El nombre del driver de firma electrónica no puede estar vacío.');
        }

        $this->customCreators[$normalized] = $creator;
        $this->customLabels[$normalized] = $label !== null && trim($label) !== '' ? trim($label) : $normalized;
        unset($this->drivers[$normalized]);

        return $this;
    }

    /**
     * Devuelve el catálogo de drivers disponibles para poblar selectores de la UI administrativa.
     *
     * @return array<string, string>
     */
    public function availableDrivers(): array
    {
        $available = [
            'openssl_efirma' => 'OpenSSL e.firma (SAT / X.509)',
        ];

        if (! app()->isProduction()) {
            $available['local_mock'] = 'Simulador Local (Solo desarrollo/pruebas)';
        }

        foreach ($this->customCreators as $key => $creator) {
            $available[$key] = $this->customLabels[$key] ?? $key;
        }

        return $available;
    }

    public function revocacionVerifier(?string $name = null): RevocacionVerifier
    {
        if (! $this->config->revocationEnabled()) {
            return $this->container->make(NullRevocacionVerifier::class);
        }

        $driver = $name ?? $this->config->revocationDriver() ?? 'http_ocsp_crl';

        return match ($driver) {
            'http_ocsp_crl' => $this->container->make(HttpOcspCrlVerifier::class),
            'null', '' => $this->container->make(NullRevocacionVerifier::class),
            default => throw new CertificadoInvalidoException(
                "El verificador de revocación '{$driver}' no está soportado.",
                'revocacion_driver_no_soportado',
            ),
        };
    }

    public function timestampAuthority(?string $name = null): TimestampAuthority
    {
        if (! $this->config->timestampEnabled()) {
            return $this->container->make(NullTimestampAuthority::class);
        }

        $driver = $name ?? $this->config->timestampDriver() ?? 'rfc3161_http';

        return match ($driver) {
            'rfc3161_http' => $this->container->make(Rfc3161HttpTimestampAuthority::class),
            'null', '' => $this->container->make(NullTimestampAuthority::class),
            default => throw new CertificadoInvalidoException(
                "El proveedor de sellado de tiempo '{$driver}' no está soportado.",
                'tsa_driver_no_soportado',
            ),
        };
    }

    private function createDriver(string $driverName): FirmaDriver
    {
        if (isset($this->customCreators[$driverName])) {
            return ($this->customCreators[$driverName])($this->container);
        }

        return match ($driverName) {
            'openssl_efirma' => new OpenSslEfirmaDriver($this->container->make(X509CertificateParser::class)),
            'local_mock' => new LocalMockFirmaDriver($this->container->make(X509CertificateParser::class)),
            default => throw new InvalidArgumentException("El driver de firma electrónica '{$driverName}' no existe."),
        };
    }
}
