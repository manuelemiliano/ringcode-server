<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RingCode\Events\CallCancelled;
use RingCode\Events\CallEnded;
use RingCode\Events\CallIncoming;
use RingCode\Events\WebRtcIceCandidateSent;
use RingCode\Events\WebRtcOfferSent;
use RingCode\Jobs\SendCallCancelledFcmJob;
use RingCode\Jobs\SendIncomingCallFcmJob;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Services\FcmService;
use RingCode\Services\GeofenceService;
use RingCode\Services\IceServerService;
use RingCode\Services\TemporaryCodeService;
use RingCode\Services\VisitorBlockingService;

class PublicCallController extends Controller
{
    public function __construct(
        private readonly GeofenceService $geofenceService,
        private readonly IceServerService $iceServerService,
        private readonly TemporaryCodeService $codeService,
        private readonly VisitorBlockingService $blockingService,
    ) {}

    /**
     * POST /api/v1/public/qr/{qr_hash}/call
     * Alias compatible con la ruta basada en qr_hash que delega en initiate().
     */
    public function initiateForQr(Request $request, string $qrHash): JsonResponse
    {
        $request->merge(['qr_hash' => $qrHash]);

        return $this->initiate($request);
    }

    /**
     * POST /api/v1/public/calls/initiate
     * Valida pausa y geovalla, almacena snapshot inicial, crea CallLog,
     * genera visitor_token en Redis, dispara evento Reverb y push FCM en cola 'high'.
     */
    public function initiate(Request $request): JsonResponse
    {
        $rawMaxKb = config('ringcode.snapshots.max_size_kb', 5120);
        $maxSnapshotKb = max(256, is_numeric($rawMaxKb) ? (int) $rawMaxKb : 5120);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'qr_hash' => ['required', 'string', 'max:64'],
            'unit_uuid' => ['nullable', 'uuid'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'snapshot' => ['nullable', 'file', 'image', "max:{$maxSnapshotKb}"],
            'visitor_device_id' => ['nullable', 'string', 'max:128'],
            'caller_id' => ['nullable', 'string', 'max:128'],
            'caller_identifier' => ['nullable', 'string', 'max:128'],
            'visitor_id' => ['nullable', 'string', 'max:128'],
            'visitor_fingerprint' => ['nullable', 'string', 'max:128'],
            'fingerprint_hash' => ['nullable', 'string', 'max:128'],
            'caller_label' => ['nullable', 'string', 'max:150'],
            'visitor_name' => ['nullable', 'string', 'max:150'],
        ]);

        $qrHash = is_string($validated['qr_hash']) ? $validated['qr_hash'] : '';
        $qrDoorbell = Doorbell::query()
            ->with('parentDoorbell')
            ->where('qr_hash', $qrHash)
            ->firstOrFail();

        // Si el QR maestro es condominio, resolver la unidad interior objetivo
        $targetDoorbell = $qrDoorbell;
        if ($qrDoorbell->isCondominium()) {
            $unitUuid = is_string($validated['unit_uuid'] ?? null) ? $validated['unit_uuid'] : null;
            if ($unitUuid === null || $unitUuid === '') {
                return response()->json([
                    'message' => 'Debes seleccionar un número interior del condominio.',
                    'error' => 'unit_required',
                ], 422);
            }

            $unit = $qrDoorbell->units()->with('parentDoorbell')->where('uuid', $unitUuid)->first();
            if (! $unit instanceof Doorbell) {
                return response()->json([
                    'message' => 'La unidad seleccionada no pertenece a este condominio.',
                    'error' => 'unit_not_found',
                ], 404);
            }

            // Si el condominio maestro está en pausa, bloquear con 423
            if ($qrDoorbell->isPaused()) {
                return response()->json([
                    'message' => $qrDoorbell->activePauseMessage(),
                    'error' => 'doorbell_paused',
                    'paused_until' => $qrDoorbell->paused_until?->toIso8601String(),
                ], 423);
            }

            $targetDoorbell = $unit;
        }

        // 0. Resolver identidad híbrida y verificar bloqueo ANTES de subir snapshot o disparar FCM/Reverb/TURN
        $visitorIdentity = $this->blockingService->resolveVisitorIdentity($request, $validated);
        $visitorCookie = $this->blockingService->makeVisitorCookie($request, $visitorIdentity['caller_id']);

        $parentDoorbell = $qrDoorbell->isCondominium()
            ? $qrDoorbell
            : $targetDoorbell->parentDoorbell;

        $blockEvaluation = $this->blockingService->evaluateIncomingCall(
            targetDoorbell: $targetDoorbell,
            parentDoorbell: $parentDoorbell,
            callerId: $visitorIdentity['caller_id'],
            fingerprintHash: $visitorIdentity['fingerprint_hash'],
            ipSubnetHash: $visitorIdentity['ip_subnet_hash'],
        );

