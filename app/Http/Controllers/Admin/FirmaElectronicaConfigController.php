<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Exceptions\FirmaElectronica\FirmaElectronicaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FirmaElectronica\ActualizarConfiguracionFirmaRequest;
use App\Http\Requests\FirmaElectronica\CargarCaBundleRequest;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\FirmaElectronicaDiagnosticoService;
use App\Services\FirmaElectronica\FirmaElectronicaManager;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Models\ConfiguracionSistema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class FirmaElectronicaConfigController extends Controller
{
    public function index(
        FirmaElectronicaConfigResolver $config,
        FirmaElectronicaManager $manager,
    ): View {
        $tsaPasswordSet = $config->tsaPassword() !== null && $config->tsaPassword() !== '';
        $caApiTokenSet = $config->caApiToken() !== null && $config->caApiToken() !== '';

        return view('admin.firma-electronica.configuracion', [
            'pageTitle' => 'Configuración de Firma Electrónica',
            'availableDrivers' => $manager->availableDrivers(),
            'algoritmos' => AlgoritmoFirma::cases(),
            'tsaPasswordSet' => $tsaPasswordSet,
            'caApiTokenSet' => $caApiTokenSet,
            'settings' => [
                'enabled' => $config->isEnabled(),
                'driver' => $config->defaultDriver(),
                'default_algorithm' => $config->defaultAlgorithm()->value,
                'allowed_algorithms' => array_map(
                    static fn (AlgoritmoFirma $algo): string => $algo->value,
                    $config->allowedAlgorithms(),
                ),
                'allow_server_side_mode' => $config->allowServerSideMode(),
                'allow_client_side_mode' => $config->allowClientSideMode(),
                'certificado_alerta_vencimiento_dias' => $config->certificadoAlertaVencimientoDias(),
                'verify_ca_chain' => $config->verifyCaChain(),
                'ca_bundle_path' => $config->caBundlePath(),
                'revocation_enabled' => $config->revocationEnabled(),
                'revocation_driver' => $config->revocationDriver() ?? 'http_ocsp_crl',
                'ocsp_url' => $config->ocspUrl() ?? '',
                'crl_url' => $config->crlUrl() ?? '',
                'revocation_fail_open' => $config->revocationFailOpen(),
                'revocation_timeout_seconds' => $config->revocationTimeoutSeconds(),
                'revocation_cache_ttl_seconds' => $config->revocationCacheTtlSeconds(),
                'timestamp_enabled' => $config->timestampEnabled(),
                'timestamp_required' => $config->timestampRequired(),
                'timestamp_driver' => $config->timestampDriver() ?? 'rfc3161_http',
                'tsa_url' => $config->tsaUrl() ?? '',
                'tsa_username' => $config->tsaUsername() ?? '',
                'timestamp_timeout_seconds' => $config->timestampTimeoutSeconds(),
                'require_rfc_match' => $config->requireRfcMatch(),
                'require_curp_match' => $config->requireCurpMatch(),
                'store_user_certificates' => $config->storeUserCertificates(),
                'store_timestamp_tokens' => $config->storeTimestampTokens(),
                'storage_disk' => $config->storageDisk(),
                'storage_base_dir' => $config->storageBaseDir(),
                'max_cert_size_kb' => $config->maxCertSizeKb(),
                'max_ca_bundle_size_kb' => $config->maxCaBundleSizeKb(),
            ],
        ]);
    }

    public function update(
        ActualizarConfiguracionFirmaRequest $request,
        FirmaElectronicaConfigResolver $config,
    ): RedirectResponse {
        $validated = $request->validated();

        $booleanKeys = [
            'firma_electronica_enabled',
            'firma_electronica_allow_server_side_mode',
            'firma_electronica_allow_client_side_mode',
            'firma_electronica_verify_ca_chain',
            'firma_electronica_revocation_enabled',
            'firma_electronica_revocation_fail_open',
            'firma_electronica_timestamp_enabled',
            'firma_electronica_timestamp_required',
            'firma_electronica_require_rfc_match',
            'firma_electronica_require_curp_match',
            'firma_electronica_store_user_certificates',
            'firma_electronica_store_timestamp_tokens',
        ];

        foreach ($booleanKeys as $key) {
            $this->persistConfigValue(
                $key,
                $request->boolean($key) ? 'true' : 'false',
                'boolean',
            );
        }

        $numberKeys = [
            'firma_electronica_certificado_alerta_vencimiento_dias',
            'firma_electronica_revocation_timeout_seconds',
            'firma_electronica_revocation_cache_ttl_seconds',
            'firma_electronica_timestamp_timeout_seconds',
        ];

        foreach ($numberKeys as $key) {
            $raw = $validated[$key] ?? 0;
            $intVal = is_numeric($raw) ? (int) $raw : 0;
            $this->persistConfigValue($key, (string) $intVal, 'number');
        }

        $defaultAlgorithm = is_string($validated['firma_electronica_default_algorithm'] ?? null)
            ? $validated['firma_electronica_default_algorithm']
            : AlgoritmoFirma::SHA256->value;

        /** @var list<string> $allowedAlgorithms */
        $allowedAlgorithms = is_array($validated['firma_electronica_allowed_algorithms'] ?? null)
            ? array_values(array_filter($validated['firma_electronica_allowed_algorithms'], 'is_string'))
            : [];

        if (! in_array($defaultAlgorithm, $allowedAlgorithms, true)) {
            $allowedAlgorithms[] = $defaultAlgorithm;
        }

        $this->persistConfigValue(
            'firma_electronica_allowed_algorithms',
            json_encode(array_values(array_unique($allowedAlgorithms)), JSON_THROW_ON_ERROR),
            'array',
        );

        $stringKeys = [
            'firma_electronica_driver',
            'firma_electronica_default_algorithm',
            'firma_electronica_revocation_driver',
            'firma_electronica_ocsp_url',
            'firma_electronica_crl_url',
            'firma_electronica_timestamp_driver',
            'firma_electronica_tsa_url',
            'firma_electronica_tsa_username',
        ];

        foreach ($stringKeys as $key) {
            $val = $validated[$key] ?? '';
            $this->persistConfigValue($key, is_string($val) ? trim($val) : '', 'string');
        }

        $this->updateSecretKey(
            key: 'firma_electronica_tsa_password',
            newValue: is_string($validated['firma_electronica_tsa_password'] ?? null)
                ? $validated['firma_electronica_tsa_password']
                : null,
            clear: $request->boolean('clear_tsa_password'),
            config: $config,
        );

        $this->updateSecretKey(
            key: 'firma_electronica_ca_api_token',
            newValue: is_string($validated['firma_electronica_ca_api_token'] ?? null)
                ? $validated['firma_electronica_ca_api_token']
                : null,
            clear: $request->boolean('clear_ca_api_token'),
            config: $config,
        );

        $config->flushCache();

        return back()->with('success', 'Configuración de Firma Electrónica actualizada correctamente.');
    }

    public function storeCaBundle(
        CargarCaBundleRequest $request,
        FirmaElectronicaStorageService $storage,
        FirmaElectronicaConfigResolver $config,
    ): RedirectResponse {
        $file = $request->file('ca_bundle');
        if ($file === null) {
            return back()->with('error', 'No se recibió ningún archivo de bundle CA.');
        }

        try {
            $content = $file->get();
            if (! is_string($content) || $content === '') {
                return back()->with('error', 'El archivo de bundle CA está vacío.');
            }

            $previousPath = $config->caBundlePath();
            $stored = $storage->guardarCaBundle(Str::uuid()->toString(), $content);

            $this->persistConfigValue('firma_electronica_ca_bundle_path', $stored['path'], 'string');
            $config->flushCache();

            if ($previousPath !== null && $previousPath !== '' && $previousPath !== $stored['path']) {
                $storage->eliminarCertificadoUsuario($config->storageDisk(), $previousPath);
            }

            return back()->with('success', 'Bundle CA cargado y almacenado en MinIO correctamente.');
        } catch (FirmaElectronicaException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable) {
            return back()->with('error', 'No fue posible almacenar el bundle CA en MinIO.');
        }
    }

    public function destroyCaBundle(
        FirmaElectronicaConfigResolver $config,
    ): RedirectResponse {
        $currentPath = $config->caBundlePath();

        if ($currentPath !== null && $currentPath !== '') {
            try {
                $disk = Storage::disk($config->storageDisk());
                if ($disk->exists($currentPath)) {
                    $disk->delete($currentPath);
                }
            } catch (Throwable) {
                // Continuamos limpiando la referencia en BD aunque el objeto ya no exista
            }
        }

        $this->persistConfigValue('firma_electronica_ca_bundle_path', '', 'string');
        $config->flushCache();

        return back()->with('success', 'Bundle CA eliminado correctamente.');
    }

    public function probarConexion(
        Request $request,
        FirmaElectronicaDiagnosticoService $diagnostico,
    ): JsonResponse {
        $servicioInput = $request->input('servicio', 'all');
        $servicio = is_string($servicioInput) ? trim($servicioInput) : 'all';

        $resultados = match ($servicio) {
            'minio' => ['minio' => $diagnostico->probarMinio()],
            'ca_revocacion' => ['ca_revocacion' => $diagnostico->probarCaRevocacion()],
            'tsa' => ['tsa' => $diagnostico->probarTsa()],
            default => $diagnostico->probarTodo(),
        };

        $payload = [];
        $todosExitosos = true;

        foreach ($resultados as $key => $item) {
            if (! $item->exitoso) {
                $todosExitosos = false;
            }

            $payload[$key] = [
                'exitoso' => $item->exitoso,
                'servicio' => $item->servicio,
                'endpoint' => $item->endpoint,
                'http_status' => $item->httpStatus,
                'latencia_ms' => $item->latenciaMs,
                'mensaje' => $item->mensaje,
                'detalles' => $item->detalles,
            ];
        }

        return response()->json([
            'exitoso' => $todosExitosos,
            'resultados' => $payload,
        ]);
    }

    private function persistConfigValue(string $clave, string $valor, string $tipoDato): void
    {
        $record = ConfiguracionSistema::query()->firstOrNew(['clave' => $clave]);
        $record->valor = $valor;
        if (! $record->exists) {
            $record->tipo_dato = $tipoDato;
            $record->categoria = FirmaElectronicaConfigResolver::CATEGORIA;
        }
        $record->save();

        Cache::forget("sys_config_{$clave}");
    }

    private function updateSecretKey(
        string $key,
        ?string $newValue,
        bool $clear,
        FirmaElectronicaConfigResolver $config,
    ): void {
        if ($clear) {
            $this->persistConfigValue($key, '', 'string');

            return;
        }

        if ($newValue !== null && trim($newValue) !== '') {
            $this->persistConfigValue($key, $config->encryptSecret(trim($newValue)), 'string');
        }
    }
}
