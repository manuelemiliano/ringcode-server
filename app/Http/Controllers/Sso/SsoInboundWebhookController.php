<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Jobs\Sso\ProcessSsoOrganigramaSync;
use App\Jobs\Sso\ProcessSsoRevocation;
use App\Jobs\Sso\ProcessSsoRoleSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;


/**
 * SsoInboundWebhookController — Recibe webhooks del SSO Central
 * ──────────────────────────────────────────────────────────────
 * Endpoint: POST /sso/webhook/inbound
 *
 * Responsabilidades:
 *   1. Verificar firma HMAC-SHA256 del payload
 *   2. Verificar idempotencia (no procesar el mismo webhook dos veces)
 *   3. Encolar el job correspondiente según el evento
 *   4. Responder 200 rápido — el procesamiento real es async
 *
 * Seguridad:
 *   - Sin middleware auth (el SSO no tiene sesión aquí)
 *   - La autenticación ES la firma HMAC — sin ella: 401
 *   - Rate limiting: middleware 'throttle:60,1' en la ruta
 *   - Idempotencia: X-SSO-Delivery header previene doble proceso
 *
 * Eventos manejados:
 *   sso.token.revoked    → ProcessSsoRevocation (blacklist + destruir sesión)
 *   sso.session.killed   → ProcessSsoRevocation (destruir sesión por sub)
 *   sso.user.suspended   → ProcessSsoRevocation (destruir sesión por sub)
 *   sso.access.revoked   → ProcessSsoRevocation (revocar acceso + sesión)
 *   sso.access.granted   → ProcessSsoRoleSync   (actualizar rol local)
 */
class SsoInboundWebhookController extends Controller
{
    /**
     * POST /sso/webhook/inbound
     */
    public function handle(Request $request): JsonResponse
    {
        \Log::info('Webhook inbound recibido', [
            'ip'    => $request->ip(),
            'event' => $request->header('X-SSO-Event', 'unknown'),
            'data'  => $request->json()->all(),
        ]);

        // ── 1. Verificar firma HMAC ───────────────────────────────────────────
        if (! $this->verificarFirma($request)) {
            Log::channel('sso')->warning('Webhook inbound: firma inválida', [
                'ip'    => $request->ip(),
                'event' => $request->header('X-SSO-Event', 'unknown'),
            ]);
            return response()->json(['error' => 'Firma inválida.'], 401);
        }

        // ── 2. Parsear payload ────────────────────────────────────────────────
        $payload = $request->json()->all();
        $rawEventHeader = $request->header('X-SSO-Event');
        $eventFromPayload = isset($payload['event']) && is_string($payload['event']) ? $payload['event'] : null;
        $evento = is_string($rawEventHeader) ? $rawEventHeader : $eventFromPayload;

        $rawDelivery = $request->header('X-SSO-Delivery');
        $delivery = is_string($rawDelivery) ? $rawDelivery : uniqid();

        if (! $evento) {
            return response()->json(['error' => 'Evento no especificado.'], 422);
        }

        // ── 3. Idempotencia — ignorar entregas duplicadas ─────────────────────
        if ($this->yaFueProcesado($delivery)) {
            Log::channel('sso')->info('Webhook duplicado ignorado', [
                'delivery' => $delivery,
                'event'    => $evento,
            ]);
            return response()->json(['status' => 'already_processed']);
        }

        $this->marcarComoProcesado($delivery);

        // ── 4. Despachar job según evento ─────────────────────────────────────
        $rawData = $payload['data'] ?? [];
        /** @var array<string, mixed> $data */
        $data = is_array($rawData) ? $rawData : [];

        $eventosOrganigrama = [
            'sso.organigrama.version_emitted',
            'sso.organigrama.assignment_updated',
            'sso.organigrama.catalog_updated',
        ];

        if (in_array($evento, $eventosOrganigrama, true)) {
            if (config('sso.organigrama_sync') !== true) {
                Log::channel('sso')->info('Webhook de organigrama ignorado: organigrama_sync deshabilitado', [
                    'event'    => $evento,
                    'delivery' => $delivery,
                ]);

                return response()->json([
                    'status' => 'ignored',
                    'reason' => 'organigrama_sync_disabled',
                ]);
            }

            ProcessSsoOrganigramaSync::dispatch(
                evento: $evento,
                payload: $data,
            )->onQueue('sso-inbound');

            Log::channel('sso')->info('Webhook de organigrama encolado', [
                'event'    => $evento,
                'delivery' => $delivery,
            ]);

            return response()->json(['status' => 'queued']);
        }

        match ($evento) {

            // Token específico revocado — agregar JTI a blacklist local
            'sso.token.revoked' => ProcessSsoRevocation::dispatch(
                tipo:    'token',
                payload: $data,
            ),

            // Sesión killed — destruir todas las sesiones del usuario
            'sso.session.killed',
            'sso.user.suspended' => ProcessSsoRevocation::dispatch(
                tipo:    'session',
                payload: $data,
            ),

            // Acceso revocado — destruir sesión + revocar rol local
            'sso.access.revoked' => ProcessSsoRevocation::dispatch(
                tipo:    'access',
                payload: $data,
            ),

            // Acceso otorgado — crear/actualizar usuario y rol localmente
            'sso.access.granted' => ProcessSsoRoleSync::dispatch(
                tipo:    'granted',
                payload: $data,
            ),

            // Evento desconocido — loguear pero responder 200
            // (evitar que el SSO marque el webhook como fallido por eventos futuros)
            default => Log::channel('sso')->info('Webhook: evento no manejado', [
                'event'    => $evento,
                'delivery' => $delivery,
            ]),
        };

        $userId = isset($data['user_id']) ? $data['user_id'] : null;

        Log::channel('sso')->info('Webhook inbound procesado', [
            'event'    => $evento,
            'delivery' => $delivery,
            'user_id'  => $userId,
        ]);

        return response()->json(['status' => 'queued']);
    }

