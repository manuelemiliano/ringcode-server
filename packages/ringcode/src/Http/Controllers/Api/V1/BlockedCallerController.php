<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RingCode\Http\Resources\BlockedCallerResource;
use RingCode\Models\BlockedCaller;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Services\VisitorBlockingService;

class BlockedCallerController extends Controller
{
    public function __construct(
        private readonly VisitorBlockingService $blockingService,
    ) {}

    /**
     * GET /api/v1/blocked-callers
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $accessibleDoorbellIds = $this->blockingService->accessibleDoorbellIds($user);
        $doorbellUuid = trim($request->string('doorbell_uuid')->toString());
        $includeExpired = $request->boolean('include_expired', false);
        $perPage = min(100, max(1, (int) $request->query('per_page', '50')));

        $query = BlockedCaller::query()
            ->with(['doorbell', 'blockedBy']);

        if ($doorbellUuid !== '') {
            $doorbell = Doorbell::query()->where('uuid', $doorbellUuid)->firstOrFail();
            if (! $doorbell->hasAccess($user)) {
                return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
            }
            $query->where('doorbell_id', $doorbell->id);
        } else {
            $query->where(static function (Builder $scope) use ($accessibleDoorbellIds, $user): void {
                if ($accessibleDoorbellIds !== []) {
                    $scope->whereIn('doorbell_id', $accessibleDoorbellIds)
                        ->orWhere(static function (Builder $global) use ($user): void {
                            $global->whereNull('doorbell_id')
                                ->where('blocked_by_user_id', $user->id);
                        });
                } else {
                    $scope->whereNull('doorbell_id')
                        ->where('blocked_by_user_id', $user->id);
                }
            });
        }

        if (! $includeExpired) {
            $query->active();
        }

        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'data' => BlockedCallerResource::collection($paginator->getCollection())->resolve($request),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ], 200);
    }

    /**
     * GET /api/v1/doorbells/{uuid}/blocked-callers
     */
    public function indexForDoorbell(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $includeExpired = $request->boolean('include_expired', false);
        $perPage = min(100, max(1, (int) $request->query('per_page', '50')));

        $query = $doorbell->blockedCallers()->with(['doorbell', 'blockedBy']);
        if (! $includeExpired) {
            $query->where(static function (Builder $sub): void {
                $sub->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => BlockedCallerResource::collection($paginator->getCollection())->resolve($request),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ], 200);
    }

    /**
     * POST /api/v1/blocked-callers
     */
    public function store(Request $request): JsonResponse
    {
        return $this->handleStore($request, null);
    }

    /**
     * POST /api/v1/doorbells/{uuid}/blocked-callers
     */
    public function storeForDoorbell(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        return $this->handleStore($request, $doorbell);
    }

    /**
     * DELETE /api/v1/blocked-callers/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $block = BlockedCaller::query()->with('doorbell')->findOrFail($id);
        if (! $block->canManage($user)) {
            return response()->json(['message' => 'No tienes permiso para desbloquear este registro.'], 403);
        }

        $block->delete();

        return response()->noContent();
    }

    /**
     * DELETE /api/v1/doorbells/{uuid}/blocked-callers/{id}
     */
    public function destroyForDoorbell(Request $request, string $uuid, int $id): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $block = BlockedCaller::query()
            ->where('doorbell_id', $doorbell->id)
            ->findOrFail($id);

        $block->delete();

        return response()->noContent();
    }

    /**
     * DELETE /api/v1/blocked-callers/caller/{caller_id}
     * Permite desbloquear por caller_id (útil para sincronización directa desde Room en Android).
     */
    public function destroyByCallerId(Request $request, string $callerId): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $cleanCallerId = $this->blockingService->sanitizeIdentifier($callerId);
        if ($cleanCallerId === null) {
            return response()->json(['message' => 'Identificador de visitante inválido.'], 422);
        }

        $doorbellUuid = trim($request->string('doorbell_uuid')->toString());
        $query = BlockedCaller::query()->where('caller_id', $cleanCallerId);

        if ($doorbellUuid !== '') {
            $doorbell = Doorbell::query()->where('uuid', $doorbellUuid)->firstOrFail();
            if (! $doorbell->hasAccess($user)) {
                return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
            }
            $query->where('doorbell_id', $doorbell->id);
        } else {
            $accessibleIds = $this->blockingService->accessibleDoorbellIds($user);
            $query->where(static function (Builder $scope) use ($accessibleIds, $user): void {
                if ($accessibleIds !== []) {
                    $scope->whereIn('doorbell_id', $accessibleIds)
                        ->orWhere(static function (Builder $global) use ($user): void {
                            $global->whereNull('doorbell_id')
                                ->where('blocked_by_user_id', $user->id);
                        });
                } else {
                    $scope->whereNull('doorbell_id')
                        ->where('blocked_by_user_id', $user->id);
                }
            });
        }

        $deleted = $query->delete();
        if ($deleted === 0) {
            return response()->json(['message' => 'Registro de bloqueo no encontrado.'], 404);
        }

