<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Redis;

/**
 * SsoSession — Modelo cliente para sesiones JWT remotas
 * ──────────────────────────────────────────────────────
 * Representa una sesión activa establecida via SSO central.
 * Se crea en callback(), se destruye en logout() o por webhook.
 *
 * @property int                        $id
 * @property string                     $jti
 * @property string                     $access_token         (cifrado)
 * @property string|null                $refresh_token        (cifrado)
 * @property string|null                $id_token             (cifrado)
 * @property int|null                   $usuario_id
 * @property string                     $usuario_sub
 * @property string|null                $role_name
 * @property int|null                   $role_id
 * @property bool                       $activa
 * @property \Carbon\Carbon|null        $token_expires_at
 * @property \Carbon\Carbon|null        $last_activity_at
 * @property string|null                $ip_address
 * @property string|null                $user_agent
 * @property string|null                $cerrada_razon
 * @property \Carbon\Carbon|null        $cerrada_at
 * @property \Carbon\Carbon|null        $created_at
 * @property \Carbon\Carbon|null        $updated_at
 * @property-read Usuario|null          $usuario
 */
class SsoSession extends Model
{
    protected $table = 'sso_sessions';

    protected $fillable = [
        'jti',
        'access_token',
        'refresh_token',
        'id_token',
        'usuario_id',
        'usuario_sub',
        'role_name',
        'role_id',
        'activa',
        'token_expires_at',
        'last_activity_at',
        'ip_address',
        'user_agent',
        'cerrada_razon',
        'cerrada_at',
    ];

    protected $casts = [
        'access_token'      => 'encrypted',   // APP_KEY cifra el token en BD
        'refresh_token'     => 'encrypted',   // APP_KEY cifra el refresh token en BD
        'id_token'          => 'encrypted',   // APP_KEY cifra el id_token en BD
        'activa'            => 'boolean',
        'token_expires_at'  => 'datetime',
        'last_activity_at'  => 'datetime',
        'cerrada_at'        => 'datetime',
    ];

    // ── Relaciones ────────────────────────────────────────────────────────────

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Solo sesiones activas y no expiradas.
     * @param \Illuminate\Database\Eloquent\Builder<SsoSession> $query
     * @return \Illuminate\Database\Eloquent\Builder<SsoSession>
     */
    public function scopeActivas($query)
    {
        return $query->where('activa', true)
                     ->where(function ($q) {
                         $q->whereNull('token_expires_at')
                           ->orWhere('token_expires_at', '>', now());
                     });
    }

    // ── Helpers de negocio ────────────────────────────────────────────────────

    /**
     * Busca la sesión activa por JTI.
     */
    public static function buscarPorJti(string $jti): ?self
    {
        return static::where('jti', $jti)->activas()->first();
    }

    /**
     * Busca la sesión activa de un usuario (puede haber más de una si multi-device).
     */
    public static function buscarActivaDeUsuario(string $usuarioSub): ?self
    {
        return static::where('usuario_sub', $usuarioSub)->activas()->latest()->first();
    }

    /**
     * Cierra la sesión, actualiza BD y agrega JTI a blacklist Redis local.
     * El TTL de Redis coincide con el tiempo restante de vida del token.
     */
    public function cerrar(string $razon = 'logout_local'): void
    {
        $this->update([
            'activa'        => false,
            'cerrada_razon' => $razon,
            'cerrada_at'    => now(),
        ]);

        $this->agregarABlacklist();
    }

    /**
     * Cierra todas las sesiones activas de un usuario.
     * Usado por webhook sso.session.killed (alcance: all_devices).
     */
    public static function cerrarTodasDeUsuario(string $usuarioSub, string $razon = 'webhook_revoked'): void
    {
        $sesiones = static::where('usuario_sub', $usuarioSub)->activas()->get();

        foreach ($sesiones as $sesion) {
            $sesion->cerrar($razon);
        }
    }

    /**
     * Agrega el JTI a la blacklist Redis local del cliente.
     * TTL = tiempo restante hasta que el token expire en el SSO.
     * Cuando expire en el SSO, ya no importa que esté en blacklist.
     */
    public function agregarABlacklist(): void
    {
        try {
            $ttl = $this->token_expires_at
                ? max(1, now()->diffInSeconds($this->token_expires_at, false))
                : 3600; // fallback 1 hora si no sabemos cuándo expira

            if ($ttl > 0) {
                $prefixConfig = config('sso.redis_keys.blacklist');
                $prefix = is_string($prefixConfig) ? $prefixConfig : 'sso:blacklist:';

                Redis::connection('sso_local')
                    ->setex(
                        $prefix . $this->jti,
                        (int) $ttl,
                        '1'
                    );
            }
        } catch (\Throwable) {
            // Redis local no disponible — BD es la fuente de verdad
            \Illuminate\Support\Facades\Log::warning(
                "SsoSession: no se pudo agregar JTI {$this->jti} a blacklist Redis local"
            );
        }
    }

    /**
     * Toca la sesión — actualiza last_activity_at.
     * Se llama desde ValidateSsoSession en cada request autenticado.
     * Usa update directo para evitar disparar eventos/observers.
     */
    public function tocarActividad(): void
    {
        static::where('id', $this->id)->update(['last_activity_at' => now()]);
    }
}
