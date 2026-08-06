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
 * NotificarCambioRolAlSso — Cliente → SSO
 * ─────────────────────────────────────────
 * Notifica al SSO cuando el catálogo de roles del cliente cambia.
 * El SSO actualiza sso_role_cache y sso_sync_status.
 *
 * Disparado desde RoleController::store/update/destroy()
 * Cola: sso-outbound
 *
 * El SSO recibe esto en el endpoint existente:
 *   POST /sso/webhook/roles-updated  (SsoWebhookController@rolesUpdated)
 */
class NotificarCambioRolAlSso implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 15;

    /**
     * @param string               $evento  client.role.created | updated | deleted
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly string $evento,
        public readonly array  $payload,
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
            Log::channel('sso')->error('NotificarCambioRolAlSso: sso.base_url no está configurado');
            return;
        }

        $appKeyConfig = config('sso.app_key');
        $appKey = is_string($appKeyConfig) ? $appKeyConfig : '';

        $newHash = hash('sha256', \App\Models\Role::orderBy('id')->get()->toJson());

        $body = [
            'event'    => $this->evento,
            'app_key'  => $appKey,
            'new_hash' => $newHash,
            'data'     => $this->payload,
        ];
        
        $firma = $this->firmar($body);

        try {
            $response = Http::withHeaders([
                'Content-Type'    => 'application/json',
                'X-SSO-Event'     => $this->evento,
                'X-SSO-Signature' => 'sha256=' . $firma,
                'X-SSO-App-Key'   => $appKey,
            ])
            ->timeout($this->timeout)
            ->post(
                $baseUrl . '/sso/webhook/roles-updated',
                $body
            );

            if ($response->successful()) {
                Log::channel('sso')->info('Webhook de rol enviado al SSO', [
                    'evento'  => $this->evento,
                    'payload' => $this->payload,
                ]);
                return;
            }

            throw new \RuntimeException(
                "SSO rechazó el webhook [{$this->evento}]: HTTP {$response->status()}"
            );

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::channel('sso')->warning('No se pudo conectar con el SSO para webhook de rol', [
                'evento' => $this->evento,
                'error'  => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::channel('sso')->error('NotificarCambioRolAlSso fallido definitivamente', [
            'evento' => $this->evento,
            'error'  => $exception->getMessage(),
        ]);
    }

    /** @param array<string, mixed> $body */
    private function firmar(array $body): string
    {
        $secretConfig = config('sso.webhook_secret');
        $secret = is_string($secretConfig) ? $secretConfig : '';

        return hash_hmac('sha256', json_encode($body, JSON_THROW_ON_ERROR), $secret);
    }
}