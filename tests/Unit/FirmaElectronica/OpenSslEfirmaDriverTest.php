<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\FirmaInvalidaException;
use App\Exceptions\FirmaElectronica\LlavePrivadaInvalidaException;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Drivers\OpenSslEfirmaDriver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class OpenSslEfirmaDriverTest extends TestCase
{
    use RefreshDatabase;

    public function test_firma_y_verifica_en_modo_servidor_con_llave_pem_y_der_pkcs8(): void
    {
        $driver = app(OpenSslEfirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned(days: 365);
        $cadena = '||1.0|2026-12-15T12:00:00Z|DOCUMENTO_PRUEBA|SHA-256||';

        // 1. Con llave PEM encriptada
        $credPem = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $bundle['key_pem_encrypted'],
            passphrase: $bundle['passphrase'],
            certificadoContenido: $bundle['cert_pem'],
        );

        $resultado = $driver->firmar($cadena, $credPem, AlgoritmoFirma::SHA256);

        $this->assertSame(ModoFirmaElectronica::SERVIDOR, $resultado->modo);
        $this->assertSame('openssl_efirma', $resultado->driver);
        $this->assertTrue($driver->verificarFirma($cadena, $resultado->firmaBase64, $bundle['cert_pem'], AlgoritmoFirma::SHA256));

        // Alteración de 1 byte debe invalidar la firma
        $this->assertFalse($driver->verificarFirma($cadena.'X', $resultado->firmaBase64, $bundle['cert_pem'], AlgoritmoFirma::SHA256));

        // 2. Con llave DER PKCS#8 encriptada (formato nativo SAT .key) y certificado DER
        $credDer = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $bundle['key_der_pkcs8_encrypted'],
            passphrase: $bundle['passphrase'],
            certificadoContenido: $bundle['cert_der'],
        );

        $resultadoDer = $driver->firmar($cadena, $credDer, AlgoritmoFirma::SHA512);
        $this->assertTrue($driver->verificarFirma($cadena, $resultadoDer->firmaBase64, $bundle['cert_pem'], AlgoritmoFirma::SHA512));
    }

    public function test_soporta_llaves_ecdsa_y_modo_cliente_zero_knowledge(): void
    {
        $driver = app(OpenSslEfirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned(keyType: 'ecdsa');
        $cadena = 'cadena-para-webcrypto';

        // Simular firma precalculada en cliente con la llave privada del usuario
        $rawSig = '';
        $pkey = openssl_pkey_get_private($bundle['key_pem_encrypted'], $bundle['passphrase']);
        $this->assertNotFalse($pkey);
        openssl_sign($cadena, $rawSig, $pkey, OPENSSL_ALGO_SHA256);

        $credCliente = CredencialesFirmaData::fromFirmaCliente(
            firmaBase64: base64_encode($rawSig),
            certificadoContenido: $bundle['cert_pem'],
        );

        $resultado = $driver->firmar($cadena, $credCliente, AlgoritmoFirma::SHA256);
        $this->assertSame(ModoFirmaElectronica::CLIENTE, $resultado->modo);

        // Firma alterada en modo cliente debe lanzar FirmaInvalidaException
        $credAlterada = CredencialesFirmaData::fromFirmaCliente(
            firmaBase64: base64_encode('firma-corrupta'),
            certificadoContenido: $bundle['cert_pem'],
        );

        $this->expectException(FirmaInvalidaException::class);
        $driver->firmar($cadena, $credAlterada, AlgoritmoFirma::SHA256);
    }

    public function test_falla_con_contrasena_erronea(): void
    {
        $driver = app(OpenSslEfirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();

        $cred = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $bundle['key_der_pkcs8_encrypted'],
            passphrase: 'ContrasenaIncorrecta',
            certificadoContenido: $bundle['cert_pem'],
        );

        $this->expectException(LlavePrivadaInvalidaException::class);
        $driver->firmar('cadena', $cred);
    }

    public function test_falla_con_par_cer_key_discordante(): void
    {
        $driver = app(OpenSslEfirmaDriver::class);
        $bundleA = OpenSslTestCertificateFactory::createSelfSigned();
        $bundleB = OpenSslTestCertificateFactory::createSelfSigned();

        $this->assertFalse($driver->verificarCorrespondenciaLlave(
            $bundleA['cert_pem'],
            $bundleB['key_pem_encrypted'],
            $bundleB['passphrase'],
        ));

        $cred = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $bundleB['key_pem_encrypted'],
            passphrase: $bundleB['passphrase'],
            certificadoContenido: $bundleA['cert_pem'],
        );

        $this->expectException(LlavePrivadaInvalidaException::class);
        $driver->firmar('cadena', $cred);
    }

    public function test_rechaza_certificado_expirado(): void
    {
        $driver = app(OpenSslEfirmaDriver::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned(days: 0);

        $cred = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $bundle['key_pem_encrypted'],
            passphrase: $bundle['passphrase'],
            certificadoContenido: $bundle['cert_pem'],
        );

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        try {
            $this->expectException(CertificadoInvalidoException::class);
            $driver->firmar('cadena', $cred);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
