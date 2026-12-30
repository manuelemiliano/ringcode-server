<?php

namespace App\Jobs\Sso;

use App\Models\Role;
use App\Models\SsoSession;
use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ProcessSsoRoleSync — Cliente (v3 — UUID como clave de reconciliación)
 * ──────────────────────────────────────────────────────────────────────
 * Cambio v3:
 *   El payload ahora usa user_uuid en lugar de user_id para identificar
 *   al usuario. El UUID es la única clave fiable entre sistemas ya que
 *   los IDs locales de cada aplicativo pueden diferir del SSO Central.
 *
 * Payload esperado:
 *   {
 *     "event": "sso.access.granted",
 *     "data": {
 *       "user_uuid": "e797aa6b-4e0a-462d-abaf-ddbf53cf81df",
 *       "rol": "Capturista"
 *     }
 *   }
 *
 * Diagrama:
 *   role_user.usuario_id → usuarios.id      (FK explícita)
 *   role_user.role_id    → roles.id          (FK explícita)
 *   usuarios.uuid        → SSO Central uuid  (clave de reconciliación)
 *   role_user.sso_managed                    (solo registros SSO se tocan)
 */
class ProcessSsoRoleSync implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 60;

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
            'granted' => $this->procesarAccesoOtorgado(),
            default   => Log::channel('sso')->warning(
                "ProcessSsoRoleSync: tipo desconocido [{$this->tipo}]"
            ),
        };
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function procesarAccesoOtorgado(): void
    {
        $rawUserUuid  = $this->payload['user_uuid'] ?? null;
        $rawRolNombre = $this->payload['rol'] ?? null;

        if (! is_string($rawUserUuid) || $rawUserUuid === '' || ! is_string($rawRolNombre) || $rawRolNombre === '') {
            Log::channel('sso')->error(
                'ProcessSsoRoleSync[granted]: payload incompleto — se requiere user_uuid y rol',
                $this->payload
            );
            return;
        }

        $userUuid  = $rawUserUuid;
        $rolNombre = $rawRolNombre;

        // ── 1. Resolver rol LOCAL por NOMBRE ──────────────────────────────────
        // El nombre del rol es el contrato entre SSO y cliente.
        // NUNCA usar role_id del SSO para buscar en roles locales.
        $rol = Role::where('name', $rolNombre)->first();

        if (! $rol) {
            Log::channel('sso')->warning(
                "ProcessSsoRoleSync[granted]: rol '{$rolNombre}' no existe localmente. " .
                "El SSO debe sincronizar el catálogo antes de asignar accesos.",
                ['user_uuid' => $userUuid]
            );
            return;
        }

        // ── 2. Resolver usuario local por UUID ────────────────────────────────
        // El UUID es la clave de reconciliación entre SSO y cliente.
        // Si no existe localmente, provisionar desde el SSO.
        $usuario = Usuario::where('uuid', $userUuid)->first();

        if (! $usuario) {
            Log::channel('sso')->info('ProcessSsoRoleSync[granted]: usuario no encontrado por UUID, provisionando...', [
                'user_uuid' => $userUuid,
            ]);
            $usuario = $this->provisionarUsuario($userUuid);
        }

        if (! $usuario) {
            Log::channel('sso')->error('ProcessSsoRoleSync[granted]: usuario no resuelto', [
                'user_uuid' => $userUuid,
            ]);
            return;
        }

        // ── 3. Gestión quirúrgica del rol en role_user ────────────────────────
        // REGLA: El SSO solo gestiona registros con sso_managed = true.
        //        Los registros con sso_managed = false son intocables.
        // Con múltiples roles: no se eliminan roles anteriores aquí.
        // La revocación se maneja via sso.access.revoked.

        $yaExiste = DB::table('role_user')
            ->where('usuario_id', $usuario->id)
            ->where('role_id', $rol->id)
            ->exists();

        if (! $yaExiste) {
            DB::table('role_user')->insert([
                'usuario_id'  => $usuario->id,
                'role_id'     => $rol->id,
                'sso_managed' => true,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            Log::channel('sso')->info('Rol SSO asignado en role_user', [
                'usuario'     => $usuario->usuario,
                'rol'         => $rolNombre,
                'role_id'     => $rol->id,
                'sso_managed' => true,
            ]);
        } else {
            // Ya existe — asegurar que esté marcado como sso_managed
            DB::table('role_user')
                ->where('usuario_id', $usuario->id)
                ->where('role_id', $rol->id)
                ->update(['sso_managed' => true, 'updated_at' => now()]);

            Log::channel('sso')->info('Rol SSO ya existía — sso_managed actualizado', [
                'usuario' => $usuario->usuario,
                'rol'     => $rolNombre,
            ]);
        }
        

        // ── 4. Actualizar sso_sessions activas ────────────────────────────────
        // Actualiza la referencia de caché en sso_sessions.
        // La fuente de verdad es role_user — esto es solo caché.
        SsoSession::where('usuario_sub', $userUuid)
            ->activas()
            ->update([
                'role_name' => $rolNombre,
                'role_id'   => $rol->id,
                'updated_at' => now(),
            ]);

        Log::channel('sso')->info('Acceso otorgado procesado correctamente', [
            'usuario'       => $usuario->usuario,
            'user_uuid'     => $userUuid,
            'rol'           => $rolNombre,
            'role_id_local' => $rol->id,
        ]);
    }

    // ── Provisionamiento ──────────────────────────────────────────────────────

    /**
     * Obtiene los datos del usuario desde el SSO Central via API
     * y crea el registro local mínimo necesario.
     */
    private function provisionarUsuario(string $userUuid): ?Usuario
    {
        try {
            // Usar datos del payload — ya vienen completos desde el SSO
            $rawDatos = $this->payload['datos_usuario'] ?? [];
            /** @var array<string, mixed> $datos */
            $datos = is_array($rawDatos) ? $rawDatos : [];

            if (empty($datos)) {
                Log::channel('sso')->error('ProcessSsoRoleSync: datos_usuario vacío en payload', [
                    'user_uuid' => $userUuid,
                ]);
                return null;
            }

            $correo = isset($datos['correo']) && is_string($datos['correo']) ? $datos['correo'] : '';
            $nombreUsuario = isset($datos['usuario']) && is_string($datos['usuario']) ? $datos['usuario'] : '';

            if ($correo === '' || $nombreUsuario === '') {
                Log::channel('sso')->error('ProcessSsoRoleSync: correo o usuario ausentes en datos_usuario', [
                    'user_uuid' => $userUuid,
                ]);
                return null;
            }

            // Buscar por UUID, correo o usuario antes de crear
            $usuario = Usuario::where('uuid', $userUuid)
                ->orWhere('correo', $correo)
                ->orWhere('usuario', $nombreUsuario)
                ->first();

            if ($usuario) {
                if (! $usuario->uuid) {
                    $usuario->update(['uuid' => $userUuid, 'sso_managed' => true]);
                }
                return $usuario;
            }

            $estatusActivo = \App\Models\Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

            if (! $estatusActivo) {
                Log::channel('sso')->error('ProcessSsoRoleSync: catálogo USR_ACTIVO no encontrado.');
                return null;
            }

            $nombres = isset($datos['nombres']) && is_string($datos['nombres']) ? $datos['nombres'] : 'Usuario';
            $apellidoPaterno = isset($datos['apellido_paterno']) && is_string($datos['apellido_paterno']) ? $datos['apellido_paterno'] : 'SSO';
            $apellidoMaterno = isset($datos['apellido_materno']) && is_string($datos['apellido_materno']) ? $datos['apellido_materno'] : null;

            return Usuario::create([
                'uuid'                 => $userUuid,
                'usuario'              => $nombreUsuario,
                'nombres'              => $nombres,
                'apellido_paterno'     => $apellidoPaterno,
                'apellido_materno'     => $apellidoMaterno,
                'correo'               => $correo,
                'password'             => Hash::make(Str::random(32)),
                'cat_status'           => $estatusActivo,
                'sso_managed'          => true,
                'email_verified_at'    => now(),
                'must_change_password' => false,
            ]);

        } catch (\Throwable $e) {
            Log::channel('sso')->error('Error en provisionamiento de usuario por UUID', [
                'user_uuid' => $userUuid,
                'error'     => $e->getMessage(),
            ]);
            return null;
        }
    }
}