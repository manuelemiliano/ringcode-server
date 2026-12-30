<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Contracts\FirmaElectronica\FirmaPostProcessor;
use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Events\FirmaElectronica\DocumentoFirmado;
use App\Events\FirmaElectronica\FirmaFallida;
use App\Events\FirmaElectronica\FirmaSolicitada;
use App\Events\FirmaElectronica\FirmaVerificada;
use App\Exceptions\FirmaElectronica\CertificadoInvalidoException;
use App\Exceptions\FirmaElectronica\CertificadoRevocadoException;
use App\Exceptions\FirmaElectronica\FirmaElectronicaException;
use App\Exceptions\FirmaElectronica\FirmaInvalidaException;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use App\Exceptions\FirmaElectronica\IdentidadFirmanteNoCoincideException;
use App\Exceptions\FirmaElectronica\SelloTiempoException;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\FirmaElectronicaRegistro;
use App\Models\Usuario;
use App\Services\Audit\CorrelationContext;
use App\Services\FirmaElectronica\Data\CertificadoInfoData;
use App\Services\FirmaElectronica\Data\CredencialesFirmaData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionData;
use App\Services\FirmaElectronica\Data\FirmaVerificacionResultadoData;
use App\Services\FirmaElectronica\Data\SelloTiempoData;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class FirmaElectronicaService implements FirmaElectronicaContract
{
    /**
     * @var array<string, list<FirmaPostProcessor|class-string<FirmaPostProcessor>>>
     */
    private array $postProcessors = [];

    public function __construct(
        private readonly Container $container,
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly FirmaElectronicaManager $manager,
        private readonly FirmaElectronicaStorageService $storage,
        private readonly X509CertificateParser $parser,
        private readonly FirmaCertificadoUsuarioService $certificadoUsuarioService,
        private readonly FirmaAuthorizationResolver $authorizationResolver,
        private readonly CorrelationContext $correlationContext,
    ) {}

    public function firmar(FirmaSolicitudData $solicitud, CredencialesFirmaData $credenciales): FirmaResultadoData
    {
        $credencialesEfectivas = null;

        try {
            $this->validarPoliticasPrevia($solicitud, $credenciales);

            $this->authorizationResolver->autorizar(
                actor: $solicitud->actor,
                objetivo: $solicitud->objetivo,
                contexto: $solicitud->contexto,
                opciones: $solicitud->opciones,
            );

            FirmaSolicitada::dispatch(
                $solicitud,
                $solicitud->contexto,
                $solicitud->actor,
                $solicitud->objetivo,
            );

            $certificadoContenido = $this->resolverContenidoCertificado($solicitud, $credenciales);
            $certInfo = $this->parser->parse(
                $certificadoContenido,
                $this->config->certificadoAlertaVencimientoDias(),
            );

            if (! $certInfo->estadoVigencia->esVigente()) {
                throw new CertificadoInvalidoException(
                    'El certificado X.509 no se encuentra vigente (estado: '.$certInfo->estadoVigencia->label().').',
                    'certificado_no_vigente',
                    ['numero_serie' => $certInfo->numeroSerie, 'estado_vigencia' => $certInfo->estadoVigencia->value],
                );
            }

            $this->validarCadenaCaSiAplica($certInfo);
            $this->validarIdentidadActor($solicitud, $certInfo);

            $revocacion = $this->manager->revocacionVerifier()->verificar($certInfo);
            if ($revocacion->estado === EstadoRevocacionCertificado::REVOCADO) {
                throw new CertificadoRevocadoException(
                    'El certificado X.509 fue reportado como revocado por la Autoridad Certificadora.',
                    'certificado_revocado',
                    ['numero_serie' => $certInfo->numeroSerie, 'fuente' => $revocacion->fuente],
                );
            }

            if (
                $this->config->revocationEnabled()
                && ! $this->config->revocationFailOpen()
                && $revocacion->estado === EstadoRevocacionCertificado::DESCONOCIDO
            ) {
                throw new CertificadoRevocadoException(
                    'No fue posible confirmar el estado de revocación del certificado ante la Autoridad Certificadora.',
                    'revocacion_desconocida',
                    ['numero_serie' => $certInfo->numeroSerie, 'fuente' => $revocacion->fuente],
                );
            }

            $credencialesEfectivas = $this->construirCredencialesEfectivas($credenciales, $certInfo->certificadoPem);
            $cadenaOriginal = $solicitud->objetivo->firmableCadenaOriginal();
            $driver = $this->manager->driver($solicitud->driver);

            $driverResultado = $driver->firmar($cadenaOriginal, $credencialesEfectivas, $solicitud->algoritmo);
            $hashDocumento = $solicitud->objetivo->firmableHashDocumento($solicitud->algoritmo);

            $registroUuid = Str::uuid()->toString();
            $selloTiempo = $this->obtenerYRespaldarSelloTiempo($registroUuid, $hashDocumento, $solicitud, $driverResultado->firmadoEn);

            return DB::transaction(function () use (
                $solicitud,
                $driverResultado,
                $hashDocumento,
                $registroUuid,
                $revocacion,
                $selloTiempo,
            ): FirmaResultadoData {
                $metadatos = array_merge(
                    $solicitud->objetivo->firmableMetadatos(),
                    $driverResultado->metadatos,
                    array_filter([
                        'correlation_id' => $this->correlationContext->current(),
                    ], static fn (?string $val): bool => $val !== null && $val !== ''),
                );

                $registro = FirmaElectronicaRegistro::query()->create([
                    'uuid' => $registroUuid,
                    'contexto' => $solicitud->contexto,
                    'firmable_type' => $solicitud->objetivo->firmableTipo(),
                    'firmable_id' => (string) $solicitud->objetivo->firmableId(),
                    'actor_type' => $solicitud->actor->firmaActorTipo(),
                    'actor_id' => (string) $solicitud->actor->firmaActorId(),
                    'modo_firma' => $driverResultado->modo,
                    'driver' => $driverResultado->driver,
                    'algoritmo' => $driverResultado->algoritmo,
                    'hash_documento' => $hashDocumento,
                    'cadena_original' => $driverResultado->cadenaOriginal,
                    'firma_digital' => $driverResultado->firmaBase64,
                    'certificado_serie' => $driverResultado->certificado->numeroSerie,
                    'certificado_emisor' => $driverResultado->certificado->emisorDn,
                    'certificado_sujeto_nombre' => $driverResultado->certificado->nombreComun,
                    'certificado_sujeto_rfc' => $driverResultado->certificado->rfc,
                    'certificado_sujeto_curp' => $driverResultado->certificado->curp,
                    'certificado_vigente_desde' => $driverResultado->certificado->vigenteDesde,
                    'certificado_vigente_hasta' => $driverResultado->certificado->vigenteHasta,
                    'certificado_pem' => $driverResultado->certificado->certificadoPem,
                    'estado_revocacion' => $revocacion->estado,
                    'sello_tiempo_token' => $selloTiempo?->tokenBase64,
                    'sello_tiempo_storage_path' => $selloTiempo?->storagePath,
                    'sello_tiempo_en' => $selloTiempo?->selladoEn,
                    'ip' => $solicitud->ip ?? $this->safeRequestIp(),
                    'user_agent' => $solicitud->userAgent ?? $this->safeRequestUserAgent(),
                    'metadatos_json' => $metadatos !== [] ? $metadatos : null,
                    'firmado_en' => $driverResultado->firmadoEn,
                ]);

                $resultadoFinal = new FirmaResultadoData(
                    firmaBase64: $driverResultado->firmaBase64,
                    hashDocumento: $hashDocumento,
                    cadenaOriginal: $driverResultado->cadenaOriginal,
                    algoritmo: $driverResultado->algoritmo,
                    modo: $driverResultado->modo,
                    driver: $driverResultado->driver,
                    certificado: $driverResultado->certificado,
                    firmadoEn: $driverResultado->firmadoEn,
                    revocacion: $revocacion,
                    selloTiempo: $selloTiempo,
                    registroUuid: $registro->uuid,
                    registroId: (int) $registro->id,
                    metadatos: $metadatos,
                );

                $this->ejecutarPostProcessors($resultadoFinal, $solicitud);

                DocumentoFirmado::dispatch(
                    $registro,
                    $solicitud->objetivo,
                    $solicitud->contexto,
                    $resultadoFinal,
                );

                return $resultadoFinal;
            });
        } catch (FirmaElectronicaException $e) {
            FirmaFallida::dispatch(
                $solicitud->contexto,
                $solicitud->actor,
                $e->codigoAuditable(),
                $e->getMessage(),
                array_merge($e->metadatos(), [
                    'firmable_type' => $solicitud->objetivo->firmableTipo(),
                    'firmable_id' => (string) $solicitud->objetivo->firmableId(),
                ]),
            );

            throw $e;
        } catch (Throwable $e) {
            FirmaFallida::dispatch(
                $solicitud->contexto,
                $solicitud->actor,
                'error_interno_firma',
                'Error inesperado durante el proceso de firma electrónica.',
                [
                    'firmable_type' => $solicitud->objetivo->firmableTipo(),
                    'firmable_id' => (string) $solicitud->objetivo->firmableId(),
                ],
            );

            throw $e;
        } finally {
            $credenciales->wipe();
            if ($credencialesEfectivas instanceof CredencialesFirmaData && $credencialesEfectivas !== $credenciales) {
                $credencialesEfectivas->wipe();
            }
        }
    }

    public function previsualizarCertificado(string $contenidoCer): CertificadoInfoData
    {
        return $this->parser->parse(
            $contenidoCer,
            $this->config->certificadoAlertaVencimientoDias(),
        );
    }

    public function verificarRegistro(FirmaElectronicaRegistro|string $uuidOHash): FirmaVerificacionResultadoData
    {
        $registro = $uuidOHash instanceof FirmaElectronicaRegistro
            ? $uuidOHash
            : FirmaElectronicaRegistro::query()
                ->where('uuid', $uuidOHash)
                ->orWhere('hash_documento', $uuidOHash)
                ->latest('firmado_en')
                ->first();

        if (! $registro instanceof FirmaElectronicaRegistro) {
            throw new FirmaInvalidaException(
                'No se encontró ningún registro de firma electrónica con el identificador indicado.',
                'registro_firma_no_encontrado',
                ['identificador' => $uuidOHash],
            );
        }

        $certInfo = $this->parser->parse(
            $registro->certificado_pem,
            $this->config->certificadoAlertaVencimientoDias(),
        );

        $firmaValida = $this->manager->driver($registro->driver)->verificarFirma(
            cadenaOriginal: $registro->cadena_original,
            firmaBase64: $registro->firma_digital,
            certificadoPem: $certInfo->certificadoPem,
            algoritmo: $registro->algoritmo,
        );

        $cadenaCaValida = null;
        if ($this->config->verifyCaChain()) {
            $caBundle = $this->storage->leerCaBundleActivo();
            $cadenaCaValida = $caBundle !== null && $this->parser->verificarCadenaCa($certInfo->certificadoPem, $caBundle);
        }

        $estadoRevocacion = $registro->estado_revocacion;
        if ($this->config->revocationEnabled()) {
            $estadoRevocacion = $this->manager->revocacionVerifier()->verificar($certInfo)->estado;
        }

        $certificadoVigente = $certInfo->estadoVigencia->esVigente();
        $valida = $firmaValida
            && $certificadoVigente
            && ($cadenaCaValida ?? true)
            && $estadoRevocacion !== EstadoRevocacionCertificado::REVOCADO;

        $resultado = new FirmaVerificacionResultadoData(
            valida: $valida,
            firmaCriptograficaValida: $firmaValida,
            certificadoVigente: $certificadoVigente,
            estadoRevocacion: $estadoRevocacion,
            verificadoEn: CarbonImmutable::now(),
            certificado: $certInfo,
            mensaje: $valida
                ? 'La firma electrónica es criptográficamente válida y el certificado se encuentra vigente.'
                : 'La verificación de firma electrónica detectó una inconsistencia criptográfica, de vigencia o revocación.',
            registroUuid: $registro->uuid,
            detalles: [
                'driver' => $registro->driver,
                'algoritmo' => $registro->algoritmo->value,
                'cadena_ca_valida' => $cadenaCaValida,
                'firmado_en' => $registro->firmado_en->toIso8601String(),
            ],
        );

        FirmaVerificada::dispatch($resultado, $registro);

        return $resultado;
    }

    public function verificarFirmaExterna(FirmaVerificacionData $verificacion): FirmaVerificacionResultadoData
    {
        $certInfo = $this->parser->parse(
            $verificacion->certificadoPem,
            $this->config->certificadoAlertaVencimientoDias(),
        );

        $firmaValida = $this->manager->driver()->verificarFirma(
            cadenaOriginal: $verificacion->cadenaOriginal,
            firmaBase64: $verificacion->firmaBase64,
            certificadoPem: $certInfo->certificadoPem,
            algoritmo: $verificacion->algoritmo,
        );

        $cadenaCaValida = null;
        if ($verificacion->verificarCadenaCa) {
            $caBundle = $this->storage->leerCaBundleActivo();
            $cadenaCaValida = $caBundle !== null && $this->parser->verificarCadenaCa($certInfo->certificadoPem, $caBundle);
        }

        $estadoRevocacion = EstadoRevocacionCertificado::NO_VERIFICADO;
        if ($verificacion->verificarRevocacion) {
            $estadoRevocacion = $this->manager->revocacionVerifier()->verificar($certInfo)->estado;
        }

        $certificadoVigente = $certInfo->estadoVigencia->esVigente();
        $valida = $firmaValida
            && $certificadoVigente
            && ($cadenaCaValida ?? true)
            && $estadoRevocacion !== EstadoRevocacionCertificado::REVOCADO;

        $resultado = new FirmaVerificacionResultadoData(
            valida: $valida,
            firmaCriptograficaValida: $firmaValida,
            certificadoVigente: $certificadoVigente,
            estadoRevocacion: $estadoRevocacion,
            verificadoEn: CarbonImmutable::now(),
            certificado: $certInfo,
            mensaje: $valida
                ? 'La firma electrónica externa es criptográficamente válida.'
                : 'La firma electrónica externa no superó la validación criptográfica o de certificado.',
            detalles: [
                'algoritmo' => $verificacion->algoritmo->value,
                'cadena_ca_valida' => $cadenaCaValida,
            ],
        );

        FirmaVerificada::dispatch($resultado, null);

        return $resultado;
    }

    /**
     * @param Closure(\App\Contracts\FirmaElectronica\FirmaActor, \App\Contracts\FirmaElectronica\Firmable, array<string, mixed>): bool $callback
     */
    public function registerAuthorizer(string $contexto, Closure $callback): void
    {
        $this->authorizationResolver->registerAuthorizer($contexto, $callback);
    }

    public function registerPostProcessor(string $contexto, FirmaPostProcessor|string $processor): void
    {
        $normalized = trim($contexto);
        if ($normalized === '') {
            throw new InvalidArgumentException('El contexto del post-procesador no puede estar vacío.');
        }

        /** @var FirmaPostProcessor|class-string<FirmaPostProcessor> $processor */
        $this->postProcessors[$normalized][] = $processor;
    }

    public function registrarPostProcessor(string $contexto, FirmaPostProcessor|string $processor): void
    {
        $this->registerPostProcessor($contexto, $processor);
    }

    private function validarPoliticasPrevia(FirmaSolicitudData $solicitud, CredencialesFirmaData $credenciales): void
    {
        if (! $this->config->isEnabled()) {
            throw new FirmaNoAutorizadaException(
                'El módulo de Firma Electrónica se encuentra deshabilitado en la configuración del sistema.',
                'modulo_deshabilitado',
            );
        }

        if (! $this->config->isModoPermitido($credenciales->modo)) {
            throw new FirmaNoAutorizadaException(
                "El modo de firma '{$credenciales->modo->value}' no está habilitado por la política vigente.",
                'modo_firma_no_permitido',
                ['modo' => $credenciales->modo->value],
            );
        }

        if (! in_array($solicitud->algoritmo, $this->config->allowedAlgorithms(), true)) {
            throw new FirmaNoAutorizadaException(
                "El algoritmo '{$solicitud->algoritmo->value}' no está permitido por la política vigente.",
                'algoritmo_no_permitido',
                ['algoritmo' => $solicitud->algoritmo->value],
            );
        }
    }

    private function resolverContenidoCertificado(FirmaSolicitudData $solicitud, CredencialesFirmaData $credenciales): string
    {
        if ($credenciales->certificadoUsuarioUuid !== null && trim($credenciales->certificadoUsuarioUuid) !== '') {
            $uuid = trim($credenciales->certificadoUsuarioUuid);
            $certUsuario = FirmaElectronicaCertificadoUsuario::query()
                ->where('uuid', $uuid)
                ->first();

            if (! $certUsuario instanceof FirmaElectronicaCertificadoUsuario || ! $certUsuario->activo) {
                throw new FirmaNoAutorizadaException(
                    'El certificado seleccionado de la bóveda personal no existe o no se encuentra activo.',
                    'certificado_usuario_no_encontrado',
                    ['certificado_uuid' => $uuid],
                );
            }

            if ((string) $certUsuario->usuario_id !== (string) $solicitud->actor->firmaActorId()) {
                throw new FirmaNoAutorizadaException(
                    'No está autorizado para utilizar un certificado perteneciente a otro usuario.',
                    'certificado_usuario_no_autorizado',
                    ['certificado_uuid' => $uuid],
                );
            }

            if ($solicitud->actor instanceof Usuario && Gate::forUser($solicitud->actor)->denies('useForSigning', $certUsuario)) {
                throw new FirmaNoAutorizadaException(
                    'No cuenta con permisos para firmar utilizando este certificado.',
                    'certificado_usuario_no_autorizado',
                    ['certificado_uuid' => $uuid],
                );
            }

            return $this->certificadoUsuarioService->leerContenidoCertificado($certUsuario);
        }

        if ($credenciales->certificadoContenido !== null && trim($credenciales->certificadoContenido) !== '') {
            return $credenciales->certificadoContenido;
        }

        throw new CertificadoInvalidoException(
            'Debe proporcionar un certificado público (.cer) o seleccionar uno registrado en su bóveda personal.',
            'certificado_requerido',
        );
    }

    private function validarCadenaCaSiAplica(CertificadoInfoData $certInfo): void
    {
        if (! $this->config->verifyCaChain()) {
            return;
        }

        $caBundle = $this->storage->leerCaBundleActivo();
        if ($caBundle === null || ! $this->parser->verificarCadenaCa($certInfo->certificadoPem, $caBundle)) {
            throw new CertificadoInvalidoException(
                'El certificado no pertenece a la cadena de confianza de la Autoridad Certificadora configurada.',
                'ca_cadena_invalida',
                ['numero_serie' => $certInfo->numeroSerie],
            );
        }
    }

    private function validarIdentidadActor(FirmaSolicitudData $solicitud, CertificadoInfoData $certInfo): void
    {
        if ($this->config->requireRfcMatch()) {
            $actorRfc = $solicitud->actor->firmaActorRfc();
            $normalizedActorRfc = $actorRfc !== null ? strtoupper(trim($actorRfc)) : null;
            $certRfc = $certInfo->rfc !== null ? strtoupper(trim($certInfo->rfc)) : null;

            if ($normalizedActorRfc === null || $normalizedActorRfc === '' || $certRfc === null || ! hash_equals($normalizedActorRfc, $certRfc)) {
                throw new IdentidadFirmanteNoCoincideException(
                    'El RFC del certificado no coincide con el RFC del usuario firmante.',
                    'rfc_no_coincide',
                    ['certificado_rfc' => $certRfc],
                );
            }
        }

        if ($this->config->requireCurpMatch()) {
            $actorCurp = $solicitud->actor->firmaActorCurp();
            $normalizedActorCurp = $actorCurp !== null ? strtoupper(trim($actorCurp)) : null;
            $certCurp = $certInfo->curp !== null ? strtoupper(trim($certInfo->curp)) : null;

            if ($normalizedActorCurp === null || $normalizedActorCurp === '' || $certCurp === null || ! hash_equals($normalizedActorCurp, $certCurp)) {
                throw new IdentidadFirmanteNoCoincideException(
                    'La CURP del certificado no coincide con la CURP del usuario firmante.',
                    'curp_no_coincide',
                    ['certificado_curp' => $certCurp],
                );
            }
        }
    }

    private function construirCredencialesEfectivas(CredencialesFirmaData $credenciales, string $certificadoPem): CredencialesFirmaData
    {
        if ($credenciales->certificadoContenido !== null && trim($credenciales->certificadoContenido) !== '') {
            return $credenciales;
        }

        if ($credenciales->modo === ModoFirmaElectronica::CLIENTE) {
            return CredencialesFirmaData::fromFirmaCliente(
                firmaBase64: $credenciales->firmaClienteBase64 ?? '',
                certificadoContenido: $certificadoPem,
                certificadoUsuarioUuid: $credenciales->certificadoUsuarioUuid,
            );
        }

        return CredencialesFirmaData::fromArchivosServidor(
            llavePrivadaContenido: $credenciales->llavePrivadaContenido() ?? '',
            passphrase: $credenciales->passphrase() ?? '',
            certificadoContenido: $certificadoPem,
            certificadoUsuarioUuid: $credenciales->certificadoUsuarioUuid,
            llaveEsBase64: $credenciales->llaveEsBase64,
        );
    }

    private function obtenerYRespaldarSelloTiempo(
        string $registroUuid,
        string $hashDocumento,
        FirmaSolicitudData $solicitud,
        CarbonImmutable $fecha,
    ): ?SelloTiempoData {
        if (! $this->config->timestampEnabled()) {
            return null;
        }

        $sello = $this->manager->timestampAuthority()->solicitarSello($hashDocumento, $solicitud->algoritmo);

        if ($sello->tokenBase64 === '') {
            if ($this->config->timestampRequired()) {
                throw new SelloTiempoException(
                    'El sellado de tiempo (TSA) es obligatorio y no pudo obtenerse.',
                    'tsa_requerido',
                );
            }

            return null;
        }

        if (! $this->config->storeTimestampTokens()) {
            return $sello;
        }

        $decoded = base64_decode($sello->tokenBase64, true);
        $contenidoTst = $decoded !== false ? $decoded : $sello->tokenBase64;
        $stored = $this->storage->guardarConstanciaTiempo($registroUuid, $contenidoTst, $fecha);

        return new SelloTiempoData(
            tokenBase64: $sello->tokenBase64,
            selladoEn: $sello->selladoEn,
            autoridad: $sello->autoridad,
            numeroSerieSello: $sello->numeroSerieSello,
            storagePath: $stored['path'],
            metadatos: $sello->metadatos,
        );
    }

    private function ejecutarPostProcessors(FirmaResultadoData $resultado, FirmaSolicitudData $solicitud): void
    {
        $processors = array_merge(
            $this->postProcessors['*'] ?? [],
            $this->postProcessors[$solicitud->contexto] ?? [],
        );

        foreach ($processors as $processor) {
            $instance = is_string($processor) ? $this->container->make($processor) : $processor;
            if (! $instance instanceof FirmaPostProcessor) {
                throw new InvalidArgumentException('El post-procesador registrado debe implementar FirmaPostProcessor.');
            }

            $instance->procesar($resultado, $solicitud->objetivo, $solicitud);
        }
    }

    private function safeRequestIp(): ?string
    {
        if (! app()->bound('request')) {
            return null;
        }

        return request()->ip();
    }

    private function safeRequestUserAgent(): ?string
    {
        if (! app()->bound('request')) {
            return null;
        }

        $ua = request()->userAgent();

        return is_string($ua) ? mb_substr($ua, 0, 500) : null;
    }
}
