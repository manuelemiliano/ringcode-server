<?php

namespace App\Http\Controllers\Admin;

use App\Events\ReverbDiagnosticPing;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\ReverbDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ReverbController extends Controller
{
    public function __construct(
        private readonly ReverbDashboardService $reverbDashboardService
    ) {}

    /**
     * Muestra el Dashboard de estado y monitoreo de WebSockets (Laravel Reverb).
     */
    public function index(): View
    {
        $snapshot = $this->reverbDashboardService->getSnapshot();

        return view('admin.reverb.index', [
            'snapshot' => $snapshot,
        ]);
    }

    /**
     * Endpoint JSON para refresco en tiempo real del Dashboard de Reverb.
     */
    public function metrics(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'snapshot' => $this->reverbDashboardService->getSnapshot(),
        ]);
    }

    /**
     * Endpoint JSON con el detalle en tiempo real de un canal específico de Reverb.
     */
    public function channel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-=@,.;]+$/'],
        ]);

        /** @var string $channelName */
        $channelName = $validated['channel'];

        return response()->json([
            'ok' => true,
            'channel' => $this->reverbDashboardService->getChannelDetails($channelName),
        ]);
    }

    /**
     * Emite un evento de diagnóstico inmediato vía Reverb para probar conectividad End-to-End.
     */
    public function ping(Request $request): JsonResponse
    {
        $user = $request->user();
        $triggeredBy = $user instanceof Usuario
            ? trim($user->nombres.' '.$user->apellido_paterno)
            : 'Administrador';

        if ($triggeredBy === '') {
            $triggeredBy = $user instanceof Usuario ? $user->usuario : 'Administrador';
        }

        $pingId = (string) Str::uuid();
        $sentAtMs = (int) round(microtime(true) * 1000);
        $start = microtime(true);

        try {
            event(new ReverbDiagnosticPing(
                pingId: $pingId,
                sentAtMs: $sentAtMs,
                triggeredBy: $triggeredBy,
            ));

            $dispatchMs = (int) round((microtime(true) - $start) * 1000);

            return response()->json([
                'ok' => true,
                'ping_id' => $pingId,
                'sent_at_ms' => $sentAtMs,
                'dispatch_ms' => $dispatchMs,
                'channel' => 'admin.reverb',
                'event' => 'reverb.ping',
                'message' => 'Evento ping despachado a Laravel Reverb.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'No se pudo despachar el evento ping hacia Reverb: '.$e->getMessage(),
            ], 502);
        }
    }

    /**
     * Emite la señal de reinicio limpio a las instancias de Laravel Reverb.
     */
    public function restart(): JsonResponse
    {
        $result = $this->reverbDashboardService->restartServer();

        return response()->json($result, $result['ok'] ? 200 : 500);
    }
}