    // ── Privados ──────────────────────────────────────────────────────────────

    /**
     * Verifica la firma HMAC-SHA256 del payload.
     *
     * El SSO firma así:
     *   X-SSO-Signature: sha256={hmac_sha256(json_body, webhook_secret)}
     *
     * Usamos hash_equals para prevenir timing attacks.
     */
    private function verificarFirma(Request $request): bool
    {
        // El cast a (string) asegura el tipo nativo y elimina la necesidad de is_string()
        $signature = (string) $request->header('X-SSO-Signature', '');

        if (! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $firmaRecibida = substr($signature, 7); // quitar 'sha256='
        
        $secret = config('sso.webhook_secret');

        if (empty($secret)) {
            Log::channel('sso')->error('Webhook: SSO_WEBHOOK_SECRET no configurado');
            return false;
        }

        /** @var string $secret */

        // Calcular firma del body RAW (antes de parsear JSON)
        $firmaEsperada = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($firmaEsperada, $firmaRecibida);
    }

    /**
     * Verifica si este delivery ya fue procesado.
     * Usa Redis local con TTL de 24h para prevenir duplicados.
     * Si Redis no está disponible, permite el proceso (mejor procesar dos veces
     * que bloquear todos los webhooks).
     */
    private function yaFueProcesado(string $deliveryId): bool
    {
        try {
            return (bool) \Illuminate\Support\Facades\Redis::connection('sso_local')
                ->exists('sso:webhook:processed:' . $deliveryId);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Marca el delivery como procesado en Redis con TTL de 24h.
     */
    private function marcarComoProcesado(string $deliveryId): void
    {
        try {
            \Illuminate\Support\Facades\Redis::connection('sso_local')
                ->setex('sso:webhook:processed:' . $deliveryId, 86400, '1');
        } catch (\Throwable) {
            // No crítico — el peor caso es procesar dos veces
        }
    }
}