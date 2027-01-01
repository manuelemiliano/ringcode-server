<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RingCode\Events\CallAnswered;
use RingCode\Events\CallCancelled;
use RingCode\Events\CallEnded;
use RingCode\Events\WebRtcAnswerSent;
use RingCode\Events\WebRtcIceCandidateSent;
use RingCode\Jobs\SendCallCancelledFcmJob;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Services\FcmService;
use RingCode\Services\IceServerService;
use RingCode\Services\TemporaryCodeService;
use RingCode\Services\VisitorBlockingService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallController extends Controller
{
    public function __construct(
        private readonly IceServerService $iceServerService,
        private readonly TemporaryCodeService $codeService,
        private readonly VisitorBlockingService $blockingService,
    ) {}

    /**
     * GET /api/v1/calls/ice-servers
     */
    public function iceServers(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json([
            'iceServers' => $this->iceServerService->generateIceServers('u'.$user->id),
        ], 200);
    }

    /**
     * POST /api/v1/calls/{call_uuid}/answer
     * Toma la llamada en exclusiva mediante bloqueo atómico en Redis (Cache::lock).
     */
    public function answer(Request $request, string $callUuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if (! $call->doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a esta llamada.'], 403);
        }

        $rawLockSeconds = config('ringcode.ttl.call_answer_lock_seconds', 15);
        $lockSeconds = max(5, is_numeric($rawLockSeconds) ? (int) $rawLockSeconds : 15);
        $lock = Cache::lock("ringcode:call:answer:{$callUuid}", $lockSeconds);

        if (! $lock->get()) {
            return response()->json([
                'message' => 'La llamada está siendo atendida por otro dispositivo.',
                'error' => 'call_already_answered',
            ], 409);
        }

        try {
            $call->refresh();

            if (! $call->isRinging()) {
                return response()->json([
                    'message' => 'La llamada ya fue contestada o finalizada.',
                    'error' => 'call_not_ringing',
                    'status' => $call->status,
                ], 409);
            }

            $call->forceFill([
                'status' => CallLog::STATUS_ANSWERED,
                'answered_by_user_id' => $user->id,
                'answered_at' => now(),
            ])->save();
        } finally {
            $lock->release();
        }

        // Notificar al visitante en private-call.{call_uuid} que el residente contestó
        event(new CallAnswered($call->uuid, (int) $user->id, false));

        $allUsers = $call->doorbell->notifiableUserIds();
        $otherUsers = array_values(array_filter(
            $allUsers,
            static fn (int $id): bool => $id !== (int) $user->id
        ));

        if ($otherUsers !== []) {
            event(new CallCancelled($otherUsers, $call->uuid, 'answered_elsewhere', $user->id));
        }

        $answeringDeviceId = $request->filled('device_id')
            ? trim($request->string('device_id')->toString())
            : $user->currentAccessToken()->name;

        SendCallCancelledFcmJob::dispatch(
            $allUsers,
            $call->uuid,
            'answered_elsewhere',
            $answeringDeviceId !== '' ? $answeringDeviceId : null,
            FcmService::TYPE_CALL_ANSWERED
        );

        return response()->json([
            'message' => 'Llamada tomada en exclusiva.',
            'call' => [
                'uuid' => $call->uuid,
                'doorbell_uuid' => $call->doorbell->uuid,
                'status' => $call->status,
                'caller_id' => $call->visitor_device_id,
                'caller_label' => $call->caller_label,
                'answered_by_user_id' => $call->answered_by_user_id,
                'snapshot_url' => $call->snapshotUrl(),
                'started_at' => $call->started_at?->toIso8601String(),
                'answered_at' => $call->answered_at?->toIso8601String(),
            ],
            'ice_servers' => $this->iceServerService->generateIceServers('u'.$user->id),
        ], 200);
    }

    /**
     * POST /api/v1/calls/{call_uuid}/reject
     * Rechaza localmente sin cancelar el timbrado en otros dispositivos.
     */
    public function reject(Request $request, string $callUuid): JsonResponse|Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if (! $call->doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a esta llamada.'], 403);
        }

        return response()->noContent();
    }

    /**
     * POST /api/v1/calls/{call_uuid}/signal
     */
    public function signal(Request $request, string $callUuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if (! $call->doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a esta llamada.'], 403);
        }

        if (! $call->isAnswered() || (int) $call->answered_by_user_id !== (int) $user->id) {
            return response()->json([
                'message' => 'Solo el residente que contestó la llamada puede enviar señalización WebRTC.',
            ], 409);
        }

        /** @var array{type: string, payload: array<string, mixed>} $validated */
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['answer', 'ice-candidate'])],
            'payload' => ['required', 'array'],
        ]);

        if ($validated['type'] === 'answer') {
            if (isset($validated['payload']['sdp']) && is_string($validated['payload']['sdp'])) {
                $normalizedSdp = str_replace(["\r\n", "\r"], "\n", $validated['payload']['sdp']);
                $validated['payload']['sdp'] = str_replace("\n", "\r\n", trim($normalizedSdp, "\n"))."\r\n";
            }

            event(new WebRtcAnswerSent($call->uuid, $user->id, $validated['payload']));
        } else {
            event(new WebRtcIceCandidateSent($call->uuid, 'resident', $validated['payload']));
        }

        return response()->json([
            'status' => 'accepted',
        ], 202);
    }

    /**
     * POST /api/v1/calls/{call_uuid}/end
     */
    public function end(Request $request, string $callUuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if (! $call->doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a esta llamada.'], 403);
        }

        if ($call->isAnswered() && (int) $call->answered_by_user_id !== (int) $user->id && ! $call->doorbell->isOwner($user)) {
            return response()->json([
                'message' => 'Solo quien atiende la llamada o el propietario puede finalizarla.',
            ], 403);
        }

        $wasRinging = $call->isRinging();

        if ($call->isActive()) {
            $call->forceFill([
                'status' => CallLog::STATUS_ENDED,
                'ended_at' => now(),
            ])->save();

            event(new CallEnded($call->uuid, 'resident', 'ended'));

            $userIds = $call->doorbell->notifiableUserIds();
            if ($wasRinging) {
                if ($userIds !== []) {
                    event(new CallCancelled($userIds, $call->uuid, 'ended'));
                    SendCallCancelledFcmJob::dispatch(
                        $userIds,
                        $call->uuid,
                        'ended',
                        null,
                        FcmService::TYPE_CALL_ENDED
                    );
                }
            } elseif ($userIds !== []) {
                $endingDeviceId = $request->filled('device_id')
                    ? trim($request->string('device_id')->toString())
                    : $user->currentAccessToken()->name;

                SendCallCancelledFcmJob::dispatch(
                    $userIds,
                    $call->uuid,
                    'ended',
                    $endingDeviceId !== '' ? $endingDeviceId : null,
                    FcmService::TYPE_CALL_ENDED
                );
            }

            $this->codeService->revokeVisitorToken($call->uuid);
        }

        return response()->json([
            'message' => 'Llamada finalizada.',
            'call' => [
                'uuid' => $call->uuid,
                'status' => $call->status,
                'started_at' => $call->started_at?->toIso8601String(),
                'answered_at' => $call->answered_at?->toIso8601String(),
                'ended_at' => $call->ended_at?->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * GET /api/v1/doorbells/{uuid}/logs?page=1
     */
    public function logs(Request $request, string $uuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        if (! $doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a este timbre.'], 403);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', '20')));
        $paginator = $doorbell->callLogs()
            ->with(['answeredBy', 'doorbell'])
            ->paginate($perPage);

        /** @var \Illuminate\Database\Eloquent\Collection<int, CallLog> $pageCalls */
        $pageCalls = $paginator->getCollection();
        $blockedMap = $this->blockingService->blockedCallLogIdMap($pageCalls, $user);

        $items = $pageCalls->map(static function (CallLog $log) use ($doorbell, $blockedMap): array {
            $durationSeconds = 0;
            if ($log->answered_at !== null && $log->ended_at !== null) {
                $durationSeconds = max(0, (int) $log->answered_at->diffInSeconds($log->ended_at));
            } elseif ($log->started_at !== null && $log->ended_at !== null) {
                $durationSeconds = max(0, (int) $log->started_at->diffInSeconds($log->ended_at));
            }

            return [
                'call_uuid' => $log->uuid,
                'uuid' => $log->uuid,
                'doorbell_uuid' => $doorbell->uuid,
                'doorbell_name' => $doorbell->name,
                'unit_label' => $doorbell->unit_label,
                'caller_id' => $log->visitor_device_id,
                'caller_label' => $log->caller_label,
                'is_blocked' => isset($blockedMap[$log->id]),
                'status' => $log->status,
                'started_at' => $log->started_at?->toIso8601String() ?? '',
                'answered_at' => $log->answered_at?->toIso8601String(),
                'ended_at' => $log->ended_at?->toIso8601String(),
                'duration_seconds' => $durationSeconds,
                'answered_by_name' => $log->answeredBy?->firmaActorNombre(),
                'snapshot_url' => $log->snapshotUrl(),
            ];
        })->values()->all();

        return response()->json([
            'data' => $items,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ], 200);
    }

    /**
     * GET /api/v1/calls/{call_uuid}/snapshot
     */
    public function snapshot(Request $request, string $callUuid): JsonResponse|StreamedResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if (! $call->doorbell->hasAccess($user)) {
            return response()->json(['message' => 'No tienes acceso a esta captura.'], 403);
        }

        if ($call->snapshot_path === null || $call->snapshot_path === '') {
            return response()->json(['message' => 'Captura no disponible o expirada.'], 404);
        }

        $rawDisk = config('ringcode.snapshots.disk', 'local');
        $disk = Storage::disk(is_string($rawDisk) && $rawDisk !== '' ? $rawDisk : 'local');
        if (! $disk->exists($call->snapshot_path)) {
            return response()->json(['message' => 'Captura no encontrada en almacenamiento.'], 404);
        }

        return $disk->response($call->snapshot_path);
    }
}
