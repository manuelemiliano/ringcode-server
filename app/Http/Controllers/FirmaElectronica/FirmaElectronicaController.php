<?php

declare(strict_types=1);

namespace App\Http\Controllers\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\FirmaElectronicaException;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FirmaElectronica\EjecutarFirmaElectronicaRequest;
use App\Http\Requests\FirmaElectronica\PrevisualizarCertificadoRequest;
use App\Http\Requests\FirmaElectronica\VerificarFirmaElectronicaRequest;
use App\Models\Usuario;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionData;
use App\Services\FirmaElectronica\FirmableTargetRegistry;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\FirmaElectronicaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class FirmaElectronicaController extends Controller
{
    public function previsualizarCertificado(
        PrevisualizarCertificadoRequest $request,
        FirmaElectronicaService $service,
    ): JsonResponse {
        try {
            $contenidoCer = $this->extraerContenidoCertificado(
                file: $request->file('certificado'),
                base64: $request->input('certificado_base64'),
            );

            if ($contenidoCer === null || $contenidoCer === '') {
                throw new CertificadoInvalidoException(
                    'Debe proporcionar un certificado (.cer) válido para previsualizar.',
                    'certificado_requerido',
                );
            }

            $info = $service->previsualizarCertificado($contenidoCer);

            return response()->json([
                'numero_serie' => $info->numeroSerie,
                'nombre_comun' => $info->nombreComun,
                'rfc' => $info->rfc,
                'curp' => $info->curp,
                'emisor_dn' => $info->emisorDn,
                'sujeto_dn' => $info->sujetoDn,
                'vigente_desde' => $info->vigenteDesde->toIso8601String(),
                'vigente_hasta' => $info->vigenteHasta->toIso8601String(),
                'estado_vigencia' => $info->estadoVigencia->value,
                'estado_vigencia_label' => $info->estadoVigencia->label(),
                'dias_restantes' => $info->diasRestantes,
                'algoritmo_llave_publica' => $info->algoritmoLlavePublica,
                'huella_sha256' => $info->huellaSha256,
            ]);
        } catch (FirmaElectronicaException $e) {
            return response()->json([
                'codigo' => $e->codigoAuditable(),
                'mensaje' => $e->getMessage(),
            ], 422);
        }
    }

    public function firmar(
        EjecutarFirmaElectronicaRequest $request,
        FirmaElectronicaService $service,
        FirmableTargetRegistry $targetRegistry,
        FirmaElectronicaConfigResolver $config,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $llaveContenido = '';
        $passphrase = '';
        $credenciales = null;

        try {
            $contexto = $request->string('contexto')->trim()->toString();
            $firmableType = $request->string('firmable_type')->trim()->toString();
            $firmableId = $request->string('firmable_id')->trim()->toString();

            /** @var array<string, mixed> $metadatos */
            $metadatos = is_array($request->input('metadatos')) ? $request->input('metadatos') : [];

            if ($firmableType !== '' && $firmableId !== '' && $targetRegistry->hasResolver($contexto)) {
                $objetivo = $targetRegistry->resolve($contexto, $firmableType, $firmableId, $usuario);
            } else {
                $cadena = $request->input('cadena_original');
                $contenidoDoc = $request->input('contenido_documento');
                $cadenaOriginal = is_string($cadena) && $cadena !== ''
                    ? $cadena
                    : (is_string($contenidoDoc) ? $contenidoDoc : '');

                if ($cadenaOriginal === '') {
                    return response()->json([
                        'codigo' => 'cadena_original_requerida',
                        'mensaje' => 'Debe especificar una cadena original o un documento firmable válido.',
                    ], 422);
                }

                $objetivo = new FirmaPayloadData(
                    tipo: $firmableType !== '' ? $firmableType : 'documento_generico',
                    id: $firmableId !== '' ? $firmableId : Str::uuid()->toString(),
                    cadenaOriginal: $cadenaOriginal,
                    metadatos: $metadatos,
                );
            }

            $modoRaw = $request->input('modo');
            $modo = is_string($modoRaw) && $modoRaw !== ''
                ? (ModoFirmaElectronica::tryFrom($modoRaw) ?? ModoFirmaElectronica::SERVIDOR)
                : ModoFirmaElectronica::SERVIDOR;

            $algoritmoRaw = $request->input('algoritmo');
            $algoritmo = is_string($algoritmoRaw) && $algoritmoRaw !== ''
                ? (AlgoritmoFirma::tryFromNormalized($algoritmoRaw) ?? $config->defaultAlgorithm())
                : $config->defaultAlgorithm();

            $certUuidRaw = $request->input('certificado_usuario_uuid');
            $certUuid = is_string($certUuidRaw) && trim($certUuidRaw) !== '' ? trim($certUuidRaw) : null;

            $certContenido = $this->extraerContenidoCertificado(
                file: $request->file('certificado'),
                base64: $request->input('certificado_base64'),
            );

            if ($modo === ModoFirmaElectronica::CLIENTE) {
                $firmaBase64Raw = $request->input('firma_base64');
                $firmaBase64 = is_string($firmaBase64Raw) ? trim($firmaBase64Raw) : '';

                $credenciales = CredencialesFirmaData::fromFirmaCliente(
                    firmaBase64: $firmaBase64,
                    certificadoContenido: $certContenido,
                    certificadoUsuarioUuid: $certUuid,
                );
            } else {
                $llaveFile = $request->file('llave_privada');
                $llaveBase64Raw = $request->input('llave_base64');
                $llaveEsBase64 = false;

                if ($llaveFile !== null) {
                    $rawKey = $llaveFile->get();
                    $llaveContenido = is_string($rawKey) ? $rawKey : '';
                } elseif (is_string($llaveBase64Raw) && trim($llaveBase64Raw) !== '') {
                    $llaveContenido = trim($llaveBase64Raw);
                    $llaveEsBase64 = true;
                }

                $passRaw = $request->input('contrasena_llave', '');
                $passphrase = is_string($passRaw) ? $passRaw : '';

                $credenciales = CredencialesFirmaData::fromArchivosServidor(
                    llavePrivadaContenido: $llaveContenido,
                    passphrase: $passphrase,
                    certificadoContenido: $certContenido,
                    certificadoUsuarioUuid: $certUuid,
                    llaveEsBase64: $llaveEsBase64,
                );
            }

            $solicitud = new FirmaSolicitudData(
                contexto: $contexto,
                actor: $usuario,
                objetivo: $objetivo,
                algoritmo: $algoritmo,
                ip: $request->ip(),
                userAgent: $request->userAgent(),
                opciones: ['metadatos' => $metadatos],
            );

            $resultado = $service->firmar($solicitud, $credenciales);

            return response()->json([
                'uuid' => $resultado->registroUuid,
                'registro_id' => $resultado->registroId,
                'firmado_en' => $resultado->firmadoEn->toIso8601String(),
                'certificado_serie' => $resultado->certificado->numeroSerie,
                'titular' => $resultado->certificado->nombreComun,
                'rfc' => $resultado->certificado->rfc,
                'hash_documento' => $resultado->hashDocumento,
                'algoritmo' => $resultado->algoritmo->value,
                'modo' => $resultado->modo->value,
                'estado_revocacion' => $resultado->revocacion?->estado->value,
                'sello_tiempo_en' => $resultado->selloTiempo?->selladoEn->toIso8601String(),
            ]);
        } catch (FirmaNoAutorizadaException $e) {
            return response()->json([
                'codigo' => $e->codigoAuditable(),
                'mensaje' => $e->getMessage(),
            ], 403);
        } catch (FirmaElectronicaException $e) {
            return response()->json([
                'codigo' => $e->codigoAuditable(),
                'mensaje' => $e->getMessage(),
            ], 422);
        } finally {
            $credenciales?->wipe();
            if (function_exists('sodium_memzero')) {
                if ($llaveContenido !== '') {
                    $bufKey = $llaveContenido;
                    sodium_memzero($bufKey);
                }
                if ($passphrase !== '') {
                    $bufPass = $passphrase;
                    sodium_memzero($bufPass);
                }
            }
            $llaveContenido = '';
            $passphrase = '';
        }
    }

    public function verificar(
        VerificarFirmaElectronicaRequest $request,
        FirmaElectronicaService $service,
    ): JsonResponse {
        try {
            $uuid = $request->string('uuid')->trim()->toString();
            $hash = $request->string('hash_documento')->trim()->toString();

            if ($uuid !== '' || $hash !== '') {
                $resultado = $service->verificarRegistro($uuid !== '' ? $uuid : $hash);
            } else {
                $contenido = $request->input('contenido');
                $firmaBase64 = $request->input('firma_base64');
                $certPem = $request->input('certificado_pem');
                $certFile = $request->file('certificado');

                if ($certFile !== null) {
                    $rawCert = $certFile->get();
                    $certPem = is_string($rawCert) ? $rawCert : $certPem;
                }

                if (! is_string($contenido) || $contenido === '' || ! is_string($firmaBase64) || $firmaBase64 === '' || ! is_string($certPem) || $certPem === '') {
                    return response()->json([
                        'valida' => false,
                        'codigo' => 'parametros_verificacion_incompletos',
                        'mensaje' => 'Proporciona un UUID/hash de registro o el conjunto contenido, firma_base64 y certificado.',
                    ], 422);
                }

                $resultado = $service->verificarFirmaExterna(new FirmaVerificacionData(
                    cadenaOriginal: $contenido,
                    firmaBase64: $firmaBase64,
                    certificadoPem: $certPem,
                ));
            }

            return response()->json([
                'valida' => $resultado->valida,
                'mensaje' => $resultado->mensaje,
                'estado_vigencia' => $resultado->certificado?->estadoVigencia->value,
                'estado_revocacion' => $resultado->estadoRevocacion->value,
                'cadena_ca_valida' => $resultado->detalles['cadena_ca_valida'] ?? null,
                'certificado_serie' => $resultado->certificado?->numeroSerie,
                'titular' => $resultado->certificado?->nombreComun,
                'rfc' => $resultado->certificado?->rfc,
                'verificado_en' => $resultado->verificadoEn->toIso8601String(),
                'detalles' => $resultado->detalles,
            ]);
        } catch (FirmaElectronicaException $e) {
            return response()->json([
                'valida' => false,
                'codigo' => $e->codigoAuditable(),
                'mensaje' => $e->getMessage(),
            ], 422);
        }
    }

    private function extraerContenidoCertificado(mixed $file, mixed $base64): ?string
    {
        if ($file instanceof \Illuminate\Http\UploadedFile) {
            $raw = $file->get();

            return is_string($raw) && $raw !== '' ? $raw : null;
        }

        if (is_string($base64) && trim($base64) !== '') {
            $cleaned = trim($base64);
            if (str_contains($cleaned, '-----BEGIN CERTIFICATE-----')) {
                return $cleaned;
            }

            $decoded = base64_decode($cleaned, true);

            return is_string($decoded) && $decoded !== '' ? $decoded : $cleaned;
        }

        return null;
    }
}
