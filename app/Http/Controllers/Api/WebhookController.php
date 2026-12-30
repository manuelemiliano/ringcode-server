<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Jobs\HandleWebhookJob;
use Illuminate\Http\JsonResponse;

class WebhookController extends Controller
{
    /**
     * Procesa el webhook entrante.
     * @param Request $request
     * @return JsonResponse 
     */
    public function handle(Request $request)
    {
        // 1. Identificar el tipo de evento (Suele venir en el body o en un header)
        // Asumiremos que viene en el body como 'type'
        $payload = $request->all();
        $eventType = $payload['type'] ?? 'unknown.event';

        // 2. Despachar a la Cola (Respuesta rápida)
        HandleWebhookJob::dispatch($payload, $eventType);

        // 3. Responder 200 OK inmediatamente
        // Esto le dice al servicio externo "Ya lo recibí, gracias".
        return response()->json(['status' => 'received']);
    }
}
