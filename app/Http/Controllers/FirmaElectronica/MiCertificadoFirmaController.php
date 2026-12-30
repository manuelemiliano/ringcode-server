<?php

declare(strict_types=1);

namespace App\Http\Controllers\FirmaElectronica;

use App\Exceptions\FirmaElectronica\FirmaElectronicaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FirmaElectronica\CargarCertificadoUsuarioRequest;
use App\Http\Requests\FirmaElectronica\ProbarLlavePrivadaRequest;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

class MiCertificadoFirmaController extends Controller
{
    public function index(
        Request $request,
        FirmaElectronicaConfigResolver $config,
    ): View {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $certificados = $usuario->certificadosFirmaElectronica()
            ->orderByDesc('es_predeterminado')
            ->orderByDesc('created_at')
            ->get();

        $alertaDias = $config->certificadoAlertaVencimientoDias();

        return view('profile.firma-electronica.index', [
            'pageTitle' => 'Mi Firma Electrónica',
            'certificados' => $certificados,
            'alertaDias' => $alertaDias,
            'storeUserCertificatesEnabled' => $config->storeUserCertificates(),
            'usuarioRfc' => $usuario->firmaActorRfc(),
            'usuarioCurp' => $usuario->firmaActorCurp(),
            'requireRfcMatch' => $config->requireRfcMatch(),
            'maxCertSizeKb' => $config->maxCertSizeKb(),
        ]);
    }

    public function store(
        CargarCertificadoUsuarioRequest $request,
        FirmaCertificadoUsuarioService $service,
        FirmaElectronicaConfigResolver $config,
    ): RedirectResponse {
        if (! $config->storeUserCertificates()) {
            return back()->with('error', 'El almacenamiento de certificados personales en bóveda está deshabilitado por el administrador.');
        }

        $file = $request->file('certificado');
        if ($file === null) {
            return back()->with('error', 'No se recibió ningún archivo de certificado (.cer).');
        }

        /** @var Usuario $usuario */
        $usuario = $request->user();

        try {
            $content = $file->get();
            if (! is_string($content) || $content === '') {
                return back()->with('error', 'El archivo de certificado (.cer) está vacío.');
            }

            $aliasInput = $request->input('alias');
            $alias = is_string($aliasInput) && trim($aliasInput) !== '' ? trim($aliasInput) : null;
            $predeterminado = $request->boolean('es_predeterminado', true);
            $rfcInput = $request->input('rfc');
            $rfc = is_string($rfcInput) && trim($rfcInput) !== '' ? strtoupper(trim($rfcInput)) : null;

            DB::transaction(function () use ($usuario, $rfc, $service, $content, $alias, $predeterminado): void {
                if ($usuario->firmaActorRfc() === null && $rfc !== null) {
                    $usuario->setConfig('rfc', $rfc);
                }

                $service->registrarCertificado(
                    usuario: $usuario,
                    contenidoCer: $content,
                    alias: $alias,
                    predeterminado: $predeterminado,
                );
            });

            return back()->with('success', 'Certificado público (.cer) guardado en tu bóveda personal de forma segura.');
        } catch (FirmaElectronicaException $e) {
            return back()->withInput($request->except('certificado'))->with('error', $e->getMessage());
        } catch (Throwable) {
            return back()->withInput($request->except('certificado'))->with('error', 'No fue posible registrar el certificado en tu bóveda personal.');
        }
    }

    public function setDefault(
        FirmaElectronicaCertificadoUsuario $certificado,
        FirmaCertificadoUsuarioService $service,
    ): RedirectResponse {
        Gate::authorize('setDefault', $certificado);

        $service->marcarComoPredeterminado($certificado);

        return back()->with('success', 'Certificado marcado como predeterminado.');
    }

