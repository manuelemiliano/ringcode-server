<?php

declare(strict_types=1);

namespace RingCode\Services;

use App\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RingCode\Events\CallCancelled;
use RingCode\Events\CallEnded;
use RingCode\Jobs\SendCallCancelledFcmJob;
use RingCode\Models\BlockedCaller;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class VisitorBlockingService
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    public function cookieName(): string
    {
        $raw = config('ringcode.visitor_blocking.cookie_name', 'ringcode_visitor_id');
        $clean = is_string($raw) ? trim($raw) : '';

        return $clean !== '' ? $clean : 'ringcode_visitor_id';
    }

    public function defaultBlockedMessage(): string
    {
        $raw = config(
            'ringcode.visitor_blocking.default_blocked_message',
            'No es posible realizar llamadas a este timbre desde este dispositivo.'
        );
        $clean = is_string($raw) ? trim($raw) : '';

        return $clean !== '' ? $clean : 'No es posible realizar llamadas a este timbre desde este dispositivo.';
    }

    public function sanitizeIdentifier(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) < 6 || strlen($trimmed) > 128) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9._:-]+$/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }

    public function sanitizeFingerprint(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));
        if ($normalized === '' || strlen($normalized) < 16 || strlen($normalized) > 128) {
            return null;
        }

        if (preg_match('/^[a-f0-9._:-]+$/', $normalized) !== 1) {
            return null;
        }

        return $normalized;
    }

    public function sanitizeLabel(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $collapsed = preg_replace('/\s+/u', ' ', trim($value));
        if (! is_string($collapsed) || $collapsed === '') {
            return null;
        }

        return mb_substr($collapsed, 0, 150);
    }

    public function defaultCallerLabel(?string $callerId): string
    {
        $alnum = preg_replace('/[^A-Za-z0-9]/', '', (string) $callerId);
        $suffix = strtoupper(substr(is_string($alnum) && $alnum !== '' ? $alnum : '000000', 0, 6));

        return "Visitante #{$suffix}";
    }

    public function hashIp(?string $ip): ?string
    {
        $clean = is_string($ip) ? trim($ip) : '';
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return hash_hmac('sha256', "ip:{$clean}", $this->hmacSecret());
    }

    public function hashSubnet(?string $ip): ?string
    {
        $clean = is_string($ip) ? trim($ip) : '';
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = @inet_pton($clean);
        if (! is_string($packed)) {
            return null;
        }

        if (strlen($packed) === 4) {
            // IPv4 /24
            $masked = substr($packed, 0, 3)."\x00";
            $prefix = @inet_ntop($masked);
            $subnetKey = is_string($prefix) ? "{$prefix}/24" : $clean;
        } elseif (strlen($packed) === 16) {
            // IPv6 /48
            $masked = substr($packed, 0, 6).str_repeat("\x00", 10);
            $prefix = @inet_ntop($masked);
            $subnetKey = is_string($prefix) ? "{$prefix}/48" : $clean;
        } else {
            $subnetKey = $clean;
        }

        return hash_hmac('sha256', "subnet:{$subnetKey}", $this->hmacSecret());
    }

    /**
     * Resuelve o genera el visitor_device_id persistente para una petición pública.
     *
     * @return array{visitor_device_id: string, generated_new: bool}
     */
    public function resolveOrCreateVisitorDeviceId(Request $request): array
    {
        $candidates = [
            $request->header('X-Visitor-Device-Id'),
            $request->header('X-Caller-Id'),
            $this->rawCookieValue($request),
        ];

        foreach ($candidates as $candidate) {
            $clean = $this->sanitizeIdentifier(is_string($candidate) ? $candidate : null);
            if ($clean !== null) {
                return [
                    'visitor_device_id' => $clean,
                    'generated_new' => false,
                ];
            }
        }

        return [
            'visitor_device_id' => (string) Str::uuid(),
            'generated_new' => true,
        ];
    }

    /**
     * Resuelve la identidad híbrida completa del visitante (token persistente + huella + IP/subred).
     *
     * @param  array<string, mixed>  $validated
     * @return array{
     *     caller_id: string,
     *     fingerprint_hash: ?string,
     *     caller_label: string,
     *     ip_hash: ?string,
     *     ip_subnet_hash: ?string,
     *     generated_new_id: bool
     * }
     */
    public function resolveVisitorIdentity(Request $request, array $validated = []): array
    {
        $idCandidates = [
            $validated['visitor_device_id'] ?? null,
            $validated['caller_id'] ?? null,
            $validated['caller_identifier'] ?? null,
            $validated['visitor_id'] ?? null,
            $request->header('X-Visitor-Device-Id'),
            $request->header('X-Caller-Id'),
            $this->rawCookieValue($request),
        ];

        $callerId = null;
        foreach ($idCandidates as $candidate) {
            if (is_string($candidate)) {
                $clean = $this->sanitizeIdentifier($candidate);
                if ($clean !== null) {
                    $callerId = $clean;
                    break;
                }
            }
        }

        $generatedNew = false;
        if ($callerId === null) {
            $callerId = (string) Str::uuid();
            $generatedNew = true;
        }

        $fpCandidates = [
            $validated['visitor_fingerprint'] ?? null,
            $validated['fingerprint_hash'] ?? null,
            $request->header('X-Visitor-Fingerprint'),
        ];

        $fingerprintHash = null;
        foreach ($fpCandidates as $candidate) {
            if (is_string($candidate)) {
                $clean = $this->sanitizeFingerprint($candidate);
                if ($clean !== null) {
                    $fingerprintHash = $clean;
                    break;
                }
            }
        }

        $labelCandidates = [
            $validated['caller_label'] ?? null,
            $validated['visitor_name'] ?? null,
            $request->header('X-Caller-Label'),
        ];

        $callerLabel = null;
        foreach ($labelCandidates as $candidate) {
            if (is_string($candidate)) {
                $clean = $this->sanitizeLabel($candidate);
                if ($clean !== null) {
                    $callerLabel = $clean;
                    break;
                }
            }
        }

        $ip = $request->ip();

        return [
            'caller_id' => $callerId,
            'fingerprint_hash' => $fingerprintHash,
            'caller_label' => $callerLabel ?? $this->defaultCallerLabel($callerId),
            'ip_hash' => $this->hashIp($ip),
            'ip_subnet_hash' => $this->hashSubnet($ip),
            'generated_new_id' => $generatedNew,
        ];
    }

    public function makeVisitorCookie(Request $request, string $visitorDeviceId): SymfonyCookie
    {
        $rawTtl = config('ringcode.visitor_blocking.cookie_ttl_minutes', 525600);
        $ttlMinutes = max(60, is_numeric($rawTtl) ? (int) $rawTtl : 525600);

        return Cookie::make(
            name: $this->cookieName(),
            value: $visitorDeviceId,
            minutes: $ttlMinutes,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: false,
            raw: false,
            sameSite: 'lax',
        );
    }

    /**
     * Evalúa si el visitante entrante está bloqueado (por visitor_device_id o fingerprint_hash)
     * o limitado por tasa de red (ip_subnet_hash de una red con bloqueos activos).
     *
     * @return array{
     *     blocked: bool,
     *     rate_limited: bool,
     *     matched_by: ?string,
     *     block: ?BlockedCaller,
     *     retry_after: ?int,
     *     message: ?string
     * }
     */
    public function evaluateIncomingCall(
        Doorbell $targetDoorbell,
        ?Doorbell $parentDoorbell,
        ?string $callerId,
        ?string $fingerprintHash,
        ?string $ipSubnetHash,
    ): array {
        $doorbellIds = array_values(array_unique(array_filter([
            (int) $targetDoorbell->id,
            $parentDoorbell !== null ? (int) $parentDoorbell->id : null,
        ])));

        $notifiableUserIds = $targetDoorbell->notifiableUserIds();

        $baseScope = static function (Builder $query) use ($doorbellIds, $notifiableUserIds): void {
            $query->where(static function (Builder $scope) use ($doorbellIds, $notifiableUserIds): void {
                $scope->whereIn('doorbell_id', $doorbellIds);

                if ($notifiableUserIds !== []) {
                    $scope->orWhere(static function (Builder $global) use ($notifiableUserIds): void {
                        $global->whereNull('doorbell_id')
                            ->whereIn('blocked_by_user_id', $notifiableUserIds);
                    });
                }
            });
        };

        // 1. Bloqueo primario por visitor_device_id / caller_id
        if ($callerId !== null && $callerId !== '') {
            $callerBlock = BlockedCaller::query()
                ->active()
                ->where($baseScope)
                ->where('caller_id', $callerId)
                ->orderByDesc('doorbell_id')
                ->first();

            if ($callerBlock instanceof BlockedCaller) {
                $this->recordBlockedAttempt($callerBlock);

                return [
                    'blocked' => true,
                    'rate_limited' => false,
                    'matched_by' => 'caller_id',
                    'block' => $callerBlock,
                    'retry_after' => null,
                    'message' => $this->defaultBlockedMessage(),
                ];
            }
        }

        // 2. Bloqueo secundario híbrido por combinación (fingerprint_hash + timbre) con expiración opcional
        if ($fingerprintHash !== null && $fingerprintHash !== '') {
            $fingerprintBlock = BlockedCaller::query()
                ->active()
                ->where($baseScope)
                ->where('fingerprint_hash', $fingerprintHash)
                ->where(static function (Builder $q): void {
                    $q->whereNull('fingerprint_expires_at')
                        ->orWhere('fingerprint_expires_at', '>', now());
                })
                ->orderByDesc('doorbell_id')
                ->first();

            if ($fingerprintBlock instanceof BlockedCaller) {
                $this->recordBlockedAttempt($fingerprintBlock);

                return [
                    'blocked' => true,
                    'rate_limited' => false,
                    'matched_by' => 'fingerprint_hash',
                    'block' => $fingerprintBlock,
                    'retry_after' => null,
                    'message' => $this->defaultBlockedMessage(),
                ];
            }
        }

        // 3. Defensa terciaria: límite de intentos por IP/subred cuando existe un bloqueo activo en esa misma red
        if ($ipSubnetHash !== null && $ipSubnetHash !== '') {
            $hasSubnetBlock = BlockedCaller::query()
                ->active()
                ->where($baseScope)
                ->where('ip_subnet_hash', $ipSubnetHash)
                ->exists();

            if ($hasSubnetBlock) {
                $rawMax = config('ringcode.visitor_blocking.blocked_subnet_max_attempts', 2);
                $maxAttempts = max(1, is_numeric($rawMax) ? (int) $rawMax : 2);
                $rawDecay = config('ringcode.visitor_blocking.blocked_subnet_decay_minutes', 15);
                $decaySeconds = max(60, (is_numeric($rawDecay) ? (int) $rawDecay : 15) * 60);
                $limiterKey = "ringcode:blocked-subnet:{$targetDoorbell->id}:{$ipSubnetHash}";

                if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
                    $retryAfter = max(1, RateLimiter::availableIn($limiterKey));

                    return [
                        'blocked' => false,
                        'rate_limited' => true,
                        'matched_by' => 'ip_subnet_rate_limit',
                        'block' => null,
                        'retry_after' => $retryAfter,
                        'message' => 'Se superó el límite de intentos permitidos desde esta red. Intenta nuevamente más tarde.',
                    ];
                }

                RateLimiter::hit($limiterKey, $decaySeconds);
            }
        }

        return [
            'blocked' => false,
            'rate_limited' => false,
            'matched_by' => null,
            'block' => null,
            'retry_after' => null,
            'message' => null,
        ];
    }

    /**
     * Registra o actualiza un bloqueo de visitante (idempotente por timbre/identificador)
     * y opcionalmente cancela cualquier llamada activa del visitante bloqueado.
     *
     * @return array{block: BlockedCaller, created: bool}
     */
    public function blockVisitor(
        Usuario $actor,
        ?Doorbell $doorbell = null,
        ?CallLog $sourceCall = null,
        ?string $callerId = null,
        ?string $fingerprintHash = null,
        ?string $ipSubnetHash = null,
        ?string $callerLabel = null,
        ?string $reason = null,
        ?CarbonInterface $expiresAt = null,
        ?int $fingerprintTtlDays = null,
        bool $cancelActiveCalls = true,
    ): array {
        if ($doorbell === null && $sourceCall instanceof CallLog) {
            $sourceCall->loadMissing('doorbell');
            $doorbell = $sourceCall->doorbell;
        }

        $cleanCallerId = $this->sanitizeIdentifier($callerId);
        $cleanFingerprint = $this->sanitizeFingerprint($fingerprintHash);
        $cleanLabel = $this->sanitizeLabel($callerLabel);
        $cleanReason = $this->sanitizeLabel($reason);
        $resolvedSubnetHash = $ipSubnetHash;

        if ($sourceCall instanceof CallLog) {
            $cleanCallerId ??= $this->sanitizeIdentifier($sourceCall->visitor_device_id);
            $cleanFingerprint ??= $this->sanitizeFingerprint($sourceCall->visitor_fingerprint);
            $cleanLabel ??= $this->sanitizeLabel($sourceCall->caller_label);
            $resolvedSubnetHash ??= $sourceCall->visitor_ip_subnet_hash;
        }

        // Si solo se envió caller_id (ej. desde Android), enriquecer con el último CallLog conocido
        if ($cleanCallerId !== null && ($cleanFingerprint === null || $resolvedSubnetHash === null || $cleanLabel === null)) {
            $recentCall = $this->findLatestCallForCaller($actor, $doorbell, $cleanCallerId);
            if ($recentCall instanceof CallLog) {
                $cleanFingerprint ??= $this->sanitizeFingerprint($recentCall->visitor_fingerprint);
                $resolvedSubnetHash ??= $recentCall->visitor_ip_subnet_hash;
                $cleanLabel ??= $this->sanitizeLabel($recentCall->caller_label);
                if ($sourceCall === null) {
                    $sourceCall = $recentCall;
                }
            }
        }

        $cleanLabel ??= $cleanCallerId !== null ? $this->defaultCallerLabel($cleanCallerId) : 'Visitante bloqueado';
        $fingerprintExpiresAt = $this->resolveFingerprintExpiresAt($cleanFingerprint, $expiresAt, $fingerprintTtlDays);

        $existing = $this->findExistingBlock($actor, $doorbell, $cleanCallerId, $cleanFingerprint);
        $created = false;

        if ($existing instanceof BlockedCaller) {
            $existing->forceFill([
                'blocked_by_user_id' => $actor->id,
                'caller_id' => $cleanCallerId ?? $existing->caller_id,
                'fingerprint_hash' => $cleanFingerprint ?? $existing->fingerprint_hash,
                'ip_subnet_hash' => $resolvedSubnetHash ?? $existing->ip_subnet_hash,
                'caller_label' => $cleanLabel,
                'reason' => $cleanReason ?? $existing->reason,
                'source_call_uuid' => $sourceCall instanceof CallLog ? $sourceCall->uuid : $existing->source_call_uuid,
                'expires_at' => $expiresAt,
                'fingerprint_expires_at' => $fingerprintExpiresAt,
            ])->save();
            $block = $existing;
        } else {
            $block = BlockedCaller::query()->create([
                'doorbell_id' => $doorbell?->id,
                'blocked_by_user_id' => $actor->id,
                'caller_id' => $cleanCallerId,
                'fingerprint_hash' => $cleanFingerprint,
                'ip_subnet_hash' => $resolvedSubnetHash,
                'caller_label' => $cleanLabel,
                'reason' => $cleanReason,
                'source_call_uuid' => $sourceCall?->uuid,
                'expires_at' => $expiresAt,
                'fingerprint_expires_at' => $fingerprintExpiresAt,
            ]);
            $created = true;
        }

        if ($cancelActiveCalls) {
            $this->terminateActiveCallsForBlockedVisitor($doorbell, $sourceCall, $cleanCallerId, $cleanFingerprint);
        }

        $block->load(['doorbell', 'blockedBy']);

        return [
            'block' => $block,
            'created' => $created,
        ];
    }

    /**
     * Devuelve los IDs de llamadas (call_logs.id) dentro de la colección proporcionada
     * cuyo visitante está actualmente bloqueado para su respectivo timbre.
     *
     * @param  Collection<int, CallLog>  $calls
     * @return array<int, true>
     */
    public function blockedCallLogIdMap(Collection $calls, Usuario $user): array
    {
        if ($calls->isEmpty()) {
            return [];
        }

        $doorbellIds = $calls->pluck('doorbell_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id))
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $parentDoorbellIds = $calls->map(static fn (CallLog $c): ?int => $c->doorbell->parent_doorbell_id)
            ->filter(static fn (?int $id): bool => $id !== null)
            ->unique()
            ->values()
            ->all();

        $allDoorbellIds = array_values(array_unique(array_merge($doorbellIds, $parentDoorbellIds)));

        $callerIds = $calls->pluck('visitor_device_id')
            ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        $fingerprints = $calls->pluck('visitor_fingerprint')
            ->filter(static fn (mixed $fp): bool => is_string($fp) && $fp !== '')
            ->unique()
            ->values()
            ->all();

        if ($callerIds === [] && $fingerprints === []) {
            return [];
        }

        $activeBlocks = BlockedCaller::query()
            ->active()
            ->where(static function (Builder $scope) use ($allDoorbellIds, $user): void {
                if ($allDoorbellIds !== []) {
                    $scope->whereIn('doorbell_id', $allDoorbellIds);
                }
                $scope->orWhere(static function (Builder $global) use ($user): void {
                    $global->whereNull('doorbell_id')
                        ->where('blocked_by_user_id', $user->id);
                });
            })
            ->where(static function (Builder $match) use ($callerIds, $fingerprints): void {
                if ($callerIds !== []) {
                    $match->whereIn('caller_id', $callerIds);
                }
                if ($fingerprints !== []) {
                    $match->orWhereIn('fingerprint_hash', $fingerprints);
                }
            })
            ->get();

        if ($activeBlocks->isEmpty()) {
            return [];
        }

        $blockedMap = [];
        foreach ($calls as $call) {
            $callDoorbellId = (int) $call->doorbell_id;
            $parentId = $call->doorbell->parent_doorbell_id;
            $callCallerId = $call->visitor_device_id;
            $callFp = $call->visitor_fingerprint;

            foreach ($activeBlocks as $block) {
                $scopeMatches = $block->doorbell_id === null
                    || (int) $block->doorbell_id === $callDoorbellId
                    || ($parentId !== null && (int) $block->doorbell_id === (int) $parentId);

                if (! $scopeMatches) {
                    continue;
                }

                $callerMatches = $callCallerId !== null
                    && $callCallerId !== ''
                    && $block->caller_id === $callCallerId;

                $fpMatches = $callFp !== null
                    && $callFp !== ''
                    && $block->isFingerprintActive()
                    && $block->fingerprint_hash === $callFp;

                if ($callerMatches || $fpMatches) {
                    $blockedMap[$call->id] = true;
                    break;
                }
            }
        }

        return $blockedMap;
    }

    /**
     * Devuelve los IDs de timbres accesibles para el usuario (propios o miembro).
     *
     * @return list<int>
     */
    public function accessibleDoorbellIds(Usuario $user): array
    {
        /** @var list<int> $ids */
        $ids = Doorbell::query()
            ->where(static function (Builder $q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('memberRecords', static function (Builder $sub) use ($user): void {
                        $sub->where('user_id', $user->id);
                    });
            })
            ->pluck('id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        return $ids;
    }

    private function recordBlockedAttempt(BlockedCaller $block): void
    {
        BlockedCaller::query()
            ->whereKey($block->id)
            ->update([
                'blocked_attempts_count' => $block->blocked_attempts_count + 1,
                'last_blocked_at' => now(),
            ]);
    }

    private function findLatestCallForCaller(Usuario $actor, ?Doorbell $doorbell, string $callerId): ?CallLog
    {
        $query = CallLog::query()
            ->where('visitor_device_id', $callerId)
            ->orderByDesc('started_at');

        if ($doorbell instanceof Doorbell) {
            $query->where('doorbell_id', $doorbell->id);
        } else {
            $accessibleIds = $this->accessibleDoorbellIds($actor);
            if ($accessibleIds === []) {
                return null;
            }
            $query->whereIn('doorbell_id', $accessibleIds);
        }

        return $query->first();
    }

    private function findExistingBlock(
        Usuario $actor,
        ?Doorbell $doorbell,
        ?string $callerId,
        ?string $fingerprintHash,
    ): ?BlockedCaller {
        $query = BlockedCaller::query();

        if ($doorbell instanceof Doorbell) {
            $query->where('doorbell_id', $doorbell->id);
        } else {
            $query->whereNull('doorbell_id')
                ->where('blocked_by_user_id', $actor->id);
        }

        if ($callerId !== null) {
            return (clone $query)->where('caller_id', $callerId)->first();
        }

        if ($fingerprintHash !== null) {
            return (clone $query)->where('fingerprint_hash', $fingerprintHash)->first();
        }

        return null;
    }

    private function resolveFingerprintExpiresAt(
        ?string $fingerprintHash,
        ?CarbonInterface $expiresAt,
        ?int $fingerprintTtlDays,
    ): ?CarbonInterface {
        if ($fingerprintHash === null) {
            return null;
        }

        $ttlDays = $fingerprintTtlDays;
        if ($ttlDays === null) {
            $rawConfig = config('ringcode.visitor_blocking.fingerprint_ttl_days', 30);
            $ttlDays = is_numeric($rawConfig) ? (int) $rawConfig : 0;
        }

        if ($ttlDays <= 0) {
            return $expiresAt;
        }

        $fpExpires = now()->addDays($ttlDays);
        if ($expiresAt !== null && $expiresAt->lt($fpExpires)) {
            return $expiresAt;
        }

        return $fpExpires;
    }

    private function terminateActiveCallsForBlockedVisitor(
        ?Doorbell $doorbell,
        ?CallLog $sourceCall,
        ?string $callerId,
        ?string $fingerprintHash,
    ): void {
        /** @var array<int, CallLog> $callsToEnd */
        $callsToEnd = [];

        if ($sourceCall instanceof CallLog && $sourceCall->isActive()) {
            $callsToEnd[$sourceCall->id] = $sourceCall;
        }

        if ($doorbell instanceof Doorbell && ($callerId !== null || $fingerprintHash !== null)) {
            $matchingActive = CallLog::query()
                ->with('doorbell')
                ->where('doorbell_id', $doorbell->id)
                ->whereIn('status', [CallLog::STATUS_RINGING, CallLog::STATUS_ANSWERED])
                ->where(static function (Builder $q) use ($callerId, $fingerprintHash): void {
                    if ($callerId !== null) {
                        $q->where('visitor_device_id', $callerId);
                    }
                    if ($fingerprintHash !== null) {
                        $q->orWhere('visitor_fingerprint', $fingerprintHash);
                    }
                })
                ->get();

            foreach ($matchingActive as $activeCall) {
                $callsToEnd[$activeCall->id] = $activeCall;
            }
        }

        foreach ($callsToEnd as $call) {
            if (! $call->isActive()) {
                continue;
            }

            $call->loadMissing('doorbell');
            $wasRinging = $call->isRinging();

            $call->forceFill([
                'status' => CallLog::STATUS_ENDED,
                'ended_at' => now(),
            ])->save();

            event(new CallEnded($call->uuid, 'resident', 'caller_blocked'));

            $userIds = $call->doorbell->notifiableUserIds();
            if ($userIds !== []) {
                if ($wasRinging) {
                    event(new CallCancelled($userIds, $call->uuid, 'caller_blocked'));
                    SendCallCancelledFcmJob::dispatch(
                        $userIds,
                        $call->uuid,
                        'caller_blocked',
                        null,
                        FcmService::TYPE_CALL_CANCELLED
                    );
                } else {
                    SendCallCancelledFcmJob::dispatch(
                        $userIds,
                        $call->uuid,
                        'caller_blocked',
                        null,
                        FcmService::TYPE_CALL_ENDED
                    );
                }
            }

            $this->codeService->revokeVisitorToken($call->uuid);
        }
    }

    private function rawCookieValue(Request $request): ?string
    {
        $val = $request->cookie($this->cookieName());

        return is_string($val) ? $val : null;
    }

    private function hmacSecret(): string
    {
        $rawKey = config('app.key', '');
        if (is_string($rawKey) && $rawKey !== '') {
            return $rawKey;
        }

        return 'ringcode-visitor-identity-secret';
    }
}
