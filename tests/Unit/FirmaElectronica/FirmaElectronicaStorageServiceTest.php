<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\LlavePrivadaInvalidaException;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OpenSslTestCertificateFactory;
use Tests\TestCase;

class FirmaElectronicaStorageServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_lee_y_verifica_integridad_sha256_de_certificado_en_minio(): void
    {
        Storage::fake('s3');
        config()->set('firma_electronica.storage.disk', 's3');

        $storage = app(FirmaElectronicaStorageService::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();

        $saved = $storage->guardarCertificadoUsuario(42, 'uuid-cert-123', $bundle['cert_pem']);

        $this->assertSame('s3', $saved['disk']);
        $this->assertSame('firma-electronica/usuarios/42/certificados/uuid-cert-123.cer', $saved['path']);
        Storage::disk('s3')->assertExists($saved['path']);

        $leido = $storage->leerCertificadoUsuario($saved['disk'], $saved['path'], $saved['sha256']);
        $this->assertSame($bundle['cert_pem'], $leido);

        $storage->eliminarCertificadoUsuario($saved['disk'], $saved['path']);
        Storage::disk('s3')->assertMissing($saved['path']);
    }

    public function test_rechaza_almacenamiento_de_llave_privada(): void
    {
        Storage::fake('s3');
        config()->set('firma_electronica.storage.disk', 's3');

        $storage = app(FirmaElectronicaStorageService::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();

        $this->expectException(LlavePrivadaInvalidaException::class);
        $storage->guardarCertificadoUsuario(42, 'uuid-prohibido', $bundle['key_pem_encrypted']);
    }

    public function test_detecta_integridad_sha256_comprometida(): void
    {
        Storage::fake('s3');
        config()->set('firma_electronica.storage.disk', 's3');

        $storage = app(FirmaElectronicaStorageService::class);
        $bundle = OpenSslTestCertificateFactory::createSelfSigned();

        $saved = $storage->guardarCertificadoUsuario(7, 'uuid-tamper', $bundle['cert_pem']);

        $this->expectException(CertificadoInvalidoException::class);
        $storage->leerCertificadoUsuario($saved['disk'], $saved['path'], str_repeat('0', 64));
    }
}