    public function verify(
        Request $request,
        FirmaElectronicaCertificadoUsuario $certificado,
        FirmaCertificadoUsuarioService $service,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('verify', $certificado);

        try {
            $resultado = $service->verificarVigenciaYRevocacion($certificado);

            if ($request->expectsJson()) {
                return response()->json([
                    'vigente' => $resultado['vigente'],
                    'estado_vigencia' => $resultado['estado_vigencia']->value,
                    'estado_vigencia_label' => $resultado['estado_vigencia']->label(),
                    'dias_restantes' => $resultado['dias_restantes'],
                    'cadena_ca_valida' => $resultado['cadena_ca_valida'],
                    'estado_revocacion' => $resultado['revocacion']->estado->value,
                    'estado_revocacion_label' => $resultado['revocacion']->estado->label(),
                    'detalle_revocacion' => $resultado['revocacion']->detalle,
                    'ultima_verificacion_en' => $resultado['certificado']->ultima_verificacion_en?->toIso8601String(),
                ]);
            }

            $mensaje = $resultado['vigente']
                ? 'Certificado vigente y válido (Estado CA: '.$resultado['revocacion']->estado->label().').'
                : 'Atención: el certificado presenta observaciones (Vigencia: '.$resultado['estado_vigencia']->label().', Revocación: '.$resultado['revocacion']->estado->label().').';

            return back()->with($resultado['vigente'] ? 'success' : 'warning', $mensaje);
        } catch (FirmaElectronicaException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'vigente' => false,
                    'codigo' => $e->codigoAuditable(),
                    'mensaje' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function testKey(
        ProbarLlavePrivadaRequest $request,
        FirmaElectronicaCertificadoUsuario $certificado,
        FirmaCertificadoUsuarioService $service,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('verify', $certificado);

        $file = $request->file('llave_privada');
        if ($file === null) {
            return $this->testKeyErrorResponse($request, 'No se recibió el archivo de llave privada (.key).');
        }

        $keyContent = '';
        $passphrase = '';

        try {
            $rawContent = $file->get();
            if (! is_string($rawContent) || $rawContent === '') {
                return $this->testKeyErrorResponse($request, 'El archivo de llave privada (.key) está vacío.');
            }

            $keyContent = $rawContent;
            $passInput = $request->input('contrasena_llave', '');
            $passphrase = is_string($passInput) ? $passInput : '';

            $valida = $service->probarCorrespondenciaLlave($certificado, $keyContent, $passphrase);

            if ($request->expectsJson()) {
                return response()->json([
                    'valida' => $valida,
                    'mensaje' => $valida
                        ? 'La llave privada y la contraseña corresponden exactamente a este certificado.'
                        : 'La llave privada no corresponde a este certificado.',
                ], $valida ? 200 : 422);
            }

            return back()->with(
                $valida ? 'success' : 'error',
                $valida
                    ? 'La llave privada y la contraseña corresponden exactamente a este certificado.'
                    : 'La llave privada no corresponde a este certificado.',
            );
        } catch (FirmaElectronicaException $e) {
            return $this->testKeyErrorResponse($request, $e->getMessage(), $e->codigoAuditable());
        } finally {
            if (function_exists('sodium_memzero')) {
                if ($keyContent !== '') {
                    $bufKey = $keyContent;
                    sodium_memzero($bufKey);
                }
                if ($passphrase !== '') {
                    $bufPass = $passphrase;
                    sodium_memzero($bufPass);
                }
            }
            $keyContent = '';
            $passphrase = '';
        }
    }

    public function destroy(
        FirmaElectronicaCertificadoUsuario $certificado,
        FirmaCertificadoUsuarioService $service,
    ): RedirectResponse {
        Gate::authorize('delete', $certificado);

        $service->eliminarCertificado($certificado);

        return back()->with('success', 'Certificado eliminado de tu bóveda personal y de MinIO.');
    }

    private function testKeyErrorResponse(
        Request $request,
        string $mensaje,
        string $codigo = 'llave_invalida',
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json([
                'valida' => false,
                'codigo' => $codigo,
                'mensaje' => $mensaje,
            ], 422);
        }

        return back()->with('error', $mensaje);
    }
}
