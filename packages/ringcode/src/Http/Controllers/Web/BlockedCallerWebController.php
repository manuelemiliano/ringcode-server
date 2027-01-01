<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RingCode\Models\BlockedCaller;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Services\VisitorBlockingService;

class BlockedCallerWebController extends Controller
{
    public function __construct(
        private readonly VisitorBlockingService $blockingService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbells = Doorbell::query()
            ->where(static function (Builder $q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('memberRecords', static function (Builder $sub) use ($user): void {
                        $sub->where('user_id', $user->id);
                    });
            })
            ->orderBy('name')
            ->get();

        $accessibleIds = $doorbells->pluck('id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        $selectedDoorbellUuid = trim($request->string('doorbell')->toString());
        $showExpired = $request->boolean('include_expired', false);

        $query = BlockedCaller::query()->with(['doorbell', 'blockedBy']);

        if ($selectedDoorbellUuid !== '') {
            $selectedDoorbell = $doorbells->firstWhere('uuid', $selectedDoorbellUuid);
            if ($selectedDoorbell instanceof Doorbell) {
                $query->where('doorbell_id', $selectedDoorbell->id);
            }
        } else {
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

        if (! $showExpired) {
            $query->active();
        }

        $blockedCallers = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        return view('ringcode::admin.blocked-callers.index', [
            'pageTitle' => 'Visitantes Bloqueados — Ring Code',
            'blockedCallers' => $blockedCallers,
            'doorbells' => $doorbells,
            'selectedDoorbellUuid' => $selectedDoorbellUuid,
            'showExpired' => $showExpired,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'doorbell_uuid' => ['nullable', 'uuid'],
            'call_uuid' => ['nullable', 'uuid'],
            'caller_id' => ['nullable', 'string', 'min:6', 'max:128'],
            'fingerprint_hash' => ['nullable', 'string', 'min:16', 'max:128'],
            'caller_label' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:255'],
            'duration_preset' => ['nullable', 'string', Rule::in(['permanent', '24h', '7d', '30d'])],
            'redirect_to' => ['nullable', 'string', Rule::in(['calls', 'blocked'])],
        ]);

        $doorbell = null;
        if (is_string($validated['doorbell_uuid'] ?? null) && $validated['doorbell_uuid'] !== '') {
            $doorbell = Doorbell::query()->where('uuid', $validated['doorbell_uuid'])->firstOrFail();
            abort_unless($doorbell->hasAccess($user), 403, 'No tienes acceso a este timbre.');
        }

        $sourceCall = null;
        if (is_string($validated['call_uuid'] ?? null) && $validated['call_uuid'] !== '') {
            $sourceCall = CallLog::query()->with('doorbell')->where('uuid', $validated['call_uuid'])->firstOrFail();
            abort_unless($sourceCall->doorbell->hasAccess($user), 403, 'No tienes acceso a esta llamada.');
            $doorbell ??= $sourceCall->doorbell;
        }

        $callerId = is_string($validated['caller_id'] ?? null)
            ? $this->blockingService->sanitizeIdentifier($validated['caller_id'])
            : null;
        $fingerprintHash = is_string($validated['fingerprint_hash'] ?? null)
            ? $this->blockingService->sanitizeFingerprint($validated['fingerprint_hash'])
            : null;

        $effectiveCallerId = $callerId ?? $this->blockingService->sanitizeIdentifier($sourceCall?->visitor_device_id);
        $effectiveFingerprint = $fingerprintHash ?? $this->blockingService->sanitizeFingerprint($sourceCall?->visitor_fingerprint);

        if ($effectiveCallerId === null && $effectiveFingerprint === null) {
            return redirect()
                ->back()
                ->withErrors(['caller_id' => 'Proporciona un identificador de visitante o selecciona una llamada con visitante identificado.'])
                ->withInput();
        }

        $preset = is_string($validated['duration_preset'] ?? null) ? $validated['duration_preset'] : 'permanent';
        $expiresAt = match ($preset) {
            '24h' => CarbonImmutable::now()->addHours(24),
            '7d' => CarbonImmutable::now()->addDays(7),
            '30d' => CarbonImmutable::now()->addDays(30),
            default => null,
        };

        $this->blockingService->blockVisitor(
            actor: $user,
            doorbell: $doorbell,
            sourceCall: $sourceCall,
            callerId: $callerId,
            fingerprintHash: $fingerprintHash,
            callerLabel: is_string($validated['caller_label'] ?? null) ? $validated['caller_label'] : null,
            reason: is_string($validated['reason'] ?? null) ? $validated['reason'] : null,
            expiresAt: $expiresAt,
            cancelActiveCalls: true,
        );

        $redirectTo = is_string($validated['redirect_to'] ?? null) ? $validated['redirect_to'] : 'blocked';
        $targetRoute = $redirectTo === 'calls' ? 'ringcode.calls.index' : 'ringcode.blocked-callers.index';

        return redirect()
            ->route($targetRoute)
            ->with('success', 'Visitante bloqueado correctamente.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $block = BlockedCaller::query()->with('doorbell')->findOrFail($id);
        abort_unless($block->canManage($user), 403, 'No tienes permiso para desbloquear este registro.');

        $label = $block->caller_label ?: ($block->caller_id ?: '#'.$block->id);
        $block->delete();

        return redirect()
            ->route('ringcode.blocked-callers.index')
            ->with('success', "Visitante '{$label}' desbloqueado correctamente.");
    }
}
