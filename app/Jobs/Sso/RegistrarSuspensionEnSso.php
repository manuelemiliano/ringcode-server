<?php

namespace App\Jobs\Sso;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * RegistrarSuspensionEnSso — Cliente → SSO
 * ──────────────────────────────────────────
 * Archivo: app/Jobs/Sso/RegistrarSuspensionEnSso.php
 *
 * Notifica al SSO que el admin DE ESTE aplicativo suspendió a un usuario
 * dentro de su propio ámbito. El SSO actualiza su registro interno para
 * este aplicativo únicamente — NO propaga a otros clientes.
 *
 * ┌──────────────────────────────────────────────────────────────────┐
 * │  JERARQUÍA DE AUTORIDAD                                          │
 * │                                                                  │
 * │  SSO Central (autoridad máxima)                                  │
 * │    ├─ Suspensión global  → propaga a TODOS los aplicativos      │
 * │    └─ Suspensión por app → afecta solo ese aplicativo           │
 * │                                                                  │
 * │  Aplicativo Cliente (autoridad local — solo su ámbito)           │
 * │    ├─ Suspende usuario   → afecta SOLO este aplicativo          │
 * │    ├─ Notifica al SSO    → actualización de registro interno     │
 * │    └─ NO puede instruir propagación a otros aplicativos         │
 * └──────────────────────────────────────────────────────────────────┘
 *
 * Diferencia con NotificarSuspensionAlSso (v1 — eliminado):
 *   v1 → evento 'client.user.suspended'       → SSO propagaba a otros apps ❌
 *   v2 → evento 'client.user.suspended_local' → SSO solo actualiza registro ✅
 *
 * El receptor en el SSO es SsoWebhookController::usuarioSuspendidoLocal()
 * que actualiza sso_user_applications.cat_status para este app y registra
 * en audit log. Sin disparar SsoSesionKilled hacia otros aplicativos.
 *
 * Cola: sso-outbound
 * Criticidad: baja — la suspensión local ya se aplicó. Si este job falla,
 * el SSO queda desincronizado temporalmente pero la seguridad no se compromete.
 */
class RegistrarSuspensionEnSso implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 15;

    public function __construct(
        public readonly int    $usuarioId,
        public readonly string $usuarioNombre,
    ) {
        $this->onQueue('sso-outbound');
    }

    /** @return int[] */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(): void
    {
        $baseUrlConfig = config('sso.base_url');
        $baseUrl = is_string($baseUrlConfig) ? rtrim($baseUrlConfig, '/') : '';

        if ($baseUrl === '') {
            Log::channel('sso')->error('RegistrarSuspensionEnSso: sso.base_url no está configurado');
            return;
        }

        $appKeyConfig = config('sso.app_key');
        $appKey = is_string($appKeyConfig) ? $appKeyConfig : '';

        $secretConfig = config('sso.webhook_secret');
        $secret = is_string($secretConfig) ? $secretConfig : '';

        $body = [
            'event'   => 'client.user.suspended_local',  // ← scope explícito
            'app_key' => $appKey,
            'data'    => [
                'user_id' => $this->usuarioId,
                'usuario' => $this->usuarioNombre,
                'reason'  => 'suspended_by_app_admin',
                'scope'   => 'app_only',  // ← el SSO lo lee y NO propaga
            ],
        ];

        $firma = hash_hmac('sha256', json_encode($body, JSON_THROW_ON_ERROR), $secret);

        try {
            $response = Http::withHeaders([
                'Content-Type'    => 'application/json',
                'X-SSO-Event'     => 'client.user.suspended_local',
                'X-SSO-Signature' => 'sha256=' . $firma,
                'X-SSO-App-Key'   => $appKey,
            ])
            ->timeout($this->timeout)
            ->post(
                $baseUrl . '/sso/webhook/usuario-suspendido-local',
                $body
            );

            if (! $response->successful()) {
                throw new \RuntimeException(
                    "SSO rechazó registro: HTTP {$response->status()}"
                );
            }

            Log::channel('sso')->info('Suspensión local registrada en SSO', [
                'usuario_id' => $this->usuarioId,
                'scope'      => 'app_only',
            ]);

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::channel('sso')->warning('No se pudo registrar suspensión en SSO', [
                'usuario_id' => $this->usuarioId,
                'error'      => $e->getMessage(),
            ]);
            throw $e; // Horizons reintenta con backoff
        }
    }

    public function failed(\Throwable $exception): void
    {
        // Impacto: menor. La suspensión local ya se aplicó correctamente.
        // El SSO quedará desincronizado hasta el próximo chequeo de integridad.
        Log::channel('sso')->warning('RegistrarSuspensionEnSso: agotados reintentos', [
            'usuario_id' => $this->usuarioId,
            'error'      => $exception->getMessage(),
            'impacto'    => 'SSO desincronizado temporalmente — sin riesgo de seguridad',
        ]);
    }
}