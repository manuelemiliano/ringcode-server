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
 * ProcessSsoRevocation — Cliente (v3 — UUID como clave de reconciliación)
 * ────────────────────────────────────────────────────────────────────────
 * Cambio v3:
 *   revocarAcceso() y revocarSesion() ahora usan user_uuid en lugar de
 *   user_id para identificar al usuario. El UUID es la única clave fiable
 *   entre sistemas ya que los IDs locales pueden diferir del SSO Central.
 *
 * Payloads esperados:
 *   sso.access.revoked:   { user_uuid, revoke_session }
 *   sso.session.killed:   { user_uuid, reason }
 *   sso.user.suspended:   { user_uuid, reason }
 *   sso.token.revoked:    { jti, user_uuid, reason, expires_at }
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
        \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => constructor');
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
     * Payload: { jti, user_uuid, reason, expires_at }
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
            $sesion->cerrar($razon);

            // Resolver usuario por UUID o por usuario_id de la sesión
            $userUuid = $this->payload['user_uuid'] ?? null;
            $usuario  = $userUuid
                ? Usuario::where('uuid', $userUuid)->first()
                : ($sesion->usuario_id ? Usuario::find($sesion->usuario_id) : null);

            if ($usuario) {
                UserSessionTerminated::dispatch($usuario->id);
            }

            Log::channel('sso')->info('Revocación de token procesada', [
                'jti'       => $jti,
                'razon'     => $razon,
                'user_uuid' => $userUuid,
            ]);
        } else {
            $this->agregarJtiABlacklist($jti);

            Log::channel('sso')->info('JTI no encontrado en sso_sessions, blacklist aplicada', [
                'jti' => $jti,
            ]);
        }
    }

    // ── session ───────────────────────────────────────────────────────────────

    /**
     * sso.session.killed | sso.user.suspended
     * Payload: { user_uuid, reason }
     */
    private function revocarSesion(): void
    {
        $userUuid = $this->payload['user_uuid'] ?? null;

        if (! $userUuid) {
            Log::channel('sso')->error('ProcessSsoRevocation[session]: falta user_uuid en payload');
            return;
        }

        // Resolver usuario local por UUID
        $usuario = Usuario::where('uuid', $userUuid)->first();

        if (! $usuario) {
            Log::channel('sso')->warning('ProcessSsoRevocation[session]: usuario no encontrado por UUID', [
                'user_uuid' => $userUuid,
            ]);
            return;
        }

        // Cerrar sso_sessions activas
        $sesiones = SsoSession::where('usuario_sub', $userUuid)
            ->activas()
            ->get();

        $razon = $this->payload['reason'] ?? 'session_killed';

        foreach ($sesiones as $sesion) {
            $sesion->cerrar($razon);
        }

        // Cerrar tabla login
        DB::table('login')
            ->where('usuario_id', $usuario->id)
            ->where('open', true)
            ->update(['open' => false]);

        // Disparar evento WebSocket para expulsar al usuario en tiempo real
        UserSessionTerminated::dispatch($usuario->id);

        Log::channel('sso')->info('Sesiones revocadas por webhook', [
            'user_uuid' => $userUuid,
            'usuario'   => $usuario->usuario,
            'sesiones'  => $sesiones->count(),
            'razon'     => $razon,
        ]);
    }

    // ── access ────────────────────────────────────────────────────────────────

    /**
     * sso.access.revoked
     * Payload: { user_uuid, revoke_session }
     */
    private function revocarAcceso(): void
    {
        \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso');
        $userUuid      = $this->payload['user_uuid'] ?? null;
        $revocarSesion = $this->payload['revoke_session'] ?? true;

        if (! $userUuid) {
            \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso sin user_uuid');
            Log::channel('sso')->error('ProcessSsoRevocation[access]: falta user_uuid en payload');
            return;
        }

        $usuario = Usuario::where('uuid', $userUuid)->first();

        if ($usuario) {
            \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso con usuario');
            // Obtener roles SSO antes de revocar (para el log)
            $rolesSso = DB::table('role_user')
                ->where('usuario_id', $usuario->id)
                ->where('sso_managed', true)
                ->pluck('role_id')
                ->toArray();

            if (! empty($rolesSso)) {
                \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso con roles');
                // Eliminar SOLO los roles gestionados por SSO
                // Los roles locales (sso_managed = false) NO se tocan
                DB::table('role_user')
                    ->where('usuario_id', $usuario->id)
                    ->where('sso_managed', true)
                    ->delete();

                Log::channel('sso')->info('Roles SSO revocados localmente', [
                    'user_uuid'   => $userUuid,
                    'usuario'     => $usuario->usuario,
                    'roles_ids'   => $rolesSso,
                    'preservados' => 'roles locales (sso_managed=false) intactos',
                ]);
            } else {
                \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso sin roles');
                Log::channel('sso')->info('ProcessSsoRevocation[access]: usuario sin roles SSO asignados', [
                    'user_uuid' => $userUuid,
                ]);
            }
        } else {
            \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso sin usuario');
            Log::channel('sso')->warning('ProcessSsoRevocation[access]: usuario no encontrado por UUID', [
                'user_uuid' => $userUuid,
            ]);
        }

        // Revocar sesión si corresponde
        if ($revocarSesion) {
            \Log::info('app/Jobs/Sso/ProcessSsoRevocation.php => revocar acceso con sesion');
            $this->revocarSesion();
        }
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function agregarJtiABlacklist(string $jti): void
    {
        try {
            $ttl = 7200;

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