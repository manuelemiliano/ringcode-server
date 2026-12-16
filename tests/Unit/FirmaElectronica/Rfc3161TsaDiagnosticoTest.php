<?php

declare(strict_types=1);

namespace Tests\Unit\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\FirmaElectronicaDiagnosticoService;
use App\Services\FirmaElectronica\Timestamp\Rfc3161HttpTimestampAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Rfc3161TsaDiagnosticoTest extends TestCase
{
    use RefreshDatabase;

    public function test_diagnostico_tsa_envia_post_rfc3161_sin_credenciales(): void
    {
        config()->set('firma_electronica.policies.timestamp.tsa_url', 'http://timestamp.digicert.com');
        config()->set('firma_electronica.policies.timestamp.tsa_username', null);
        config()->set('firma_electronica.policies.timestamp.tsa_password', null);

        Http::fake([
            'http://timestamp.digicert.com' => Http::response("\x30\x05\x02\x01\x00", 200, [
                'Content-Type' => 'application/timestamp-reply',
            ]),
        ]);

        /** @var FirmaElectronicaDiagnosticoService $diagnostico */
        $diagnostico = app(FirmaElectronicaDiagnosticoService::class);
        $resultado = $diagnostico->probarTsa();

        $this->assertTrue($resultado->exitoso);
        $this->assertSame(200, $resultado->httpStatus);
        $this->assertSame('tsa', $resultado->servicio);

        $expectedBody = app(Rfc3161HttpTimestampAuthority::class)
            ->buildTimeStampReq(hash('sha256', 'probe'), AlgoritmoFirma::SHA256);

        Http::assertSent(function (Request $request) use ($expectedBody): bool {
            return $request->method() === 'POST'
                && $request->url() === 'http://timestamp.digicert.com'
                && str_contains($request->header('Content-Type')[0] ?? '', 'application/timestamp-query')
                && str_contains($request->header('Accept')[0] ?? '', 'application/timestamp-reply')
                && ! $request->hasHeader('Authorization')
                && $request->body() === $expectedBody;
        });
    }

    public function test_diagnostico_tsa_envia_basic_auth_si_hay_usuario_y_falla_con_404(): void
    {
        config()->set('firma_electronica.policies.timestamp.tsa_url', 'http://tsa.ejemplo.test/not-found');
        config()->set('firma_electronica.policies.timestamp.tsa_username', 'usuario-tsa');
        config()->set('firma_electronica.policies.timestamp.tsa_password', 'secreto-tsa');

        Http::fake([
            'http://tsa.ejemplo.test/not-found' => Http::response('Not Found', 404),
        ]);

        /** @var FirmaElectronicaDiagnosticoService $diagnostico */
        $diagnostico = app(FirmaElectronicaDiagnosticoService::class);
        $resultado = $diagnostico->probarTsa();

        $this->assertFalse($resultado->exitoso);
        $this->assertSame(404, $resultado->httpStatus);

        Http::assertSent(function (Request $request): bool {
            $expectedAuth = 'Basic '.base64_encode('usuario-tsa:secreto-tsa');

            return $request->method() === 'POST'
                && ($request->header('Authorization')[0] ?? '') === $expectedAuth;
        });
    }
}
