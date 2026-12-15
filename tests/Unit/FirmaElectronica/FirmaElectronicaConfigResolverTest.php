<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Models\ConfiguracionSistema;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirmaElectronicaConfigResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_cae_a_config_cuando_no_hay_registros_en_bd(): void
    {
        config()->set('firma_electronica.default', 'openssl_efirma');
        config()->set('firma_electronica.policies.certificado_alerta_vencimiento_dias', 45);
        config()->set('firma_electronica.policies.require_rfc_match', false);

        $resolver = app(FirmaElectronicaConfigResolver::class);
        $resolver->flushCache();

        $this->assertSame('openssl_efirma', $resolver->defaultDriver());
        $this->assertSame(45, $resolver->certificadoAlertaVencimientoDias());
        $this->assertFalse($resolver->requireRfcMatch());
        $this->assertSame(AlgoritmoFirma::SHA256, $resolver->defaultAlgorithm());
    }

    public function test_prioriza_configuracion_sistema_e_invalida_cache_con_observer(): void
    {
        $resolver = app(FirmaElectronicaConfigResolver::class);
        $resolver->flushCache();

        $this->assertTrue($resolver->requireRfcMatch());

        ConfiguracionSistema::create([
            'clave' => 'firma_electronica_require_rfc_match',
            'valor' => 'false',
            'categoria' => FirmaElectronicaConfigResolver::CATEGORIA,
            'tipo_dato' => 'boolean',
            'descripcion' => 'Test override',
        ]);

        // El observer debe haber invalidado automáticamente la caché
        $this->assertFalse($resolver->requireRfcMatch());

        ConfiguracionSistema::create([
            'clave' => 'firma_electronica_default_algorithm',
            'valor' => 'SHA-512',
            'categoria' => FirmaElectronicaConfigResolver::CATEGORIA,
            'tipo_dato' => 'string',
            'descripcion' => 'Test algorithm override',
        ]);

        $this->assertSame(AlgoritmoFirma::SHA512, $resolver->defaultAlgorithm());
    }

    public function test_descifra_secretos_almacenados_en_configuracion_sistema(): void
    {
        $resolver = app(FirmaElectronicaConfigResolver::class);
        $encrypted = $resolver->encryptSecret('mi-secreto-tsa-123');

        $this->assertNotSame('mi-secreto-tsa-123', $encrypted);

        ConfiguracionSistema::create([
            'clave' => 'firma_electronica_tsa_password',
            'valor' => $encrypted,
            'categoria' => FirmaElectronicaConfigResolver::CATEGORIA,
            'tipo_dato' => 'string',
            'descripcion' => 'Contraseña TSA cifrada',
        ]);

        $this->assertSame('mi-secreto-tsa-123', $resolver->tsaPassword());
    }
}