        return response()->noContent();
    }

    private function handleStore(Request $request, ?Doorbell $routeDoorbell): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'doorbell_uuid' => ['nullable', 'uuid'],
            'call_uuid' => ['nullable', 'uuid'],
            'caller_id' => ['nullable', 'string', 'min:6', 'max:128'],
            'visitor_device_id' => ['nullable', 'string', 'min:6', 'max:128'],
            'caller_identifier' => ['nullable', 'string', 'min:6', 'max:128'],
            'visitor_id' => ['nullable', 'string', 'min:6', 'max:128'],
            'fingerprint_hash' => ['nullable', 'string', 'min:16', 'max:128'],
            'visitor_fingerprint' => ['nullable', 'string', 'min:16', 'max:128'],
            'caller_label' => ['nullable', 'string', 'max:150'],
            'visitor_name' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'fingerprint_ttl_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'cancel_active_call' => ['nullable', 'boolean'],
        ]);

        $doorbell = $routeDoorbell;
        if ($doorbell === null && is_string($validated['doorbell_uuid'] ?? null) && $validated['doorbell_uuid'] !== '') {
            $doorbell = Doorbell::query()->where('uuid', $validated['doorbell_uuid'])->firstOrFail();
            if (! $doorbell->hasAccess($user)) {
                return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
            }
        }

        $sourceCall = null;
        if (is_string($validated['call_uuid'] ?? null) && $validated['call_uuid'] !== '') {
            $sourceCall = CallLog::query()
                ->with('doorbell')
                ->where('uuid', $validated['call_uuid'])
                ->firstOrFail();

            if (! $sourceCall->doorbell->hasAccess($user)) {
                return response()->json(['message' => 'No tienes acceso a esta llamada.'], 403);
            }

            if ($doorbell instanceof Doorbell && (int) $sourceCall->doorbell_id !== (int) $doorbell->id) {
                return response()->json([
                    'message' => 'La llamada indicada no pertenece a este timbre.',
                ], 422);
            }

            $doorbell ??= $sourceCall->doorbell;
        }

        $rawCallerId = $this->firstNonEmptyString([
            $validated['caller_id'] ?? null,
            $validated['visitor_device_id'] ?? null,
            $validated['caller_identifier'] ?? null,
            $validated['visitor_id'] ?? null,
        ]);
        $callerId = $this->blockingService->sanitizeIdentifier($rawCallerId);

        if ($rawCallerId !== null && $callerId === null) {
            return response()->json([
                'message' => 'El formato de caller_id no es válido.',
            ], 422);
        }

        $rawFingerprint = $this->firstNonEmptyString([
            $validated['fingerprint_hash'] ?? null,
            $validated['visitor_fingerprint'] ?? null,
        ]);
        $fingerprintHash = $this->blockingService->sanitizeFingerprint($rawFingerprint);

        if ($rawFingerprint !== null && $fingerprintHash === null) {
            return response()->json([
                'message' => 'El formato de fingerprint_hash no es válido.',
            ], 422);
        }

        $effectiveCallerId = $callerId ?? $this->blockingService->sanitizeIdentifier($sourceCall?->visitor_device_id);
        $effectiveFingerprint = $fingerprintHash ?? $this->blockingService->sanitizeFingerprint($sourceCall?->visitor_fingerprint);

        if ($effectiveCallerId === null && $effectiveFingerprint === null) {
            return response()->json([
                'message' => 'Debes proporcionar caller_id, fingerprint_hash o una llamada con identificador de visitante.',
            ], 422);
        }

        $callerLabel = $this->firstNonEmptyString([
            $validated['caller_label'] ?? null,
            $validated['visitor_name'] ?? null,
        ]);
        $reason = is_string($validated['reason'] ?? null) ? $validated['reason'] : null;

        $expiresAt = null;
        if (is_string($validated['expires_at'] ?? null) && $validated['expires_at'] !== '') {
            $expiresAt = CarbonImmutable::parse($validated['expires_at']);
        } elseif (isset($validated['duration_hours']) && is_numeric($validated['duration_hours'])) {
            $expiresAt = CarbonImmutable::now()->addHours((int) $validated['duration_hours']);
        }

        $fingerprintTtlDays = isset($validated['fingerprint_ttl_days']) && is_numeric($validated['fingerprint_ttl_days'])
            ? (int) $validated['fingerprint_ttl_days']
            : null;

        $cancelActiveCalls = array_key_exists('cancel_active_call', $validated)
            ? (bool) $validated['cancel_active_call']
            : true;

        $result = $this->blockingService->blockVisitor(
            actor: $user,
            doorbell: $doorbell,
            sourceCall: $sourceCall,
            callerId: $callerId,
            fingerprintHash: $fingerprintHash,
            callerLabel: $callerLabel,
            reason: $reason,
            expiresAt: $expiresAt,
            fingerprintTtlDays: $fingerprintTtlDays,
            cancelActiveCalls: $cancelActiveCalls,
        );

        return response()->json(
            BlockedCallerResource::make($result['block'])->resolve($request),
            $result['created'] ? 201 : 200
        );
    }

    /**
     * @param  list<mixed>  $values
     */
    private function firstNonEmptyString(array $values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