        if ($blockEvaluation['blocked']) {
            return response()->json([
                'message' => $blockEvaluation['message'] ?? $this->blockingService->defaultBlockedMessage(),
                'error' => 'visitor_blocked',
            ], 403)->withCookie($visitorCookie);
        }

        if ($blockEvaluation['rate_limited']) {
            $retryAfter = $blockEvaluation['retry_after'] ?? 60;

            return response()->json([
                'message' => $blockEvaluation['message'] ?? 'Se superó el límite de intentos permitidos desde esta red.',
                'error' => 'visitor_rate_limited',
                'retry_after' => $retryAfter,
            ], 429)
                ->header('Retry-After', (string) $retryAfter)
                ->withCookie($visitorCookie);
        }

        // 1. Verificar modo pausa -> 423 Locked
        if ($targetDoorbell->isPaused()) {
            return response()->json([
                'message' => $targetDoorbell->activePauseMessage(),
                'error' => 'doorbell_paused',
                'paused_until' => $targetDoorbell->paused_until?->toIso8601String(),
            ], 423);
        }

        // 2. Verificar geovalla -> 403 Forbidden
        $visitorLat = isset($validated['lat']) && is_numeric($validated['lat']) ? (float) $validated['lat'] : null;
        $visitorLng = isset($validated['lng']) && is_numeric($validated['lng']) ? (float) $validated['lng'] : null;

        $geoResult = $this->geofenceService->evaluate($targetDoorbell, $visitorLat, $visitorLng);
        if (! $geoResult['allowed']) {
            return response()->json([
                'message' => $geoResult['distance_meters'] === null
                    ? 'Se requiere ubicación GPS para timbrar en este QR.'
                    : 'Debes encontrarte físicamente dentro del área permitida para timbrar.',
                'error' => 'geofence_violation',
                'distance_meters' => $geoResult['distance_meters'],
                'radius_meters' => $geoResult['radius_meters'],
            ], 403);
        }

        // 3. Guardar fotografía inicial del visitante si fue proporcionada
        $callUuid = (string) Str::uuid();
        $snapshotPath = null;
        $snapshotFile = $request->file('snapshot');

        if ($snapshotFile instanceof UploadedFile && $snapshotFile->isValid()) {
            $rawDisk = config('ringcode.snapshots.disk', 'local');
            $rawDir = config('ringcode.snapshots.directory', 'ringcode/snapshots');
            $diskName = is_string($rawDisk) && $rawDisk !== '' ? $rawDisk : 'local';
            $directory = trim(is_string($rawDir) && $rawDir !== '' ? $rawDir : 'ringcode/snapshots', '/');
            $extension = strtolower($snapshotFile->extension() ?: 'jpg');
            $filename = "{$callUuid}.{$extension}";
            $stored = Storage::disk($diskName)->putFileAs($directory, $snapshotFile, $filename);
            if (is_string($stored) && $stored !== '') {
                $snapshotPath = $stored;
            }
        }

        // 4. Crear registro de llamada
        $call = CallLog::query()->create([
            'uuid' => $callUuid,
            'doorbell_id' => $targetDoorbell->id,
            'visitor_device_id' => $visitorIdentity['caller_id'],
            'visitor_fingerprint' => $visitorIdentity['fingerprint_hash'],
            'caller_label' => $visitorIdentity['caller_label'],
            'visitor_ip_hash' => $visitorIdentity['ip_hash'],
            'visitor_ip_subnet_hash' => $visitorIdentity['ip_subnet_hash'],
            'status' => CallLog::STATUS_RINGING,
            'snapshot_path' => $snapshotPath,
            'started_at' => now(),
        ]);

        // 5. Emitir visitor_token en Redis (2 horas) y credenciales ICE
        $visitorToken = $this->codeService->issueVisitorToken($call->uuid);
        $iceServers = $this->iceServerService->generateIceServers('v-'.substr($call->uuid, 0, 8));

        // 6. Disparar Reverb (private-user.{user_id}) y FCM en cola 'high'
        $targetUserIds = $targetDoorbell->notifiableUserIds();
        $startedIso = $call->started_at?->toIso8601String() ?? now()->toIso8601String();
        $snapshotUrl = $call->snapshotUrl();
        $geofenceVerified = $geoResult['required'];
        $distanceMeters = $geoResult['distance_meters'] !== null
            ? (string) (int) round($geoResult['distance_meters'])
            : '';

