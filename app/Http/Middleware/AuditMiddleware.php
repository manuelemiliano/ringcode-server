<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AuditCaptureMode;
use App\Jobs\ProcessAuditLog;
use App\Models\Permission;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSampler;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\CorrelationContext;
use App\Services\Audit\ResolvedAuditPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuditMiddleware
{
    /**
     * Secretos críticos que se eliminan en el hilo HTTP para que nunca transiten en texto plano por Redis.
     *
     * @var list<string>
     */
    private const SYNC_STRIP_FIELDS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        '_token',
        '_method',
        'llave_privada',
        'key_file',
        'key_base64',
        'key_pem',
        'contrasena_llave',
        'password_llave',
        'passphrase',
        'tsa_password',
        'ca_api_token',
    ];

    /**
     * Cabeceras críticas que se redactan antes de encolar en Redis si se capturan cabeceras.
     *
     * @var list<string>
     */
    private const SYNC_REDACT_HEADERS = [
        'authorization',
        'proxy-authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
        'x-auth-token',
        'x-csrf-token',
        'x-xsrf-token',
        'x-sso-secret',
        'x-webhook-signature',
    ];

    public function __construct(
        private readonly AuditPolicyResolver $policyResolver,
        private readonly AuditSampler $sampler,
        private readonly AuditChangeCollector $changeCollector,
        private readonly CorrelationContext $correlationContext,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure(Request): (Response) $next
     * @param string|null $accionManual
     * @return Response
     */
    public function handle(Request $request, Closure $next, ?string $accionManual = null): Response
    {
        // 1. CAPTURAR USUARIO ANTES Y RESOLVER POLÍTICA EFECTIVA EN MICROSEGUNDOS (REDIS O(1))
        /** @var Usuario|null $userBefore */
        $userBefore = auth()->user();

        $context = $this->resolveAuditContext($request, $accionManual);
        $shouldTrackChanges = $context !== null && $context['policy']->requiresDiff();

        if ($shouldTrackChanges) {
            $this->changeCollector->start();
        }

        // 2. EJECUTAR LA PETICIÓN GARANTIZANDO LIMPIEZA DEL COLECTOR EN MEMORIA
        try {
            $response = $next($request);
        } finally {
            $capturedChanges = $shouldTrackChanges
                ? $this->changeCollector->flushAndStop()
                : [];
        }

        if ($context === null) {
            return $response;
        }

        // 3. CAPTURAR USUARIO DESPUÉS Y SELECCIONAR ACTOR
        /** @var Usuario|null $userAfter */
        $userAfter = auth()->user();
        $userToLog = $userAfter ?? $userBefore;

        // 4. PREPARAR PAYLOAD LIGERO Y DESPACHAR ASÍNCRONAMENTE A HORIZON
        $logData = $this->prepararDatos(
            request: $request,
            accion: $context['accion'],
            response: $response,
            user: $userToLog,
            policy: $context['policy'],
            name: $context['name'],
            module: $context['module'],
            eventKey: $context['event_key'],
            rawChanges: $capturedChanges,
        );

        ProcessAuditLog::dispatch($logData);

        return $response;
    }

    /**
     * Evalúa antes de ejecutar el controlador si la petición es auditable y resuelve su política.
     *
     * @return array{
     *     accion: string,
     *     policy: ResolvedAuditPolicy,
     *     name: string|null,
     *     module: string|null,
     *     event_key: string|null
     * }|null
     */
    private function resolveAuditContext(Request $request, ?string $accionManual): ?array
    {
        if ($accionManual !== null && trim($accionManual) !== '') {
            $eventKey = trim($accionManual);
            $policy = $this->policyResolver->resolveForEvent($eventKey);

            if (! $policy->auditable) {
                return null;
            }

            if (! $this->sampler->shouldSample($policy->samplingRate, $request->method())) {
                return null;
            }

            return [
                'accion' => $eventKey,
                'policy' => $policy,
                'name' => 'noname',
                'module' => $policy->module,
                'event_key' => $eventKey,
            ];
        }

        $route = Route::current();
        if ($route === null) {
            return null;
        }

        $permisoSlug = $this->extractPermissionSlug($route->gatherMiddleware());
        if ($permisoSlug === null) {
            return null;
        }

        $permissionMeta = $this->resolvePermissionMetadata($permisoSlug);
        if (! $permissionMeta['auditable']) {
            return null;
        }

        $routeName = $route->getName() ?? '';
        $isFormView = $request->isMethod('GET')
            && (str_ends_with($routeName, '.create') || str_ends_with($routeName, '.edit'));

        if ($isFormView) {
            return null;
        }

        $policy = $this->policyResolver->resolveForPermission($permisoSlug, $permissionMeta['module']);

        if (! $policy->auditable) {
            return null;
        }

        if (! $this->sampler->shouldSample($policy->samplingRate, $request->method())) {
            return null;
        }

        return [
            'accion' => $permisoSlug,
            'policy' => $policy,
            'name' => $permissionMeta['name'],
            'module' => $permissionMeta['module'] ?? $policy->module,
            'event_key' => null,
        ];
    }

    /**
     * Extrae el slug de permiso de los middlewares `can:slug`.
     *
     * @param array<int, mixed> $middlewares
     */
    private function extractPermissionSlug(array $middlewares): ?string
    {
        foreach ($middlewares as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $parts = explode(':', $middleware, 2);
                $slug = isset($parts[1]) ? trim($parts[1]) : '';

                return $slug !== '' ? $slug : null;
            }
        }

        return null;
    }

    /**
     * Resuelve metadatos mínimos del permiso desde caché o base de datos.
     *
     * @return array{auditable: bool, name: string|null, module: string|null}
     */
    private function resolvePermissionMetadata(string $permisoSlug): array
    {
        $fetch = static function () use ($permisoSlug): array {
            $perm = Permission::query()->where('slug', $permisoSlug)->first();

            return [
                'auditable' => $perm instanceof Permission && (bool) $perm->auditable,
                'name' => $perm instanceof Permission ? $perm->name : null,
                'module' => $perm instanceof Permission ? $perm->module : null,
            ];
        };

        if (app()->environment('testing')) {
            return $fetch();
        }

        /** @var mixed $cached */
        $cached = Cache::remember("audit_check_{$permisoSlug}", 3600, $fetch);

        if (! is_array($cached)) {
            return ['auditable' => false, 'name' => null, 'module' => null];
        }

        $rawName = $cached['name'] ?? null;
        $rawModule = $cached['module'] ?? null;

        return [
            'auditable' => isset($cached['auditable']) && (bool) $cached['auditable'],
            'name' => is_string($rawName) ? $rawName : null,
            'module' => is_string($rawModule) ? $rawModule : null,
        ];
    }

    /**
     * Limpia el array de datos para que sea serializable en Redis (UploadedFile -> metadata).
     *
     * @param array<mixed, mixed> $data
     * @return array<mixed, mixed>
     */
    private function cleanPayload(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof UploadedFile) {
                $data[$key] = [
                    'filename' => $value->getClientOriginalName(),
                    'mime_type' => $value->getMimeType(),
                    'size_kb' => round($value->getSize() / 1024, 2),
                    '_type' => 'file_upload',
                ];
            } elseif (is_array($value)) {
                $data[$key] = $this->cleanPayload($value);
            }
        }

        return $data;
    }

    /**
     * Prepara los datos ligeros para despachar al worker ProcessAuditLog en Horizon.
     *
     * @param list<array{
     *     entity: string,
     *     entity_id: int|string|null,
     *     event: string,
     *     before: array<string, mixed>,
     *     after: array<string, mixed>
     * }> $rawChanges
     * @return array<string, mixed>
     */
    private function prepararDatos(
        Request $request,
        string $accion,
        Response $response,
        ?Usuario $user,
        ResolvedAuditPolicy $policy,
        ?string $name = null,
        ?string $module = null,
        ?string $eventKey = null,
        array $rawChanges = [],
    ): array {
        /** @var array<string, mixed> $cleanPayload */
        $cleanPayload = [];

        if ($policy->capturesPayload()) {
            $rawData = $request->except(self::SYNC_STRIP_FIELDS);
            $cleaned = $this->cleanPayload($rawData);
            /** @var array<string, mixed> $typedCleaned */
            $typedCleaned = $cleaned;
            $cleanPayload = $typedCleaned;
        }

        $headers = $policy->captureMode === AuditCaptureMode::FullSanitized
            ? $this->extractSafeHeaders($request)
            : [];

        $correlationId = $this->extractCorrelationId($request);

        return [
            'event_uuid' => Str::uuid()->toString(),
            'correlation_id' => $correlationId,
            'canal' => $this->detectChannel($request, $eventKey),
            'usuario_id' => $user?->id,
            'usuario_nombre' => $user !== null ? $user->usuario : 'Invitado',
            'rol_activo' => $this->extractActiveRole($user),
            'permiso' => $accion,
            'event_key' => $eventKey,
            'modulo' => $module,
            'name' => $name,
            'url' => $request->fullUrl(),
            'metodo' => $request->method(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => $response->getStatusCode(),
            'payload' => $cleanPayload,
            'headers' => $headers,
            'raw_changes' => $rawChanges,
            'resolved_policy' => $policy->toArray(),
            'created_at' => now(),
        ];
    }

    /**
     * Detecta el canal de origen de la petición.
     */
    private function detectChannel(Request $request, ?string $eventKey): string
    {
        if ($eventKey !== null) {
            $lowerEvent = strtolower($eventKey);
            if (str_contains($lowerEvent, 'soap')) {
                return 'api_soap';
            }
            if (str_contains($lowerEvent, 'webhook')) {
                return 'webhook';
            }
            if (str_contains($lowerEvent, 'api')) {
                return 'api_rest';
            }
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return 'api_rest';
        }

        return 'web';
    }

    /**
     * Extrae el rol activo si la relación `roles` ya está cargada en memoria (cero queries extra).
     */
    private function extractActiveRole(?Usuario $user): ?string
    {
        if ($user === null || ! $user->relationLoaded('roles')) {
            return null;
        }

        $names = $user->roles->pluck('name')->filter(static fn (mixed $name): bool => is_string($name) && $name !== '')->values()->all();

        if ($names === []) {
            return null;
        }

        /** @var list<string> $names */
        return implode(', ', $names);
    }

    /**
     * Extrae correlation_id de atributos, contexto activo o cabeceras HTTP entrantes.
     */
    private function extractCorrelationId(Request $request): ?string
    {
        $attr = $request->attributes->get(CorrelationContext::CONTEXT_KEY);
        if (is_string($attr) && trim($attr) !== '') {
            return trim($attr);
        }

        $fromContext = $this->correlationContext->current();
        if ($fromContext !== null) {
            return $fromContext;
        }

        $header = $request->header($this->correlationContext->headerName()) ?? $request->header('X-Request-Id');
        if (is_string($header) && trim($header) !== '') {
            return $this->correlationContext->sanitizeIncoming($header);
        }

        return null;
    }

    /**
     * Extrae cabeceras de la petición redactando secretos críticos antes de encolar en Redis.
     *
     * @return array<string, mixed>
     */
    private function extractSafeHeaders(Request $request): array
    {
        $result = [];

        foreach ($request->headers->all() as $name => $values) {
            $lower = strtolower($name);
            if (in_array($lower, self::SYNC_REDACT_HEADERS, true)) {
                $result[$name] = AuditSanitizer::REDACTED_PLACEHOLDER;

                continue;
            }

            $result[$name] = count($values) === 1 ? $values[0] : $values;
        }

        return $result;
    }
}
