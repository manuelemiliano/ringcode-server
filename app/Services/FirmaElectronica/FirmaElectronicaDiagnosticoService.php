<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Services\FirmaElectronica\Data\DiagnosticoConexionData;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use Illuminate\Support\Facades\Http;
use Throwable;

class FirmaElectronicaDiagnosticoService
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly FirmaElectronicaStorageService $storage,
    ) {}

    public function probarMinio(): DiagnosticoConexionData
    {
        return $this->storage->verificarConectividadMinio();
    }

    public function probarCaRevocacion(): DiagnosticoConexionData
    {
        $endpoint = $this->config->ocspUrl() ?? $this->config->crlUrl();
        if ($endpoint === null || $endpoint === '') {
            return new DiagnosticoConexionData(
                exitoso: false,
                servicio: 'ca_revocacion',
                endpoint: '',
                mensaje: 'No se ha configurado ningún endpoint OCSP ni CRL.',
            );
        }

        return $this->probeHttpEndpoint('ca_revocacion', $endpoint, $this->config->revocationTimeoutSeconds());
    }

    public function probarTsa(): DiagnosticoConexionData
    {
        $endpoint = $this->config->tsaUrl();
        if ($endpoint === null || $endpoint === '') {
            return new DiagnosticoConexionData(
                exitoso: false,
                servicio: 'tsa',
                endpoint: '',
                mensaje: 'No se ha configurado la URL del servidor TSA.',
            );
        }

        return $this->probeHttpEndpoint('tsa', $endpoint, $this->config->timestampTimeoutSeconds());
    }

    /**
     * @return array<string, DiagnosticoConexionData>
     */
    public function probarTodo(): array
    {
        return [
            'minio' => $this->probarMinio(),
            'ca_revocacion' => $this->probarCaRevocacion(),
            'tsa' => $this->probarTsa(),
        ];
    }

    private function probeHttpEndpoint(string $servicio, string $endpoint, int $timeoutSeconds): DiagnosticoConexionData
    {
        $start = microtime(true);

        try {
            $response = Http::timeout($timeoutSeconds)->head($endpoint);
            $latency = round((microtime(true) - $start) * 1000, 2);

            // Muchos respondedores OCSP/TSA rechazan HEAD con 405 Method Not Allowed, lo cual confirma conectividad HTTP
            $reachable = $response->successful() || in_array($response->status(), [400, 401, 403, 405], true);

            return new DiagnosticoConexionData(
                exitoso: $reachable,
                servicio: $servicio,
                endpoint: $endpoint,
                httpStatus: $response->status(),
                latenciaMs: $latency,
                mensaje: $reachable
                    ? "Endpoint alcanzable (HTTP {$response->status()})."
                    : "Endpoint respondió con error HTTP {$response->status()}.",
            );
        } catch (Throwable $e) {
            return new DiagnosticoConexionData(
                exitoso: false,
                servicio: $servicio,
                endpoint: $endpoint,
                latenciaMs: round((microtime(true) - $start) * 1000, 2),
                mensaje: 'Error de conectividad: '.$e->getMessage(),
            );
        }
    }
}
