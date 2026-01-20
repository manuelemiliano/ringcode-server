<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

class VerifyWebhookSignature
{
    /**
     * Maneja la verificación de firmas de Webhooks externos.
     * * @param Request $request
     * @param Closure(Request): (Response) $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Obtener la firma y asegurar que sea un string (Type Narrowing)
        $signature = $request->header('X-Hub-Signature-256');

        if (!is_string($signature)) {
            return response()->json(['message' => 'Firma no proporcionada o formato inválido.'], 403);
        }

        // 2. Obtener el secreto asegurando que sea un string (ISO 27001 - Integridad)
        /** @var string $secret */
        $secret = config('services.webhooks.client_secret', '');

        if (empty($secret)) {
            Log::critical('Webhook Secret no configurado en el servidor.');
            return response()->json(['message' => 'Error interno de configuración.'], 500);
        }

        // 3. Calcular el hash del payload recibido
        $payload = $request->getContent();
        $computedHash = 'sha256=' . hash_hmac('sha256', $payload, $secret);

        // 4. Comparación segura contra ataques de tiempo
        if (!hash_equals($computedHash, $signature)) {
            
            // Log de seguridad con manejo de IP nula (Nivel 8)
            Log::warning('Intento de Webhook fallido: Firma inválida.', [
                'ip' => $request->ip() ?? 'IP_DESCONOCIDA'
            ]);

            return response()->json(['message' => 'Firma inválida.'], 403);
        }

        return $next($request);
    }
}