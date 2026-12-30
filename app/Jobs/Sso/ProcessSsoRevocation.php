<?php

namespace App\Jobs\Sso;

use App\Events\UserSessionTerminated;
use App\Models\OrganigramaDelegacion;
use App\Models\SsoSession;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaService;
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
        $rawJti = $this->payload['jti'] ?? null;

        if (! is_string($rawJti) || $rawJti === '') {
            Log::channel('sso')->error('ProcessSsoRevocation[token]: falta jti en payload');
            return;
        }

        $jti = $rawJti;
        $sesion = SsoSession::where('jti', $jti)->first();

        if ($sesion) {
            $rawRazon = $this->payload['reason'] ?? null;
            $razon = is_string($rawRazon) ? $rawRazon : 'webhook_revoked';
            $estabaActiva = (bool) $sesion->activa;

            $sesion->cerrar($razon);

            // Resolver usuario por UUID o por usuario_id de la sesión
            $rawUserUuid = $this->payload['user_uuid'] ?? null;
            $userUuid = is_string($rawUserUuid) ? $rawUserUuid : null;

            $usuario  = $userUuid
                ? Usuario::where('uuid', $userUuid)->first()
                : ($sesion->usuario_id ? Usuario::find($sesion->usuario_id) : null);

            $despachado = false;
            if ($usuario && $estabaActiva) {
                $tieneSesionMasReciente = SsoSession::where('id', '>', $sesion->id)
                    ->where(function ($q) use ($usuario, $sesion): void {
                        $q->where('usuario_id', $usuario->id);
                        if ($sesion->usuario_sub !== '') {
                            $q->orWhere('usuario_sub', $sesion->usuario_sub);
                        }
                    })
                    ->activas()
                    ->exists();

                if (! $tieneSesionMasReciente) {
                    UserSessionTerminated::dispatch($usuario->id, $jti, $sesion->id);
                    $despachado = true;
                }
            }

            Log::channel('sso')->info('Revocación de token procesada', [
                'jti'            => $jti,
                'sso_session_id' => $sesion->id,
                'razon'          => $razon,
                'user_uuid'      => $userUuid,
                'estaba_activa'  => $estabaActiva,
                'ws_despachado'  => $despachado,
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
        $rawUserUuid = $this->payload['user_uuid'] ?? null;

        if (! is_string($rawUserUuid) || $rawUserUuid === '') {
            Log::channel('sso')->error('ProcessSsoRevocation[session]: falta user_uuid en payload');
            return;
        }

        $userUuid = $rawUserUuid;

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

        $rawRazon = $this->payload['reason'] ?? null;
        $razon = is_string($rawRazon) ? $rawRazon : 'session_killed';

        foreach ($sesiones as $sesion) {
            $sesion->cerrar($razon);
        }

        // Cerrar tabla login
        DB::table('login')
            ->where('usuario_id', $usuario->id)
            ->where('open', true)
            ->update(['open' => false]);

        // Revocar delegaciones locales activas del usuario (como otorgante o delegado)
        $this->revocarDelegacionesLocales($usuario, "Revocada automáticamente por evento SSO ({$razon}).");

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
        $rawUserUuid   = $this->payload['user_uuid'] ?? null;
        $userUuid      = is_string($rawUserUuid) ? $rawUserUuid : null;
        $revocarSesion = (bool) ($this->payload['revoke_session'] ?? true);

        if (! $userUuid) {
            Log::channel('sso')->error('ProcessSsoRevocation[access]: falta user_uuid en payload');
            return;
        }

        $usuario = Usuario::where('uuid', $userUuid)->first();

        if ($usuario) {
            // Obtener roles SSO antes de revocar (para el log)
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
                    'user_uuid'   => $userUuid,
                    'usuario'     => $usuario->usuario,
                    'roles_ids'   => $rolesSso,
                    'preservados' => 'roles locales (sso_managed=false) intactos',
                ]);
            } else {
                Log::channel('sso')->info('ProcessSsoRevocation[access]: usuario sin roles SSO asignados', [
                    'user_uuid' => $userUuid,
                ]);
            }

            // Revocar delegaciones locales activas del usuario (como otorgante o delegado)
            $this->revocarDelegacionesLocales($usuario, 'Revocada automáticamente por revocación de acceso SSO.');
        } else {
            Log::channel('sso')->warning('ProcessSsoRevocation[access]: usuario no encontrado por UUID', [
                'user_uuid' => $userUuid,
            ]);
        }

        // Revocar sesión si corresponde
        if ($revocarSesion) {
            $this->revocarSesion();
        }
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function revocarDelegacionesLocales(Usuario $usuario, string $motivo): void
    {
        $delegaciones = OrganigramaDelegacion::query()
            ->where('activo', true)
            ->where(static function ($q) use ($usuario): void {
                $q->where('usuario_otorgante_id', $usuario->id)
                    ->orWhere('usuario_delegado_id', $usuario->id);
            })
            ->get();

        if ($delegaciones->isEmpty()) {
            return;
        }

        $organigramaService = app(OrganigramaService::class);
        $delegadosIds = [];

        foreach ($delegaciones as $delegacion) {
            $delegacion->activo = false;
            $delegacion->revocado_en = now();
            $delegacion->observaciones = $motivo;
            $delegacion->save();

            $delegadosIds[$delegacion->usuario_delegado_id] = true;
            $organigramaService->limpiarCacheDelegacionesDeUsuario($delegacion->usuario_delegado_id);
        }

        $organigramaService->limpiarCacheDelegacionesDeUsuario($usuario->id);

        Log::channel('sso')->info('Delegaciones locales revocadas por evento SSO', [
            'usuario_id' => $usuario->id,
            'usuario_uuid' => $usuario->uuid,
            'revocadas' => $delegaciones->count(),
            'delegados_afectados' => array_keys($delegadosIds),
            'motivo' => $motivo,
        ]);
    }

    private function agregarJtiABlacklist(string $jti): void
    {
        try {
            $ttl = 7200;

            $expiresAtRaw = $this->payload['expires_at'] ?? null;

            if (is_string($expiresAtRaw) || is_int($expiresAtRaw)) {
                $expiresAt = \Carbon\Carbon::parse($expiresAtRaw);
                $calculado = now()->diffInSeconds($expiresAt, false);
                if ($calculado > 0) {
                    $ttl = (int) $calculado; 
                }
            }

            $prefixConfig = config('sso.redis_keys.blacklist');
            $prefix = is_string($prefixConfig) ? $prefixConfig : 'sso:blacklist:';

            \Illuminate\Support\Facades\Redis::connection('sso_local')
                ->setex(
                    $prefix . $jti,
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