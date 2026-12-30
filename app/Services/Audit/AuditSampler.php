<?php

declare(strict_types=1);

namespace App\Services\Audit;

class AuditSampler
{
    /**
     * @var (\Closure(): int)|null
     */
    private readonly ?\Closure $randomGenerator;

    /**
     * @param (\Closure(): int)|null $randomGenerator Generador inyectable (1..100) para pruebas deterministas.
     */
    public function __construct(?\Closure $randomGenerator = null)
    {
        $this->randomGenerator = $randomGenerator;
    }

    /**
     * Determina si una petición debe auditarse según el sampling_rate (1..100).
     *
     * Solo aplica muestreo a peticiones de solo lectura (GET/HEAD).
     * Todas las operaciones de mutación (POST, PUT, PATCH, DELETE, etc.) se auditan siempre al 100%.
     */
    public function shouldSample(int $samplingRate, string $httpMethod): bool
    {
        $method = strtoupper(trim($httpMethod));

        if ($method !== 'GET' && $method !== 'HEAD') {
            return true;
        }

        if ($samplingRate >= 100) {
            return true;
        }

        if ($samplingRate <= 0) {
            return false;
        }

        $roll = $this->randomGenerator !== null
            ? ($this->randomGenerator)()
            : random_int(1, 100);

        return $roll <= $samplingRate;
    }
}
