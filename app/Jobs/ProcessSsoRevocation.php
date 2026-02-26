<?php

namespace App\Jobs\Sso;

use App\Events\UserSessionTerminated;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ProcessSsoRevocation — Cliente (v2 — integridad referencial corregida)
 * ────────────────────────────────────────────────────────────────────────
 * CORRECCIÓN respecto a v1:
 *
 *   revocarAcceso() usaba $usuario->roles()->detach() sin argumentos.
 *   Esto eliminaba TODOS los registros de role_user del usuario,
 *   incluyendo roles asignados localmente por el admin del cliente.
 *
 *   FIX: Solo hacer detach() de roles marcados con sso_managed = true
 *   en la tabla role_user. Los roles locales (sso_managed = false) no
 *   se tocan — son propiedad del admin del cliente, no del SSO.
 *
 * Diagrama:
 *   role_user.usuario_id → usuarios.id
 *   role_user.role_id    → roles.id
 *   role_user.sso_managed (nueva columna — migración 002)
 */
class ProcessSsoRevocation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 30;

    public function __construct(
        public readonly string $tipo,
        /** @var array<string, mixed> */
        public readonly array  $payload,
    ) {
        $this->onQueue('sso-inbound');
    }

    public function handle(): void
    {
        match ($this->tipo) {
            'token'   => $this->revocarToken(),
            'session' => $this->revocarSesion(),
            'access'  => $this->revocarAcceso(),
            default   => Log::channel('sso')->warning(
                "ProcessSsoRevocation: tipo desconocido [{$this->tipo}]"
            ),
        };
    }

    // ── token ─────────────────────────────────────────────────────────────────

    /**
     * sso.token.revoked
     * Payload: { jti, user_id, reason, expires_at }
     * Solo revoca el JTI específico — no toca roles.
     */
    private function revocarToken(): void
    {
        $jti = $this->payload['jti'] ?? null;

        if (! $jti) {
            Log::channel('sso')->error('ProcessSsoRevocation[token]: falta jti en payload');
            return;
        }

        $sesion = SsoSession::where('jti', $jti)->first();

        if ($sesion) {
            $razon = $this->payload['reason'] ?? 'webhook_revoked';
            $sesion->cerrar($razon); // cerrar() agrega a blacklist Redis local

            UserSessionTerminated::dispatch($sesion->usuario_id ?? $this->payload['user_id']);

            Log::channel('sso')->info('Revocación de token procesada', [
                'jti'     => $jti,
                'razon'   => $razon,
                'usuario' => $sesion->usuario_sub,
            ]);
        } else {
            // JTI no en sso_sessions — agregar a blacklist de todas formas
            $this->agregarJtiABlacklist($jti);

            Log::channel('sso')->info('JTI no encontrado en sso_sessions, blacklist aplicada', [
                'jti' => $jti,
            ]);
        }
    }

    // ── session ───────────────────────────────────────────────────────────────

    /**
     * sso.session.killed | sso.user.suspended
     * Payload: { user_id, reason, revoke_session, scope? }
     * Destruye sesiones — no toca roles.
     */
    private function revocarSesion(): void
    {
        $usuarioId = $this->payload['user_id'] ?? null;

        if (! $usuarioId) {
            Log::channel('sso')->error('ProcessSsoRevocation[session]: falta user_id en payload');
            return;
        }

        $sesiones = SsoSession::where('usuario_id', $usuarioId)
            ->activas()
            ->get();

        if ($sesiones->isEmpty()) {
            Log::channel('sso')->info('ProcessSsoRevocation[session]: sin sesiones activas', [
                'usuario_id' => $usuarioId,
            ]);
            return;
        }

        $razon = $this->payload['reason'] ?? 'session_killed';

        foreach ($sesiones as $sesion) {
            $sesion->cerrar($razon);
        }

        // Cerrar también en tabla login legacy (dashboard de sesiones activas)
        DB::table('login')
            ->where('usuario_id', $usuarioId)
            ->where('open', true)
            ->update(['open' => false]);

        UserSessionTerminated::dispatch($usuarioId);

        Log::channel('sso')->info('Sesiones revocadas por webhook', [
            'usuario_id' => $usuarioId,
            'sesiones'   => $sesiones->count(),
            'razon'      => $razon,
        ]);
    }

    // ── access ────────────────────────────────────────────────────────────────

    /**
     * sso.access.revoked
     * Payload: { user_id, revoke_session }
     *
     * CORRECCIÓN CRÍTICA:
     *   v1 usaba $usuario->roles()->detach() — eliminaba TODOS los roles,
     *   incluyendo los asignados localmente (sso_managed = false).
     *
     *   v2 elimina SOLO los registros de role_user donde sso_managed = true,
     *   preservando los roles locales del usuario intactos.
     *
     *   Diagrama: role_user.usuario_id → usuarios.id
     *             role_user.role_id    → roles.id
     *             role_user.sso_managed (nueva columna — migración 002)
     */
    private function revocarAcceso(): void
    {
        $usuarioId     = $this->payload['user_id'] ?? null;
        $revocarSesion = $this->payload['revoke_session'] ?? true;

        if (! $usuarioId) {
            Log::channel('sso')->error('ProcessSsoRevocation[access]: falta user_id en payload');
            return;
        }

        $usuario = Usuario::find($usuarioId);

        if ($usuario) {
            // Obtener los role_ids SSO del usuario ANTES de revocar (para el log)
            $rolesSso = DB::table('role_user')
                ->where('usuario_id', $usuario->id)
                ->where('sso_managed', true)
                ->pluck('role_id')
                ->toArray();

            if (! empty($rolesSso)) {
                // Eliminar SOLO los roles gestionados por SSO
                // Los roles locales (sso_managed = false) NO se tocan
                DB::table('role_user')
                    ->where('usuario_id', $usuario->id)
                    ->where('sso_managed', true)
                    ->delete();

                Log::channel('sso')->info('Roles SSO revocados localmente', [
                    'usuario_id'  => $usuarioId,
                    'roles_ids'   => $rolesSso,
                    'preservados' => 'roles locales (sso_managed=false) intactos',
                ]);
            } else {
                Log::channel('sso')->info('ProcessSsoRevocation[access]: usuario sin roles SSO asignados', [
                    'usuario_id' => $usuarioId,
                ]);
            }
        }

        // Revocar sesión si corresponde
        if ($revocarSesion) {
            $this->revocarSesion();
        }
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function agregarJtiABlacklist(string $jti): void
    {
        try {
            $ttl = 7200; // default 2h

            if (! empty($this->payload['expires_at'])) {
                $expiresAt = \Carbon\Carbon::parse($this->payload['expires_at']);
                $calculado = now()->diffInSeconds($expiresAt, false);
                if ($calculado > 0) {
                    $ttl = $calculado;
                }
            }

            \Illuminate\Support\Facades\Redis::connection('sso_local')
                ->setex(
                    config('sso.redis_keys.blacklist', 'sso:blacklist:') . $jti,
                    $ttl,
                    '1'
                );
        } catch (\Throwable $e) {
            Log::channel('sso')->warning(
                "No se pudo agregar JTI {$jti} a blacklist: " . $e->getMessage()
            );
        }
    }
}
