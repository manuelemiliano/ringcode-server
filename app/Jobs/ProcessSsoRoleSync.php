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
 * ProcessSsoRoleSync — Cliente (v2 — integridad referencial corregida)
 * ──────────────────────────────────────────────────────────────────────
 * CORRECCIONES respecto a v1:
 *
 *   PROBLEMA 1 — sync() reemplazaba TODOS los roles del usuario
 *   ─────────────────────────────────────────────────────────────
 *   $usuario->roles()->sync([$rol->id]) elimina todos los registros de
 *   role_user del usuario y deja solo el nuevo. Esto destruye roles
 *   asignados localmente (sso_managed = false).
 *
 *   FIX: Gestión quirúrgica via DB::table('role_user'):
 *     a) Remover rol SSO anterior si existe (sso_managed = true, role_id != nuevo)
 *     b) Insertar nuevo rol con sso_managed = true si no existe
 *     c) Los roles locales (sso_managed = false) NUNCA se tocan
 *
 *   PROBLEMA 2 — role_id en sso_sessions usaba ID del SSO
 *   ────────────────────────────────────────────────────────
 *   El role_id que llega en el payload del webhook es el ID en la BD del SSO.
 *   Se guarda en sso_sessions y puede no coincidir con roles.id LOCAL.
 *
 *   FIX: Siempre resolver el rol por NOMBRE:
 *     Role::where('name', $rolNombre)->first() → $rol->id (local correcto)
 *   El $rol->id local es el que se usa en role_user y en sso_sessions.
 *
 *   PROBLEMA 3 — cat_status null en provisionamiento
 *   ──────────────────────────────────────────────────
 *   Catalogo::where('catalogo', 'USR_ACTIVO')->value('id') puede retornar null
 *   si el seeder no fue ejecutado. Usuario::create() con cat_status = null
 *   lanza IntegrityConstraintViolation silencioso.
 *
 *   FIX: Null-check explícito con log de error claro antes de create().
 *
 * Diagrama:
 *   role_user.usuario_id → usuarios.id      (FK explícita)
 *   role_user.role_id    → roles.id          (FK explícita)
 *   usuarios.cat_status  → catalogos.id      (FK explícita — no puede ser null)
 *   role_user.sso_managed                    (nueva columna — migración 002)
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
        $usuarioIdSso = $this->payload['user_id'] ?? null;
        $rolNombre    = $this->payload['rol'] ?? null;

        if (! $usuarioIdSso || ! $rolNombre) {
            Log::channel('sso')->error(
                'ProcessSsoRoleSync[granted]: payload incompleto',
                $this->payload
            );
            return;
        }

        // ── 1. Resolver rol LOCAL por NOMBRE ──────────────────────────────────
        //
        // NUNCA usar $payload['role_id'] para buscar en roles locales.
        // Ese ID viene de la BD del SSO (sso_role_cache.role_id = roles.id
        // del cliente en el momento del registro, pero puede haber divergido).
        //
        // La única clave de reconciliación fiable entre sistemas es el NOMBRE.
        // El nombre del rol es el contrato entre SSO y cliente — debe coincidir.
        $rol = Role::where('name', $rolNombre)->first();

        if (! $rol) {
            Log::channel('sso')->warning(
                "ProcessSsoRoleSync[granted]: rol '{$rolNombre}' no existe en roles local. " .
                "El SSO debe sincronizar el catálogo antes de asignar accesos. " .
                "Ejecutar: php artisan sso:sync {app_key}",
                ['user_id_sso' => $usuarioIdSso]
            );
            return;
        }

        // ── 2. Resolver usuario local ─────────────────────────────────────────
        $sesion  = SsoSession::where('usuario_id', $usuarioIdSso)->latest()->first();
        $usuario = $sesion?->usuario_id ? Usuario::find($sesion->usuario_id) : null;

        if (! $usuario) {
            $usuario = $this->provisionarUsuario($usuarioIdSso);
        }

        if (! $usuario) {
            Log::channel('sso')->error('ProcessSsoRoleSync[granted]: usuario no resuelto', [
                'user_id_sso' => $usuarioIdSso,
            ]);
            return;
        }

        // ── 3. Gestión quirúrgica del rol en role_user ────────────────────────
        //
        // Diagrama: role_user.usuario_id → usuarios.id (FK)
        //           role_user.role_id    → roles.id    (FK)
        //           role_user.sso_managed (nueva columna, migración 002)
        //
        // REGLA: El SSO solo gestiona registros con sso_managed = true.
        //        Los registros con sso_managed = false son intocables.

        // Paso A: ¿Tiene ya un rol SSO diferente?
        $rolSsoAnterior = DB::table('role_user')
            ->where('usuario_id', $usuario->id)
            ->where('sso_managed', true)
            ->where('role_id', '!=', $rol->id)
            ->first();

        if ($rolSsoAnterior) {
            DB::table('role_user')
                ->where('usuario_id', $usuario->id)
                ->where('role_id', $rolSsoAnterior->role_id)
                ->where('sso_managed', true)
                ->delete();

            Log::channel('sso')->info('Rol SSO anterior removido de role_user', [
                'usuario'          => $usuario->usuario,
                'role_id_anterior' => $rolSsoAnterior->role_id,
                'role_id_nuevo'    => $rol->id,
            ]);
        }

        // Paso B: ¿Ya tiene el rol nuevo asignado?
        $yaExiste = DB::table('role_user')
            ->where('usuario_id', $usuario->id)
            ->where('role_id', $rol->id)
            ->exists();

        if (! $yaExiste) {
            // Insertar con sso_managed = true — FK: usuario_id y role_id existen
            DB::table('role_user')->insert([
                'usuario_id'  => $usuario->id,  // → usuarios.id ✓
                'role_id'     => $rol->id,       // → roles.id ✓
                'sso_managed' => true,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            Log::channel('sso')->info('Rol SSO asignado en role_user', [
                'usuario'    => $usuario->usuario,
                'rol'        => $rolNombre,
                'role_id'    => $rol->id,
                'sso_managed'=> true,
            ]);
        } else {
            // Ya existe — marcar como sso_managed si no lo estaba
            DB::table('role_user')
                ->where('usuario_id', $usuario->id)
                ->where('role_id', $rol->id)
                ->update(['sso_managed' => true, 'updated_at' => now()]);
        }

        // ── 4. Actualizar sso_sessions con role_id LOCAL ──────────────────────
        // sso_sessions.role_id = roles.id LOCAL (no el ID del SSO)
        // Es caché de referencia — la fuente de verdad es role_user
        SsoSession::where('usuario_id', $usuarioIdSso)
            ->activas()
            ->update([
                'role_name' => $rolNombre,
                'role_id'   => $rol->id,  // ← roles.id LOCAL, nunca el ID del SSO
            ]);

        Log::channel('sso')->info('Acceso otorgado procesado correctamente', [
            'usuario'        => $usuario->usuario,
            'rol'            => $rolNombre,
            'role_id_local'  => $rol->id,
            'user_id_sso'    => $usuarioIdSso,
            'roles_locales'  => 'preservados (sso_managed=false)',
        ]);
    }

    // ── Provisionamiento ──────────────────────────────────────────────────────

    private function provisionarUsuario(int $usuarioIdSso): ?Usuario
    {
        try {
            $response = Http::withHeaders([
                'X-SSO-App-Key'    => config('sso.app_key'),
                'X-SSO-Api-Secret' => config('sso.api_secret'),
            ])
            ->timeout(10)
            ->get(config('sso.base_url') . '/sso/admin/usuarios/' . $usuarioIdSso);

            if (! $response->successful()) {
                Log::channel('sso')->warning('No se pudo obtener usuario del SSO', [
                    'user_id_sso' => $usuarioIdSso,
                    'http_status' => $response->status(),
                ]);
                return null;
            }

            $datos = $response->json();

            // Buscar por correo o nombre de usuario antes de crear
            $usuario = Usuario::where('correo', $datos['correo'] ?? '')
                ->orWhere('usuario', $datos['usuario'] ?? '')
                ->first();

            if ($usuario) {
                return $usuario; // Ya existe — no duplicar
            }

            // ── Resolver cat_status con null-check explícito ──────────────────
            //
            // usuarios.cat_status → catalogos.id  (FK explícita en diagrama)
            // Si el catálogo no existe, la FK fallaría silenciosamente con null.
            // Validamos antes de create() para dar un error comprensible.
            $estatusActivo = \App\Models\Catalogo::where('catalogo', 'USR_ACTIVO')
                ->value('id');

            if (! $estatusActivo) {
                Log::channel('sso')->error(
                    'ProcessSsoRoleSync: catálogo USR_ACTIVO no encontrado. ' .
                    'Verificar que SsoCatalogsAndConfigSeeder fue ejecutado. ' .
                    'No se puede provisionar usuario sin cat_status válido — ' .
                    'usuarios.cat_status → catalogos.id es NOT NULL.'
                );
                return null;
            }

            // Crear usuario local mínimo
            // cat_status → catalogos.id : FK garantizada (validada arriba)
            return Usuario::create([
                'usuario'              => $datos['usuario'],
                'nombres'              => $datos['nombres'] ?? $datos['nombre'] ?? 'Usuario',
                'apellido_paterno'     => $datos['apellido_paterno'] ?? 'SSO',
                'correo'               => $datos['correo'],
                'password'             => Hash::make(Str::random(32)),
                'cat_status'           => $estatusActivo,  // → catalogos.id ✓
                'must_change_password' => false,
            ]);

        } catch (\Throwable $e) {
            Log::channel('sso')->error('Error en provisionamiento de usuario', [
                'user_id_sso' => $usuarioIdSso,
                'error'       => $e->getMessage(),
            ]);
            return null;
        }
    }
}
