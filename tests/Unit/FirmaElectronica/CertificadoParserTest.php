<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class CertificadoParserTest extends TestCase
{
    use RefreshDatabase;

    public function test_parsea_certificado_pem_y_der_extrayendo_rfc_curp_y_serie(): void
    {
        $bundle = OpenSslTestCertificateFactory::createSelfSigned(
            commonName: 'JUAN PEREZ LOPEZ',
            rfc: 'PELJ850101ABC',
            curp: 'PELJ850101HDFRRL01',
            days: 365,
        );

        $parser = app(X509CertificateParser::class);

        $desdePem = $parser->parse($bundle['cert_pem']);
        $desdeDer = $parser->parse($bundle['cert_der']);

        $this->assertSame('JUAN PEREZ LOPEZ', $desdePem->nombreComun);
        $this->assertSame('PELJ850101ABC', $desdePem->rfc);
        $this->assertSame('PELJ850101HDFRRL01', $desdePem->curp);
        $this->assertSame($bundle['serial_hex'], $desdePem->numeroSerie);
        $this->assertSame(EstadoVigenciaCertificado::VIGENTE, $desdePem->estadoVigencia);
        $this->assertStringContainsString('RSA 2048', (string) $desdePem->algoritmoLlavePublica);

        // DER y PEM producen exactamente la misma huella y datos normalizados
        $this->assertSame($desdePem->huellaSha256, $desdeDer->huellaSha256);
        $this->assertSame($desdePem->numeroSerie, $desdeDer->numeroSerie);
        $this->assertSame($desdePem->rfc, $desdeDer->rfc);
    }

    public function test_detecta_certificado_proximo_a_vencer_y_vencido(): void
    {
        $parser = app(X509CertificateParser::class);

        $proximo = OpenSslTestCertificateFactory::createSelfSigned(days: 10);
        $infoProximo = $parser->parse($proximo['cert_pem'], diasAlertaVencimiento: 30);
        $this->assertSame(EstadoVigenciaCertificado::PROXIMO_A_VENCER, $infoProximo->estadoVigencia);

        $vencido = OpenSslTestCertificateFactory::createSelfSigned(days: 0);
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        try {
            $infoVencido = $parser->parse($vencido['cert_pem']);
            $this->assertSame(EstadoVigenciaCertificado::VENCIDO, $infoVencido->estadoVigencia);
            $this->assertFalse($infoVencido->estadoVigencia->esVigente());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_verifica_cadena_ca_correctamente(): void
    {
        $chain = OpenSslTestCertificateFactory::createCaAndLeaf();
        $other = OpenSslTestCertificateFactory::createSelfSigned();

        $parser = app(X509CertificateParser::class);

        $this->assertTrue($parser->verificarCadenaCa($chain['leaf']['cert_pem'], $chain['ca_cert_pem']));
        $this->assertFalse($parser->verificarCadenaCa($other['cert_pem'], $chain['ca_cert_pem']));
    }

    public function test_rechaza_certificado_corrupto_o_vacio(): void
    {
        $parser = app(X509CertificateParser::class);

        $this->expectException(CertificadoInvalidoException::class);
        $parser->parse('contenido-invalido-no-x509');
    }
}