        if ($targetUserIds !== []) {
            event(new CallIncoming($targetUserIds, [
                'call_uuid' => $call->uuid,
                'doorbell_uuid' => $targetDoorbell->uuid,
                'doorbell_name' => $targetDoorbell->name,
                'unit_label' => $targetDoorbell->unit_label,
                'caller_id' => $visitorIdentity['caller_id'],
                'caller_label' => $visitorIdentity['caller_label'],
                'visitor_fingerprint' => $visitorIdentity['fingerprint_hash'],
                'snapshot_url' => $snapshotUrl,
                'geofence_verified' => $geofenceVerified,
                'distance_meters' => $geoResult['distance_meters'],
                'started_at' => $startedIso,
            ]));

            SendIncomingCallFcmJob::dispatch($targetUserIds, [
                'type' => FcmService::TYPE_INCOMING_CALL,
                'call_uuid' => $call->uuid,
                'doorbell_uuid' => $targetDoorbell->uuid,
                'doorbell_name' => $targetDoorbell->name,
                'unit_label' => (string) ($targetDoorbell->unit_label ?? ''),
                'caller_id' => $visitorIdentity['caller_id'],
                'caller_label' => $visitorIdentity['caller_label'],
                'visitor_fingerprint' => (string) ($visitorIdentity['fingerprint_hash'] ?? ''),
                'snapshot_url' => (string) ($snapshotUrl ?? ''),
                'geofence_verified' => $geofenceVerified ? 'true' : 'false',
                'distance_meters' => $distanceMeters,
                'started_at' => $startedIso,
            ]);
        }

        return response()->json([
            'call_uuid' => $call->uuid,
            'visitor_token' => $visitorToken,
            'visitor_device_id' => $visitorIdentity['caller_id'],
            'caller_id' => $visitorIdentity['caller_id'],
            'ice_servers' => $iceServers,
            'doorbell_name' => $targetDoorbell->name,
            'unit_label' => $targetDoorbell->unit_label,
        ], 201)->withCookie($visitorCookie);
    }

    /**
     * POST /api/v1/public/calls/{call_uuid}/signal
     * Requiere X-Visitor-Token válido en Redis.
     */
    public function signal(Request $request, string $callUuid): JsonResponse
    {
        $visitorToken = $request->header('X-Visitor-Token');
        if (! $this->codeService->validateVisitorToken($callUuid, is_string($visitorToken) ? $visitorToken : null)) {
            return response()->json([
                'message' => 'Token de visitante inválido o expirado.',
            ], 401);
        }

        $call = CallLog::query()->where('uuid', $callUuid)->firstOrFail();

        if (! $call->isActive()) {
            return response()->json([
                'message' => 'La llamada ya no está activa.',
            ], 409);
        }

        /** @var array{type: string, payload: array<string, mixed>} $validated */
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['offer', 'ice-candidate'])],
            'payload' => ['required', 'array'],
        ]);

        if ($validated['type'] === 'offer') {
            if (isset($validated['payload']['sdp']) && is_string($validated['payload']['sdp'])) {
                $normalizedSdp = str_replace(["\r\n", "\r"], "\n", $validated['payload']['sdp']);
                $validated['payload']['sdp'] = str_replace("\n", "\r\n", trim($normalizedSdp, "\n"))."\r\n";
            }

            event(new WebRtcOfferSent($call->uuid, $validated['payload']));
        } else {
            event(new WebRtcIceCandidateSent($call->uuid, 'visitor', $validated['payload']));
        }

        return response()->json([
            'status' => 'accepted',
        ], 202);
    }

    /**
     * POST /api/v1/public/calls/{call_uuid}/cancel
     * Cancela el timbrado o finaliza la llamada cuando el visitante abandona.
     */
    public function cancel(Request $request, string $callUuid): JsonResponse|Response
    {
        $visitorToken = $request->header('X-Visitor-Token');
        if (! $this->codeService->validateVisitorToken($callUuid, is_string($visitorToken) ? $visitorToken : null)) {
            return response()->json([
                'message' => 'Token de visitante inválido o expirado.',
            ], 401);
        }

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $callUuid)
            ->firstOrFail();

        if ($call->isActive()) {
            $wasRinging = $call->isRinging();
            $call->forceFill([
                'status' => $wasRinging ? CallLog::STATUS_CANCELLED : CallLog::STATUS_ENDED,
                'ended_at' => now(),
            ])->save();

            event(new CallEnded($call->uuid, 'visitor', $wasRinging ? 'visitor_cancelled' : 'ended'));

            $userIds = $call->doorbell->notifiableUserIds();
            if ($wasRinging) {
                if ($userIds !== []) {
                    event(new CallCancelled($userIds, $call->uuid, 'visitor_cancelled'));
                    SendCallCancelledFcmJob::dispatch(
                        $userIds,
                        $call->uuid,
                        'visitor_cancelled',
                        null,
                        FcmService::TYPE_CALL_CANCELLED
                    );
                }
            } elseif ($userIds !== []) {
                SendCallCancelledFcmJob::dispatch(
                    $userIds,
                    $call->uuid,
                    'ended',
                    null,
                    FcmService::TYPE_CALL_ENDED
                );
            }
        }

        $this->codeService->revokeVisitorToken($call->uuid);

        return response()->noContent();
    }
}
