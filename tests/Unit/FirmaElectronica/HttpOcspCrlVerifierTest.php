<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Services\FirmaElectronica\FirmaElectronicaDiagnosticoService;
use App\Services\FirmaElectronica\Revocacion\HttpOcspCrlVerifier;
use App\Services\FirmaElectronica\Revocacion\OcspRfc6960Codec;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class HttpOcspCrlVerifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_envia_peticion_ocsp_binaria_rfc6960_y_procesa_estado_good_y_revoked(): void
    {
        config()->set('firma_electronica.policies.revocation.enabled', true);
        config()->set('firma_electronica.policies.revocation.driver', 'http_ocsp_crl');
        config()->set('firma_electronica.policies.revocation.ocsp_url', 'http://ocsp.sat.test/ocsp');
        config()->set('firma_electronica.policies.revocation.cache_ttl_seconds', 0);

        $material = OpenSslTestCertificateFactory::createSelfSigned();
        $certInfo = app(X509CertificateParser::class)->parse($material['cert_der']);

        $goodResponseDer = $this->buildSyntheticOcspResponseDer($certInfo->numeroSerie, 'good');
        $revokedResponseDer = $this->buildSyntheticOcspResponseDer($certInfo->numeroSerie, 'revoked');

        Http::fakeSequence('http://ocsp.sat.test/ocsp')
            ->push($goodResponseDer, 200, ['Content-Type' => 'application/ocsp-response'])
            ->push($revokedResponseDer, 200, ['Content-Type' => 'application/ocsp-response']);

        /** @var HttpOcspCrlVerifier $verifier */
        $verifier = app(HttpOcspCrlVerifier::class);

        $resultadoGood = $verifier->verificar($certInfo);
        $this->assertSame(EstadoRevocacionCertificado::VIGENTE, $resultadoGood->estado);
        $this->assertSame('ocsp', $resultadoGood->fuente);

        $resultadoRevoked = $verifier->verificar($certInfo);
        $this->assertSame(EstadoRevocacionCertificado::REVOCADO, $resultadoRevoked->estado);
        $this->assertSame('ocsp', $resultadoRevoked->fuente);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://ocsp.sat.test/ocsp'
                && $request->method() === 'POST'
                && str_contains($request->header('Content-Type')[0] ?? '', 'application/ocsp-request')
                && str_starts_with($request->body(), "\x30");
        });
    }

    public function test_interpreta_unknown_y_response_status_no_exitoso_en_ocsp_binario(): void
    {
        config()->set('firma_electronica.policies.revocation.enabled', true);
        config()->set('firma_electronica.policies.revocation.driver', 'http_ocsp_crl');
        config()->set('firma_electronica.policies.revocation.ocsp_url', 'http://ocsp.sat.test/ocsp');
        config()->set('firma_electronica.policies.revocation.cache_ttl_seconds', 0);

        $material = OpenSslTestCertificateFactory::createSelfSigned();
        $certInfo = app(X509CertificateParser::class)->parse($material['cert_der']);

        $unknownResponseDer = $this->buildSyntheticOcspResponseDer($certInfo->numeroSerie, 'unknown');
        $tryLaterDer = "\x30\x03\x0a\x01\x03"; // OCSPResponse { responseStatus = tryLater (3) }

        Http::fakeSequence('http://ocsp.sat.test/ocsp')
            ->push($unknownResponseDer, 200, ['Content-Type' => 'application/ocsp-response'])
            ->push($tryLaterDer, 200, ['Content-Type' => 'application/ocsp-response']);

        /** @var HttpOcspCrlVerifier $verifier */
        $verifier = app(HttpOcspCrlVerifier::class);

        $resUnknown = $verifier->verificar($certInfo);
        $this->assertSame(EstadoRevocacionCertificado::DESCONOCIDO, $resUnknown->estado);

        $resTryLater = $verifier->verificar($certInfo);
        $this->assertSame(EstadoRevocacionCertificado::DESCONOCIDO, $resTryLater->estado);
        $this->assertStringContainsString('tryLater', (string) $resTryLater->detalle);
    }

    public function test_diagnostico_ocsp_envia_post_application_ocsp_request(): void
    {
        config()->set('firma_electronica.policies.revocation.ocsp_url', 'http://ocsp.sat.test/ocsp');

        Http::fake([
            'http://ocsp.sat.test/ocsp' => Http::response("\x30\x03\x0a\x01\x01", 200, [
                'Content-Type' => 'application/ocsp-response',
            ]),
        ]);

        /** @var FirmaElectronicaDiagnosticoService $diagnostico */
        $diagnostico = app(FirmaElectronicaDiagnosticoService::class);
        $resultado = $diagnostico->probarCaRevocacion();

        $this->assertTrue($resultado->exitoso);
        $this->assertSame(200, $resultado->httpStatus);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && str_contains($request->header('Content-Type')[0] ?? '', 'application/ocsp-request')
                && $request->body() === app(OcspRfc6960Codec::class)->buildProbeRequest();
        });
    }

    public function test_diagnostico_ocsp_reintenta_con_seclevel_1_ante_error_dh_key_too_small(): void
    {
        config()->set('firma_electronica.policies.revocation.ocsp_url', 'https://cfdi.sat.test/edofiel');
        config()->set('firma_electronica.policies.revocation.crl_url', null);

        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                throw new ConnectionException(
                    'cURL error 35: OpenSSL/3.0.13: error:0A00018A:SSL routines::dh key too small'
                );
            }

            return Http::response("\x30\x03\x0a\x01\x03", 200, [
                'Content-Type' => 'application/ocsp-response',
            ]);
        });

        $diagnostico = app(FirmaElectronicaDiagnosticoService::class);
        $resultado = $diagnostico->probarCaRevocacion();

        $this->assertTrue($resultado->exitoso);
        $this->assertSame(200, $resultado->httpStatus);
        $this->assertSame(2, $attempts);
        $this->assertSame('DEFAULT:@SECLEVEL=1', $resultado->detalles['tls_compatibilidad'] ?? null);
    }

    public function test_diagnostico_ca_incluye_estado_crl_respaldo_si_ocsp_falla(): void
    {
        config()->set('firma_electronica.policies.revocation.ocsp_url', 'https://ocsp.sat.test/edofiel');
        config()->set('firma_electronica.policies.revocation.crl_url', 'http://crl.sat.test/crl');

        Http::fake([
            'https://ocsp.sat.test/*' => Http::response('Bad Gateway', 502),
            'http://crl.sat.test/*' => Http::response('', 200),
        ]);

        $diagnostico = app(FirmaElectronicaDiagnosticoService::class);
        $resultado = $diagnostico->probarCaRevocacion();

        $this->assertFalse($resultado->exitoso);
        $this->assertSame(502, $resultado->httpStatus);
        $this->assertIsArray($resultado->detalles['crl_respaldo'] ?? null);
        $this->assertTrue($resultado->detalles['crl_respaldo']['exitoso']);
        $this->assertSame('http://crl.sat.test/crl', $resultado->detalles['crl_respaldo']['endpoint']);
    }

    private function buildSyntheticOcspResponseDer(string $serialHex, string $status): string
    {
        $hex = strlen($serialHex) % 2 === 0 ? $serialHex : '0'.$serialHex;
        $serialBytes = hex2bin($hex) ?: "\x01";
        if ((ord($serialBytes[0]) & 0x80) !== 0) {
            $serialBytes = "\x00".$serialBytes;
        }

        $certId = $this->der(0x30, "\x30\x09\x06\x05\x2b\x0e\x03\x02\x1a\x05\x00"
            .$this->der(0x04, str_repeat("\x11", 20))
            .$this->der(0x04, str_repeat("\x22", 20))
            .$this->der(0x02, $serialBytes));

        $certStatus = match ($status) {
            'good' => "\x80\x00",
            'revoked' => $this->der(0xA1, $this->der(0x18, '20260101000000Z')),
            default => "\x82\x00",
        };

        $singleResponse = $this->der(0x30, $certId.$certStatus.$this->der(0x18, '20261215000000Z'));
        $responses = $this->der(0x30, $singleResponse);
        $responderId = $this->der(0xA2, $this->der(0x04, str_repeat("\x33", 20)));
        $producedAt = $this->der(0x18, '20261215000000Z');
        $tbsResponseData = $this->der(0x30, $responderId.$producedAt.$responses);

        $basicOcspResponse = $this->der(
            0x30,
            $tbsResponseData
            ."\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x0b\x05\x00"
            .$this->der(0x03, "\x00\x01\x02")
        );

        $responseBytes = $this->der(
            0x30,
            "\x06\x09\x2b\x06\x01\x05\x05\x07\x30\x01\x01"
            .$this->der(0x04, $basicOcspResponse)
        );

        return $this->der(0x30, "\x0a\x01\x00".$this->der(0xA0, $responseBytes));
    }

    private function der(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 0x80) {
            $lenBytes = chr($len);
        } else {
            $lenBin = ltrim(pack('N', $len), "\x00");
            $lenBytes = chr(0x80 | strlen($lenBin)).$lenBin;
        }

        return chr($tag).$lenBytes.$content;
    }
}
