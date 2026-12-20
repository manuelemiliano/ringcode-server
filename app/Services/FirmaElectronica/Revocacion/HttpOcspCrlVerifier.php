<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Revocacion;

use App\Contracts\FirmaElectronica\RevocacionVerifier;
use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\RevocacionResultadoData;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Services\FirmaElectronica\Support\FirmaElectronicaHttpClient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HttpOcspCrlVerifier implements RevocacionVerifier
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly FirmaElectronicaStorageService $storage,
        private readonly OcspRfc6960Codec $ocspCodec,
    ) {}

    public function verificar(CertificadoInfoData $certificado): RevocacionResultadoData
    {
        if (! $this->config->revocationEnabled()) {
            return new RevocacionResultadoData(
                estado: EstadoRevocacionCertificado::NO_VERIFICADO,
                verificadoEn: CarbonImmutable::now(),
                fuente: 'disabled',
                detalle: 'La verificación de revocación ante CA se encuentra deshabilitada.',
            );
        }

        $ocspUrl = $this->config->ocspUrl();
        $crlUrl = $this->config->crlUrl();

        if ($ocspUrl === null && $crlUrl === null) {
            return new RevocacionResultadoData(
                estado: EstadoRevocacionCertificado::NO_VERIFICADO,
                verificadoEn: CarbonImmutable::now(),
                fuente: 'unconfigured',
                detalle: 'No se han configurado endpoints OCSP ni CRL.',
            );
        }

        $cacheKey = 'firma_electronica:revocacion:'.$certificado->numeroSerie;
        $ttl = $this->config->revocationCacheTtlSeconds();
        $cache = $this->cache();

        if ($ttl > 0) {
            $cached = $cache->get($cacheKey);
            if (is_array($cached) && isset($cached['estado'], $cached['verificado_en'])) {
                $estado = EstadoRevocacionCertificado::tryFrom((string) $cached['estado']);
                if ($estado !== null) {
                    return new RevocacionResultadoData(
                        estado: $estado,
                        verificadoEn: CarbonImmutable::parse((string) $cached['verificado_en']),
                        fuente: is_string($cached['fuente'] ?? null) ? $cached['fuente'] : 'cache',
                        detalle: is_string($cached['detalle'] ?? null) ? $cached['detalle'] : null,
                        metadatos: ['from_cache' => true],
                    );
                }
            }
        }

        $resultado = $ocspUrl !== null
            ? $this->consultarOcsp($ocspUrl, $certificado)
            : $this->consultarCrl((string) $crlUrl, $certificado);

        if (
            $resultado->estado === EstadoRevocacionCertificado::DESCONOCIDO
            && $ocspUrl !== null
            && $crlUrl !== null
        ) {
            $crlFallback = $this->consultarCrl($crlUrl, $certificado);
            if ($crlFallback->estado !== EstadoRevocacionCertificado::DESCONOCIDO) {
                $resultado = $crlFallback;
            }
        }

        if (
            $ttl > 0
            && in_array($resultado->estado, [EstadoRevocacionCertificado::VIGENTE, EstadoRevocacionCertificado::REVOCADO], true)
        ) {
            $cache->put($cacheKey, [
                'estado' => $resultado->estado->value,
                'verificado_en' => $resultado->verificadoEn->toIso8601String(),
                'fuente' => $resultado->fuente,
                'detalle' => $resultado->detalle,
            ], $ttl);
        }

        return $resultado;
    }

    private function consultarOcsp(string $ocspUrl, CertificadoInfoData $certificado): RevocacionResultadoData
    {
        $timeout = $this->config->revocationTimeoutSeconds();
        $token = $this->config->caApiToken();

        try {
            $issuerPem = $this->resolveIssuerPem($certificado, $timeout);
            if ($issuerPem === null) {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: 'No se encontró el certificado emisor (CA) para construir la petición OCSP RFC 6960.',
                    metadatos: ['endpoint' => $ocspUrl],
                );
            }

            $ocspRequestDer = $this->ocspCodec->buildOcspRequest($certificado->certificadoPem, $issuerPem);

            $headers = array_filter([
                'Authorization' => $token !== null ? "Bearer {$token}" : null,
            ]);

            $result = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeout,
                static fn (PendingRequest $request): Response => $request
                    ->accept('application/ocsp-response, application/json')
                    ->withHeaders($headers)
                    ->withBody($ocspRequestDer, 'application/ocsp-request')
                    ->post($ocspUrl),
            );
            $response = $result['response'];

            if (! $response->successful()) {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: "El endpoint OCSP respondió con HTTP {$response->status()}.",
                    metadatos: ['http_status' => $response->status(), 'endpoint' => $ocspUrl],
                );
            }

            $json = $response->json();
            if (is_array($json)) {
                return $this->interpretarRespuestaJson($json, 'ocsp');
            }

            $body = $response->body();
            if ($body === '') {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: 'El respondedor OCSP devolvió una respuesta vacía.',
                    metadatos: ['endpoint' => $ocspUrl],
                );
            }

            $parsed = $this->ocspCodec->parseOcspResponse($body, $certificado->numeroSerie);
            if ($parsed['response_status'] !== 0) {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: "El respondedor OCSP devolvió estado '{$parsed['response_status_label']}'.",
                    metadatos: [
                        'endpoint' => $ocspUrl,
                        'ocsp_response_status' => $parsed['response_status'],
                    ],
                );
            }

            return match ($parsed['cert_status']) {
                'good' => new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::VIGENTE,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: 'Certificado reportado como vigente (good) por el respondedor OCSP.',
                    metadatos: ['endpoint' => $ocspUrl],
                ),
                'revoked' => new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::REVOCADO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: $parsed['revoked_at'] !== null
                        ? 'Certificado revocado según el respondedor OCSP desde '.$parsed['revoked_at']->toIso8601String().'.'
                        : 'Certificado reportado como revocado (revoked) por el respondedor OCSP.',
                    metadatos: array_filter([
                        'endpoint' => $ocspUrl,
                        'revoked_at' => $parsed['revoked_at']?->toIso8601String(),
                    ]),
                ),
                default => new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'ocsp',
                    detalle: 'El respondedor OCSP reportó el estado del certificado como desconocido (unknown).',
                    metadatos: ['endpoint' => $ocspUrl],
                ),
            };
        } catch (Throwable $e) {
            return new RevocacionResultadoData(
                estado: EstadoRevocacionCertificado::DESCONOCIDO,
                verificadoEn: CarbonImmutable::now(),
                fuente: 'ocsp',
                detalle: 'Error de comunicación con el respondedor OCSP: '.$e->getMessage(),
                metadatos: ['endpoint' => $ocspUrl],
            );
        }
    }

    private function resolveIssuerPem(CertificadoInfoData $certificado, int $timeout): ?string
    {
        $caBundle = $this->storage->leerCaBundleActivo();
        if ($caBundle !== null) {
            foreach ($this->ocspCodec->splitPemCertificates($caBundle) as $candidatePem) {
                if ($this->ocspCodec->isIssuerCertificate($certificado->certificadoPem, $candidatePem)) {
                    return $candidatePem;
                }
            }
        }

        if ($this->ocspCodec->isIssuerCertificate($certificado->certificadoPem, $certificado->certificadoPem)) {
            return $certificado->certificadoPem;
        }

        $aia = $certificado->extensiones['authorityInfoAccess'] ?? null;
        if (is_string($aia) && preg_match('/CA Issuers\s*-\s*URI:(\S+)/i', $aia, $match) === 1) {
            $caIssuersUrl = trim($match[1]);
            $cacheKey = 'firma_electronica:ca_issuer:'.sha1($caIssuersUrl);
            $cache = $this->cache();
            $cachedPem = $cache->get($cacheKey);
            if (is_string($cachedPem) && $this->ocspCodec->isIssuerCertificate($certificado->certificadoPem, $cachedPem)) {
                return $cachedPem;
            }

            try {
                $resp = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                    $timeout,
                    static fn (PendingRequest $request): Response => $request->get($caIssuersUrl),
                )['response'];
                if ($resp->successful() && $resp->body() !== '') {
                    $der = $this->ocspCodec->normalizeToDer($resp->body());
                    $pem = "-----BEGIN CERTIFICATE-----\n"
                        .chunk_split(base64_encode($der), 64, "\n")
                        ."-----END CERTIFICATE-----\n";

                    if ($this->ocspCodec->isIssuerCertificate($certificado->certificadoPem, $pem)) {
                        $cache->put($cacheKey, $pem, 86400);

                        return $pem;
                    }
                }
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    private function consultarCrl(string $crlUrl, CertificadoInfoData $certificado): RevocacionResultadoData
    {
        $timeout = $this->config->revocationTimeoutSeconds();
        $token = $this->config->caApiToken();

        try {
            $headers = array_filter([
                'Authorization' => $token !== null ? "Bearer {$token}" : null,
            ]);

            $response = FirmaElectronicaHttpClient::sendWithLegacyTlsFallback(
                $timeout,
                static fn (PendingRequest $request): Response => $request
                    ->withHeaders($headers)
                    ->get($crlUrl),
            )['response'];

            if (! $response->successful()) {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'crl',
                    detalle: "El endpoint CRL respondió con HTTP {$response->status()}.",
                    metadatos: ['http_status' => $response->status(), 'endpoint' => $crlUrl],
                );
            }

            $json = $response->json();
            if (is_array($json)) {
                $revokedSerials = $json['revoked_serials'] ?? $json['revoked'] ?? null;
                if (is_array($revokedSerials)) {
                    $normalizedTarget = strtoupper($certificado->numeroSerie);
                    foreach ($revokedSerials as $serial) {
                        if (is_string($serial) && strtoupper(trim($serial)) === $normalizedTarget) {
                            return new RevocacionResultadoData(
                                estado: EstadoRevocacionCertificado::REVOCADO,
                                verificadoEn: CarbonImmutable::now(),
                                fuente: 'crl',
                                detalle: 'El número de serie aparece en la lista CRL.',
                                metadatos: ['endpoint' => $crlUrl],
                            );
                        }
                    }

                    return new RevocacionResultadoData(
                        estado: EstadoRevocacionCertificado::VIGENTE,
                        verificadoEn: CarbonImmutable::now(),
                        fuente: 'crl',
                        detalle: 'El número de serie no figura en la lista CRL.',
                        metadatos: ['endpoint' => $crlUrl],
                    );
                }

                return $this->interpretarRespuestaJson($json, 'crl');
            }

            $body = $response->body();
            if ($body === '') {
                return new RevocacionResultadoData(
                    estado: EstadoRevocacionCertificado::DESCONOCIDO,
                    verificadoEn: CarbonImmutable::now(),
                    fuente: 'crl',
                    detalle: 'La respuesta CRL está vacía.',
                );
            }

            // Búsqueda binaria o PEM de número de serie hex dentro de la CRL descargada
            $serialBytes = @hex2bin(strlen($certificado->numeroSerie) % 2 === 0
                ? $certificado->numeroSerie
                : '0'.$certificado->numeroSerie);

            $isRevoked = ($serialBytes !== false && $serialBytes !== '' && str_contains($body, $serialBytes))
                || stripos($body, $certificado->numeroSerie) !== false;

            return new RevocacionResultadoData(
                estado: $isRevoked ? EstadoRevocacionCertificado::REVOCADO : EstadoRevocacionCertificado::VIGENTE,
                verificadoEn: CarbonImmutable::now(),
                fuente: 'crl',
                detalle: $isRevoked
                    ? 'Certificado localizado en lista de revocación CRL.'
                    : 'Certificado no localizado en lista de revocación CRL.',
                metadatos: ['endpoint' => $crlUrl],
            );
        } catch (Throwable $e) {
            return new RevocacionResultadoData(
                estado: EstadoRevocacionCertificado::DESCONOCIDO,
                verificadoEn: CarbonImmutable::now(),
                fuente: 'crl',
                detalle: 'Error de comunicación con el endpoint CRL: '.$e->getMessage(),
                metadatos: ['endpoint' => $crlUrl],
            );
        }
    }

    /**
     * @param  array<mixed, mixed>  $json
     */
    private function interpretarRespuestaJson(array $json, string $fuente): RevocacionResultadoData
    {
        $rawValue = $json['status'] ?? $json['estado'] ?? '';
        $rawStatus = is_string($rawValue) ? strtolower($rawValue) : '';

        $estado = match ($rawStatus) {
            'good', 'valid', 'vigente', 'ok' => EstadoRevocacionCertificado::VIGENTE,
            'revoked', 'revocado' => EstadoRevocacionCertificado::REVOCADO,
            default => EstadoRevocacionCertificado::DESCONOCIDO,
        };

        $detalle = is_string($json['message'] ?? null)
            ? $json['message']
            : (is_string($json['detalle'] ?? null) ? $json['detalle'] : "Estado reportado por {$fuente}: {$rawStatus}");

        return new RevocacionResultadoData(
            estado: $estado,
            verificadoEn: CarbonImmutable::now(),
            fuente: $fuente,
            detalle: $detalle,
        );
    }

    private function cache(): CacheRepository
    {
        $store = $this->config->revocationCacheStore();

        return $store !== null ? Cache::store($store) : Cache::store();
    }
}
