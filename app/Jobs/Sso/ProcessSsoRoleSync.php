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
        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => inicio', [
            'user_uuid' => $this->payload['user_uuid'],
            'rol'   => $this->payload['rol'],
        ]);

        $userUuid  = $this->payload['user_uuid'] ?? null;
        $rolNombre = $this->payload['rol'] ?? null;

        if (! $userUuid || ! $rolNombre) {
            Log::channel('sso')->error(
                'ProcessSsoRoleSync[granted]: payload incompleto — se requiere user_uuid y rol',
                $this->payload
            );
            return;
        }
        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => existen user_uuid y rol');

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

        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => si hay rol');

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
        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => si hay usuario');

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
                \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => actualizacion', [
                    'usuario' => DB::table('role_user')
                        ->where('usuario_id', $usuario->id)
                        ->where('role_id', $rol->id)
                        ->first(),
                    'rol'     => $rolNombre,
                    'rol_id'  => $rol->id,
                    'usuario_id' => $usuario->id,
                ]);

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
        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => actualizacion 2');
    }

    // ── Provisionamiento ──────────────────────────────────────────────────────

    /**
     * Obtiene los datos del usuario desde el SSO Central via API
     * y crea el registro local mínimo necesario.
     */
    private function provisionarUsuario(string $userUuid): ?Usuario
    {
        \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario');
        try {
            $response = Http::withHeaders([
                'X-SSO-App-Key'    => config('sso.app_key'),
                'X-SSO-Api-Secret' => config('sso.api_secret'),
            ])
            ->timeout(10)
            ->get(config('sso.base_url') . '/sso/admin/usuarios/by-uuid/' . $userUuid);

            if (! $response->successful()) {
                Log::channel('sso')->warning('No se pudo obtener usuario del SSO por UUID', [
                    'user_uuid'   => $userUuid,
                    'http_status' => $response->status(),
                ]);
                return null;
            }
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 2');

            $datos = $response->json();

            // Buscar por UUID, correo o usuario antes de crear
            $usuario = Usuario::where('uuid', $userUuid)
                ->orWhere('correo', $datos['correo'] ?? '')
                ->orWhere('usuario', $datos['usuario'] ?? '')
                ->first();

            if ($usuario) {
                // Ya existe — actualizar UUID si no lo tenía
                if (! $usuario->uuid) {
                    $usuario->update(['uuid' => $userUuid, 'sso_managed' => true]);
                }
                return $usuario;
            }
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 3');

            // ── Resolver cat_status ───────────────────────────────────────────
            $estatusActivo = \App\Models\Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');

            if (! $estatusActivo) {
                Log::channel('sso')->error(
                    'ProcessSsoRoleSync: catálogo USR_ACTIVO no encontrado. ' .
                    'Verificar que el seeder fue ejecutado.'
                );
                return null;
            }
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 4');

            // Crear usuario local con datos del SSO
            return Usuario::create([
                'uuid'                 => $userUuid,
                'usuario'              => $datos['usuario'],
                'nombres'              => $datos['nombres'] ?? 'Usuario',
                'apellido_paterno'     => $datos['apellido_paterno'] ?? 'SSO',
                'apellido_materno'     => $datos['apellido_materno'] ?? null,
                'correo'               => $datos['correo'],
                'password'             => Hash::make(Str::random(32)),
                'cat_status'           => $estatusActivo,
                'sso_managed'          => true,
                'email_verified_at'    => now(),
                'must_change_password' => false,
            ]);
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 5');

        } catch (\Throwable $e) {
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 6');
            Log::channel('sso')->error('Error en provisionamiento de usuario por UUID', [
                'user_uuid' => $userUuid,
                'error'     => $e->getMessage(),
            ]);
            \Log::info('app/Jobs/Sso/ProcessSsoRoleSync.php => provisionar usuario 7');
            return null;
        }
    }
}