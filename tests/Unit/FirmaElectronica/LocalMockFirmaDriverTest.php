<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Drivers\LocalMockFirmaDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class LocalMockFirmaDriverTest extends TestCase
{
    use RefreshDatabase;

    public function test_genera_y_verifica_firma_determinista_en_entorno_testing(): void
    {
        $driver = app(LocalMockFirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();
        $cadena = 'cadena-prueba-mock';

        $cred = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: 'mock-key',
            passphrase: 'ok',
            certificadoContenido: $bundle['cert_pem'],
        );

        $resultado = $driver->firmar($cadena, $cred, AlgoritmoFirma::SHA256);

        $this->assertSame('local_mock', $resultado->driver);
        $this->assertTrue($driver->verificarFirma($cadena, $resultado->firmaBase64, $bundle['cert_pem']));
        $this->assertFalse($driver->verificarFirma($cadena.'!', $resultado->firmaBase64, $bundle['cert_pem']));
    }

    public function test_bloquea_estrictamente_local_mock_en_entorno_produccion(): void
    {
        $driver = app(LocalMockFirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();

        $cred = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: 'mock-key',
            passphrase: 'ok',
            certificadoContenido: $bundle['cert_pem'],
        );

        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->expectException(CertificadoInvalidoException::class);
            $driver->firmar('cadena-produccion', $cred, AlgoritmoFirma::SHA256);
        } finally {
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }
    }
}
