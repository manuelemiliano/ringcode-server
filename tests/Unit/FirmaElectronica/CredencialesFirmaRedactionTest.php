<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use Carbon\CarbonImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SensitiveParameter;

class CredencialesFirmaRedactionTest extends TestCase
{
    public function test_var_export_print_r_var_dump_y_json_encode_no_exponen_secretos(): void
    {
        $llaveSecreta = '-----BEGIN ENCRYPTED PRIVATE KEY-----SUPER_SECRETO_KEY_DATA_12345';
        $passphraseSecreta = 'mi_contrasena_super_secreta_98765';

        $credenciales = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $llaveSecreta,
            passphrase: $passphraseSecreta,
            certificadoContenido: 'CERT_PUBLICO_PEM',
            certificadoUsuarioUuid: 'uuid-cert-123',
        );

        $varExportOutput = var_export($credenciales, true);
        $printROutput = print_r($credenciales, true);
        $jsonOutput = json_encode($credenciales, JSON_THROW_ON_ERROR);

        ob_start();
        var_dump($credenciales);
        $varDumpOutput = (string) ob_get_clean();

        foreach ([$varExportOutput, $printROutput, $jsonOutput, $varDumpOutput] as $output) {
            $this->assertStringNotContainsString($llaveSecreta, $output);
            $this->assertStringNotContainsString($passphraseSecreta, $output);
        }

        $this->assertStringContainsString('[REDACTED]', $printROutput);
        $this->assertStringContainsString('[REDACTED]', $jsonOutput);
        $this->assertSame(ModoFirmaElectronica::SERVIDOR, $credenciales->modo);
        $this->assertSame($llaveSecreta, $credenciales->llavePrivadaContenido());
        $this->assertSame($passphraseSecreta, $credenciales->passphrase());
    }

    public function test_serialize_esta_bloqueado_para_credenciales(): void
    {
        $credenciales = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: 'PRIVATE_KEY_SECRET',
            passphrase: 'PASSPHRASE_SECRET',
        );

        $this->expectException(LogicException::class);
        serialize($credenciales);
    }

    public function test_traza_de_excepcion_no_expone_parametros_sensibles(): void
    {
        $llaveSecreta = 'KEY_TRAZA_SECRETA_ABC';
        $passphraseSecreta = 'PASS_TRAZA_SECRETA_XYZ';

        try {
            $this->invocarConFallo($llaveSecreta, $passphraseSecreta);
            $this->fail('Se esperaba RuntimeException.');
        } catch (RuntimeException $e) {
            $traceText = $e->getTraceAsString() . json_encode($e->getTrace());
            $this->assertStringNotContainsString($llaveSecreta, $traceText);
            $this->assertStringNotContainsString($passphraseSecreta, $traceText);
        }
    }

    public function test_wipe_limpia_credenciales_de_memoria(): void
    {
        $credenciales = CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: 'KEY_PARA_LIMPIAR',
            passphrase: 'PASS_PARA_LIMPIAR',
        );

        $this->assertNotNull($credenciales->llavePrivadaContenido());
        $this->assertNotNull($credenciales->passphrase());

        $credenciales->wipe();

        $this->assertNull($credenciales->llavePrivadaContenido());
        $this->assertNull($credenciales->passphrase());
    }

    public function test_estado_vigencia_certificado_evalua_correctamente_rangos(): void
    {
        $ahora = CarbonImmutable::parse('2026-06-15 12:00:00');

        $vigente = EstadoVigenciaCertificado::evaluar(
            $ahora->subYear(),
            $ahora->addDays(60),
            diasAlerta: 30,
            referencia: $ahora,
        );
        $this->assertSame(EstadoVigenciaCertificado::VIGENTE, $vigente['estado']);
        $this->assertSame(60, $vigente['dias_restantes']);

        $proximo = EstadoVigenciaCertificado::evaluar(
            $ahora->subYear(),
            $ahora->addDays(15),
            diasAlerta: 30,
            referencia: $ahora,
        );
        $this->assertSame(EstadoVigenciaCertificado::PROXIMO_A_VENCER, $proximo['estado']);
        $this->assertSame(15, $proximo['dias_restantes']);

        $vencido = EstadoVigenciaCertificado::evaluar(
            $ahora->subYears(2),
            $ahora->subDays(5),
            diasAlerta: 30,
            referencia: $ahora,
        );
        $this->assertSame(EstadoVigenciaCertificado::VENCIDO, $vencido['estado']);
        $this->assertLessThan(0, $vencido['dias_restantes']);

        $aunNo = EstadoVigenciaCertificado::evaluar(
            $ahora->addDays(10),
            $ahora->addYear(),
            diasAlerta: 30,
            referencia: $ahora,
        );
        $this->assertSame(EstadoVigenciaCertificado::AUN_NO_VIGENTE, $aunNo['estado']);
    }

    private function invocarConFallo(
        #[SensitiveParameter] string $llave,
        #[SensitiveParameter] string $passphrase,
    ): void {
        CredencialesFirmaData::fromArchivosServidor($llave, $passphrase);
        throw new RuntimeException('Fallo simulado tras construir credenciales.');
    }
}
