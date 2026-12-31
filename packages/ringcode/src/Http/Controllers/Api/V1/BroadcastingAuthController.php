<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use RingCode\Events\CallAnswered;
use RingCode\Models\CallLog;
use RingCode\Services\TemporaryCodeService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autenticación dual en POST /broadcasting/auth para Laravel Reverb:
 *  1. Visitante público: header `X-Visitor-Token` validado contra Redis para `private-call.{call_uuid}`
 *  2. Residente móvil: Bearer Token de Laravel Sanctum (`auth:sanctum`)
 *  3. Sesión web del panel administrativo: guard `web` (compatibilidad total con el framework)
 */
class BroadcastingAuthController extends Controller
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    public function __invoke(Request $request): mixed
    {
        $channelName = $request->string('channel_name')->toString();
        $socketId = $request->string('socket_id')->toString();

        // 1. Autenticación de Visitante (X-Visitor-Token -> private-call.{call_uuid})
        $visitorToken = $request->header('X-Visitor-Token');
        if (is_string($visitorToken) && trim($visitorToken) !== '') {
            return $this->authenticateVisitor($request, $channelName, $socketId, $visitorToken);
        }

        // 2. Autenticación de Residente (Bearer Token vía Sanctum)
        if ($request->bearerToken() !== null) {
            Auth::forgetGuards();
            $sanctumUser = Auth::guard('sanctum')->user();
            if ($sanctumUser === null) {
                return response()->json(['message' => 'No autenticado.'], Response::HTTP_FORBIDDEN);
            }

            $request->setUserResolver(static fn () => $sanctumUser);

            $authResponse = Broadcast::auth($request);

            // Si el residente que ya contestó se suscribe a private-call.{uuid},
            // avisamos al visitante que el canal WebRTC del residente ya está listo.
            if (str_starts_with($channelName, 'private-call.')) {
                $callUuid = substr($channelName, strlen('private-call.'));
                if ($callUuid !== '' && $sanctumUser instanceof Usuario) {
                    $call = CallLog::query()->where('uuid', $callUuid)->first();
                    if ($call instanceof CallLog && $call->isAnswered() && (int) $call->answered_by_user_id === (int) $sanctumUser->id) {
                        event(new CallAnswered($call->uuid, (int) $sanctumUser->id, true));
                    }
                }
            }

            return $authResponse;
        }

        // 3. Autenticación por sesión web estándar (panel administrativo / Reverb dashboard)
        $webUser = Auth::guard('web')->user();
        if ($webUser === null) {
            return response()->json(['message' => 'No autenticado.'], Response::HTTP_FORBIDDEN);
        }

        $request->setUserResolver(static fn () => $webUser);

        return Broadcast::auth($request);
    }

    private function authenticateVisitor(
        Request $request,
        string $channelName,
        string $socketId,
        string $visitorToken
    ): mixed {
        if ($socketId === '' || ! str_starts_with($channelName, 'private-call.')) {
            return response()->json(['message' => 'Canal no permitido para visitante.'], Response::HTTP_FORBIDDEN);
        }

        $callUuid = substr($channelName, strlen('private-call.'));
        if ($callUuid === '' || ! $this->codeService->validateVisitorToken($callUuid, $visitorToken)) {
            return response()->json(['message' => 'Token de visitante inválido o expirado.'], Response::HTTP_FORBIDDEN);
        }

        $call = CallLog::query()->where('uuid', $callUuid)->first();
        if (! $call instanceof CallLog || ! $call->isActive()) {
            return response()->json(['message' => 'La llamada no se encuentra activa.'], Response::HTTP_FORBIDDEN);
        }

        $broadcaster = Broadcast::driver();
        if ($broadcaster instanceof PusherBroadcaster) {
            return $broadcaster->validAuthenticationResponse($request, true);
        }

        $rawKey = config('broadcasting.connections.reverb.key') ?? config('reverb.apps.apps.0.key');
        $rawSecret = config('broadcasting.connections.reverb.secret') ?? config('reverb.apps.apps.0.secret');
        $appKey = is_string($rawKey) && $rawKey !== '' ? $rawKey : 'ringcode';
        $appSecret = is_string($rawSecret) && $rawSecret !== '' ? $rawSecret : 'secret';
        $signature = hash_hmac('sha256', "{$socketId}:{$channelName}", $appSecret);

        return response()->json([
            'auth' => "{$appKey}:{$signature}",
        ], Response::HTTP_OK);
    }
}
