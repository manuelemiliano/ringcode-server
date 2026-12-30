<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AuditLog;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\CorrelationContext;
use App\Services\Audit\ResolvedAuditPolicy;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessAuditLog implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Propiedad para guardar los datos crudos que vienen del Middleware o invocaciones directas.
     *
     * @var array<string, mixed>
     */
    public array $data;

    /**
     * Create a new job instance.
     *
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        // Propagación automática de correlation_id desde el contexto activo si no fue provisto
        $existingCorrelation = $data['correlation_id'] ?? null;
        if (! is_string($existingCorrelation) || trim($existingCorrelation) === '') {
            $activeCorrelation = app(CorrelationContext::class)->current();
            if ($activeCorrelation !== null) {
                $data['correlation_id'] = $activeCorrelation;
            }
        }

        $this->data = $data;

        $queueName = config('audit.queue', 'auditoria');
        if (is_string($queueName) && $queueName !== '') {
            $this->onQueue($queueName);
        }
    }

    /**
     * Execute the job in Horizon worker: resolves policy, computes diff, applies deep sanitization,
     * signs HMAC-SHA256 hash chain, and persists to MongoDB (with encrypted disk fallback on failure).
     */
    public function handle(
        AuditPolicyResolver $resolver,
        AuditSanitizer $sanitizer,
        AuditDiffCalculator $diffCalculator,
        AuditIntegrityService $integrityService,
        AuditFallbackStorage $fallbackStorage,
    ): void {
        $document = $this->buildDocument($resolver, $sanitizer, $diffCalculator);

        if ($document === null) {
            return;
        }

        $this->persistWithIntegrityAndFallback($document, $integrityService, $fallbackStorage);
    }

    /**
     * Firma con HMAC-SHA256 encadenado y persiste el documento; ante caída de MongoDB
     * respalda de forma cifrada en disco y emite alerta crítica.
     *
     * @param array<string, mixed> $document
     * @param (\Closure(array<string, mixed>): void)|null $persister Callback inyectable para pruebas.
     * @return array{persisted: bool, fallback_path: string|null, document: array<string, mixed>}
     */
    public function persistWithIntegrityAndFallback(
        array $document,
        AuditIntegrityService $integrityService,
        AuditFallbackStorage $fallbackStorage,
        ?\Closure $persister = null,
    ): array {
        $persist = $persister ?? static function (array $signedDocument): void {
            AuditLog::create($signedDocument);
        };

        $signedSnapshot = $document;

        try {
            $signedSnapshot = $integrityService->signAndPersist($document, function (array $signed) use (&$signedSnapshot, $persist): void {
                $signedSnapshot = $signed;
                $persist($signed);
            });

            return [
                'persisted' => true,
                'fallback_path' => null,
                'document' => $signedSnapshot,
            ];
        } catch (\Throwable $e) {
            if (! isset($signedSnapshot['integridad']) && $integrityService->isEnabled()) {
                $signedSnapshot = $integrityService->signDocument($document, $integrityService->resolveLastHash());
            }

            $fallbackPath = null;
            if ($fallbackStorage->isEnabled()) {
                try {
                    $fallbackPath = $fallbackStorage->store($signedSnapshot, $e->getMessage());
                } catch (\Throwable $fallbackException) {
                    $this->logCriticalAlert(
                        'Fallo crítico en escritura de auditoría a MongoDB y en respaldo cifrado a disco.',
                        $signedSnapshot,
                        $e->getMessage() . ' | Fallback error: ' . $fallbackException->getMessage(),
                        null,
                    );

                    throw $e;
                }
            }

            $this->logCriticalAlert(
                'MongoDB no disponible para auditoría; evento asegurado en respaldo cifrado en disco.',
                $signedSnapshot,
                $e->getMessage(),
                $fallbackPath,
            );

            return [
                'persisted' => false,
                'fallback_path' => $fallbackPath,
                'document' => $signedSnapshot,
            ];
        }
    }

    /**
     * Construye el documento BSON sanitizado (esquema v2 + compatibilidad v1).
     * El cálculo de diff (`antes`, `despues`, `campos_modificados`) ocurre exclusivamente aquí.
     *
     * @return array<string, mixed>|null
     */
    public function buildDocument(
        AuditPolicyResolver $resolver,
        AuditSanitizer $sanitizer,
        ?AuditDiffCalculator $diffCalculator = null,
    ): ?array {
        $policy = $this->resolveEffectivePolicy($resolver);

        if (! $policy->auditable) {
            return null;
        }

        $calculator = $diffCalculator ?? app(AuditDiffCalculator::class);

        $rawPayload = is_array($this->data['payload'] ?? null) ? $this->data['payload'] : [];
        $payloadResult = $sanitizer->sanitizePayload($rawPayload, $policy);

        $rawUrl = $this->stringValue($this->data['url'] ?? null, '');
        $urlResult = $sanitizer->sanitizeUrl($rawUrl, $policy);

        $rawHeaders = is_array($this->data['headers'] ?? null) ? $this->data['headers'] : [];
        /** @var array<string, mixed> $typedHeaders */
        $typedHeaders = $rawHeaders;
        $headersResult = $typedHeaders !== []
            ? $sanitizer->sanitizeHeaders($typedHeaders, $policy)
            : null;

        // Cálculo de Diff Antes / Después exclusivamente en Horizon
        $rawChanges = $this->extractRawChanges();
        $manualBefore = $this->extractTypedMap($this->data['antes'] ?? null);
        $manualAfter = $this->extractTypedMap($this->data['despues'] ?? null);

        $shouldComputeDiff = ($rawChanges !== [] && $policy->requiresDiff())
            || $manualBefore !== null
            || $manualAfter !== null;

        $diffResult = $shouldComputeDiff
            ? $calculator->calculate($rawChanges, $manualBefore, $manualAfter, $policy, $sanitizer)
            : null;

        $allRedacted = array_merge(
            $payloadResult->redactedFields,
            $urlResult['redacted_fields'],
            $headersResult !== null ? $headersResult->redactedFields : [],
            $diffResult !== null ? $diffResult->redactedFields : [],
        );
        /** @var list<string> $redactedFields */
        $redactedFields = array_values(array_unique($allRedacted));

        $createdAt = $this->resolveCreatedAt($this->data['created_at'] ?? null);
        $retencionHasta = $createdAt->copy()->addDays($policy->retentionDays);

        $usuarioId = $this->nullableIntValue($this->data['usuario_id'] ?? null);
        $usuarioNombre = $this->stringValue($this->data['usuario_nombre'] ?? null, 'Invitado');
        $rolActivo = $this->nullableStringValue($this->data['rol_activo'] ?? null);
        $ip = $this->nullableStringValue($this->data['ip'] ?? null) ?? '';
        $userAgent = $this->nullableStringValue($this->data['user_agent'] ?? null) ?? '';

        $permiso = $this->nullableStringValue($this->data['permiso'] ?? null);
        $name = $this->nullableStringValue($this->data['name'] ?? null);
        $modulo = $this->nullableStringValue($this->data['modulo'] ?? null) ?? $policy->module;
        $metodo = $this->stringValue($this->data['metodo'] ?? null, 'INTERNAL');
        $status = $this->intValue($this->data['status'] ?? null, 200);

        $eventUuid = $this->nullableStringValue($this->data['event_uuid'] ?? null) ?? Str::uuid()->toString();
        $correlationId = $this->nullableStringValue($this->data['correlation_id'] ?? null)
            ?? app(CorrelationContext::class)->current();
        $canal = $this->resolveChannel($metodo, $rawUrl);

        $datos = [
            'payload' => $payloadResult->data,
        ];

        if ($headersResult !== null && $headersResult->data !== []) {
            $datos['headers'] = $headersResult->data;
        }

        if ($diffResult !== null && $diffResult->hasChanges()) {
            $datos['antes'] = $diffResult->antes;
            $datos['despues'] = $diffResult->despues;
            $datos['campos_modificados'] = $diffResult->camposModificados;
            if ($diffResult->entidades !== []) {
                $datos['entidades'] = $diffResult->entidades;
            }
        } elseif (is_array($this->data['campos_modificados'] ?? null)) {
            $datos['campos_modificados'] = ResolvedAuditPolicy::normalizeStringList($this->data['campos_modificados']);
        }

        $legalHold = isset($this->data['legal_hold'])
            ? (bool) $this->data['legal_hold']
            : $policy->legalHoldDefault;

        return [
            // Esquema BSON estándar v2
            'event_uuid' => $eventUuid,
            'correlation_id' => $correlationId,
            'canal' => $canal,
            'actor' => [
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'rol_activo' => $rolActivo,
                'ip' => $ip,
                'user_agent' => $userAgent,
            ],
            'accion' => [
                'permiso' => $permiso,
                'nombre' => $name,
                'modulo' => $modulo,
                'metodo' => $metodo,
                'url' => $urlResult['url'],
                'status' => $status,
            ],
            'politica_aplicada' => $policy->toBsonPolicyMetadata($redactedFields),
            'datos' => $datos,
            'legal_hold' => $legalHold,
            'retencion_hasta' => $retencionHasta,
            'created_at' => $createdAt,

            // Campos raíz legados (v1) para compatibilidad total con AuditController, ExportUserDataJob y Dashboard
            'usuario_id' => $usuarioId,
            'usuario_nombre' => $usuarioNombre,
            'permiso' => $permiso,
            'name' => $name,
            'url' => $urlResult['url'],
            'metodo' => $metodo,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'status' => $status,
            'payload' => $payloadResult->data,
        ];
    }

    /**
     * Etiquetas para buscar en Horizon.
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        $rawUser = $this->data['usuario_id'] ?? 'invitado';
        $rawPermiso = $this->data['permiso'] ?? 'sin_permiso';

        $userTag = is_scalar($rawUser) ? (string) $rawUser : 'invitado';
        $accionTag = is_scalar($rawPermiso) ? (string) $rawPermiso : 'sin_permiso';

        $tags = [
            'auditoria',
            'user:' . $userTag,
            'accion:' . $accionTag,
        ];

        $correlationId = $this->nullableStringValue($this->data['correlation_id'] ?? null);
        if ($correlationId !== null) {
            $tags[] = 'correlation:' . $correlationId;
        }

        return $tags;
    }

    /**
     * @param array<string, mixed> $document
     */
    private function logCriticalAlert(
        string $message,
        array $document,
        string $error,
        ?string $fallbackPath,
    ): void {
        $channelRaw = config('audit.fallback.log_channel', 'single');
        $channel = is_string($channelRaw) && $channelRaw !== '' ? $channelRaw : 'single';

        try {
            Log::channel($channel)->critical($message, [
                'event_uuid' => $document['event_uuid'] ?? null,
                'correlation_id' => $document['correlation_id'] ?? null,
                'permiso' => $document['permiso'] ?? null,
                'fallback_path' => $fallbackPath,
                'error' => $error,
            ]);
        } catch (\Throwable) {
            // Evitar fallo secundario si el canal de log también presenta errores
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractRawChanges(): array
    {
        $raw = $this->data['raw_changes'] ?? null;
        if (! is_array($raw)) {
            return [];
        }

        $entries = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $typedItem */
                $typedItem = $item;
                $entries[] = $typedItem;
            }
        }

        return $entries;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractTypedMap(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        /** @var array<string, mixed> $typed */
        $typed = $raw;

        return $typed;
    }

    private function resolveEffectivePolicy(AuditPolicyResolver $resolver): ResolvedAuditPolicy
    {
        if (is_array($this->data['resolved_policy'] ?? null)) {
            /** @var array<string, mixed> $serialized */
            $serialized = $this->data['resolved_policy'];

            return ResolvedAuditPolicy::fromArray($serialized);
        }

        $permissionSlug = $this->nullableStringValue($this->data['permiso'] ?? null);
        $module = $this->nullableStringValue($this->data['modulo'] ?? null);
        $eventKey = $this->nullableStringValue($this->data['event_key'] ?? null) ?? $permissionSlug;

        return $resolver->resolve(
            permissionSlug: $permissionSlug,
            module: $module,
            eventKey: $eventKey,
        );
    }

    private function resolveChannel(string $metodo, string $url): string
    {
        $explicit = $this->nullableStringValue($this->data['canal'] ?? null);
        if ($explicit !== null) {
            return $explicit;
        }

        $upperMethod = strtoupper($metodo);
        if (in_array($upperMethod, ['CLI', 'CRON', 'COMMAND'], true) || strtoupper($url) === 'CLI') {
            return 'cli';
        }
        if ($upperMethod === 'AUTO' || $upperMethod === 'JOB') {
            return 'worker';
        }

        return 'web';
    }

    /**
     * Resuelve `created_at` en UTC truncado a precisión de milisegundos
     * para garantizar paridad exacta con `MongoDB\BSON\UTCDateTime`.
     */
    private function resolveCreatedAt(mixed $raw): Carbon
    {
        $dt = $this->parseCreatedAt($raw)->copy()->utc();

        return $dt->setMicroseconds(intdiv($dt->microsecond, 1000) * 1000);
    }

    private function parseCreatedAt(mixed $raw): Carbon
    {
        if ($raw instanceof Carbon) {
            return $raw;
        }
        if ($raw instanceof \DateTimeInterface) {
            return Carbon::instance($raw);
        }
        if (is_string($raw) && trim($raw) !== '') {
            try {
                return Carbon::parse($raw);
            } catch (\Throwable) {
                return now();
            }
        }

        return now();
    }

    private function stringValue(mixed $value, string $default): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    private function nullableStringValue(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $str = trim((string) $value);

        return $str === '' ? null : $str;
    }

    private function intValue(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    private function nullableIntValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
