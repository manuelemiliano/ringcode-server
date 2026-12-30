<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\Data\DiagnosticoConexionData;
use App\Services\FirmaElectronica\Revocacion\OcspRfc6960Codec;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Services\FirmaElectronica\Support\FirmaElectronicaHttpClient;
use App\Services\FirmaElectronica\Timestamp\Rfc3161HttpTimestampAuthority;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

class FirmaElectronicaDiagnosticoService
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly FirmaElectronicaStorageService $storage,
        private readonly OcspRfc6960Codec $ocspCodec,
        private readonly Rfc3161HttpTimestampAuthority $tsa,
    ) {}

    public function probarMinio(): DiagnosticoConexionData
    {
        return $this->storage->verificarConectividadMinio();
    }

    public function probarCaRevocacion(): DiagnosticoConexionData
    {
        $ocspUrl = $this->config->ocspUrl();
        $crlUrl = $this->config->crlUrl();
        $endpoint = $ocspUrl ?? $crlUrl;
        if ($endpoint === null || $endpoint === '') {
            return new DiagnosticoConexionData(
                exitoso: false,
                servicio: 'ca_revocacion',
                endpoint: '',
                mensaje: 'No se ha configurado ningún endpoint OCSP ni CRL.',
            );
        }

        if ($ocspUrl !== null && $ocspUrl !== '') {
            $ocspResult = $this->probeOcspEndpoint('ca_revocacion', $ocspUrl, $this->config->revocationTimeoutSeconds());

            if (! $ocspResult->exitoso && $crlUrl !== null && $crlUrl !== '') {
                $crlResult = $this->probeHttpEndpoint('ca_revocacion', $crlUrl, $this->config->revocationTimeoutSeconds());
                $detalles = $ocspResult->detalles;
                $detalles['crl_respaldo'] = [
                    'exitoso' => $crlResult->exitoso,
                    'endpoint' => $crlResult->endpoint,
                    'http_status' => $crlResult->httpStatus,
                    'latencia_ms' => $crlResult->latenciaMs,
                    'mensaje' => $crlResult->mensaje,
                ];

                return new DiagnosticoConexionData(
                    exitoso: $ocspResult->exitoso,
                    servicio: $ocspResult->servicio,
                    endpoint: $ocspResult->endpoint,
                    httpStatus: $ocspResult->httpStatus,
                    latenciaMs: $ocspResult->latenciaMs,
                    mensaje: $ocspResult->mensaje,
                    detalles: $detalles,
                );
            }

            return $ocspResult;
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

        return $this->probeTsaEndpoint('tsa', $endpoint, $this->config->timestampTimeoutSeconds());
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

    private function probeOcspEndpoint(string $servicio, string $endpoint, int $timeoutSeconds): DiagnosticoConexionData
    {
        $start = microtime(true);

        try {
            $probeBody = $this->ocspCodec->buildProbeRequest();
            $result = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeoutSeconds,
                static fn (PendingRequest $request): Response => $request
                    ->accept('application/ocsp-response, application/json')
                    ->withBody($probeBody, 'application/ocsp-request')
                    ->post($endpoint),
            );
            $response = $result['response'];
            $latency = round((microtime(true) - $start) * 1000, 2);

            $reachable = $response->successful() || in_array($response->status(), [400, 401, 403, 405], true);
            $detalles = $result['used_legacy_tls_fallback']
                ? ['tls_compatibilidad' => FirmaElectronicaHttpClient::LEGACY_TLS_CIPHER_LIST]
                : [];

            return new DiagnosticoConexionData(
                exitoso: $reachable,
                servicio: $servicio,
                endpoint: $endpoint,
                httpStatus: $response->status(),
                latenciaMs: $latency,
                mensaje: $reachable
                    ? "Endpoint OCSP alcanzable (HTTP {$response->status()})."
                    : "Endpoint OCSP respondió con error HTTP {$response->status()}.",
                detalles: $detalles,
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

    private function probeTsaEndpoint(string $servicio, string $endpoint, int $timeoutSeconds): DiagnosticoConexionData
    {
        $start = microtime(true);

        try {
            $tsq = $this->tsa->buildTimeStampReq(hash('sha256', 'probe'), AlgoritmoFirma::SHA256);
            $username = $this->config->tsaUsername();
            $password = $this->config->tsaPassword() ?? '';

            $result = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeoutSeconds,
                static function (PendingRequest $request) use ($tsq, $username, $password, $endpoint): Response {
                    $request = $request->withHeaders([
                        'Accept' => 'application/timestamp-reply',
                    ]);

                    if ($username !== null && $username !== '') {
                        $request = $request->withBasicAuth($username, $password);
                    }

                    return $request
                        ->withBody($tsq, 'application/timestamp-query')
                        ->post($endpoint);
                },
            );
            $response = $result['response'];
            $latency = round((microtime(true) - $start) * 1000, 2);

            $reachable = $response->successful() || in_array($response->status(), [400, 401, 403, 405], true);
            $detalles = $result['used_legacy_tls_fallback']
                ? ['tls_compatibilidad' => FirmaElectronicaHttpClient::LEGACY_TLS_CIPHER_LIST]
                : [];

            return new DiagnosticoConexionData(
                exitoso: $reachable,
                servicio: $servicio,
                endpoint: $endpoint,
                httpStatus: $response->status(),
                latenciaMs: $latency,
                mensaje: $reachable
                    ? "Endpoint TSA alcanzable (HTTP {$response->status()})."
                    : "Endpoint TSA respondió con error HTTP {$response->status()}.",
                detalles: $detalles,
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

    private function probeHttpEndpoint(string $servicio, string $endpoint, int $timeoutSeconds): DiagnosticoConexionData
    {
        $start = microtime(true);

        try {
            $result = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeoutSeconds,
                static fn (PendingRequest $request): Response => $request->head($endpoint),
            );
            $response = $result['response'];
            $latency = round((microtime(true) - $start) * 1000, 2);

            // Muchos respondedores OCSP/TSA rechazan HEAD con 405 Method Not Allowed, lo cual confirma conectividad HTTP
            $reachable = $response->successful() || in_array($response->status(), [400, 401, 403, 405], true);
            $detalles = $result['used_legacy_tls_fallback']
                ? ['tls_compatibilidad' => FirmaElectronicaHttpClient::LEGACY_TLS_CIPHER_LIST]
                : [];

            return new DiagnosticoConexionData(
                exitoso: $reachable,
                servicio: $servicio,
                endpoint: $endpoint,
                httpStatus: $response->status(),
                latenciaMs: $latency,
                mensaje: $reachable
                    ? "Endpoint alcanzable (HTTP {$response->status()})."
                    : "Endpoint respondió con error HTTP {$response->status()}.",
                detalles: $detalles,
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
