<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Obtener la firma del encabezado (Simularemos el estándar X-Hub-Signature-256)
        $signature = $request->header('X-Hub-Signature-256');

        if (!$signature) {
            return response()->json(['message' => 'Firma no proporcionada.'], 403);
        }

        // 2. Obtener nuestro secreto
        $secret = env('WEBHOOK_CLIENT_SECRET');

        // 3. Calcular el hash del payload recibido
        // sha256=HASH_CALCULADO
        $computedHash = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        // 4. Comparar (hash_equals previene ataques de tiempo - timing attacks)
        if (!hash_equals($computedHash, $signature)) {
            
            // Log de seguridad opcional
            \Illuminate\Support\Facades\Log::warning('Intento de Webhook fallido: Firma inválida.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Firma inválida.'], 403);
        }

        return $next($request);
    }
}