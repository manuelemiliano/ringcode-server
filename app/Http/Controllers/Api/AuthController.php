<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Models\Catalogo;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use App\Http\Resources\UsuarioResource;
use Throwable;

/**
 * AuthController
 *
 * Gestiona la autenticación stateless de la API para la app móvil Flutter.
 * Emite y revoca Bearer Tokens mediante Laravel Sanctum.
 *
 * Habilidades del modelo Usuario aprovechadas:
 *  - HasApiTokens     → createToken / tokens()->delete()
 *  - SoftDeletes      → Usuario bloqueado/eliminado no puede autenticarse
 *  - Relación roles   → Se incluyen en la respuesta del token
 *  - cat_status       → Se valida contra el catálogo ACTIVO
 *  - must_change_password → Se notifica en la respuesta para que Flutter redirija
 */
class AuthController extends Controller
{
    // ─── CONSTANTES ──────────────────────────────────────────────────────────

    /** Nombre del catálogo que representa usuario activo en la tabla 'catalogos' */
    private const CATALOGO_ACTIVO = 'USR_ACTIVO';

    /** Habilidades (abilities) base para el token de un usuario autenticado */
    private const TOKEN_ABILITIES_DEFAULT = ['api:access'];

    // ─── LOGIN ────────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/auth/login
     *
     * Autentica al usuario por 'usuario' (username) o 'correo' (email),
     * valida su estatus, y emite un Bearer Token de Sanctum nombrado
     * según el dispositivo informado por la app Flutter.
     *
     * @param  LoginRequest $request  Validado: login | password | device_name
     * @return JsonResponse
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            // 1. Obtener y asegurar string del login
            $loginInput = $request->string('login')->toString();
            $usuario = $this->resolverUsuario($loginInput);

            // 2. Validar existencia y credenciales asegurando string para el password
            $passwordInput = $request->string('password')->toString();
            if (!$usuario || !Hash::check($passwordInput, $usuario->password)) {
                return $this->respuestaError(
                    'Credenciales incorrectas. Verifica tu usuario y contraseña.',
                    401
                );
            }

            // 3. Validar que el usuario tenga estatus ACTIVO en el catálogo
            if (!$this->usuarioEstaActivo($usuario)) {
                return $this->respuestaError(
                    'Tu cuenta no se encuentra activa. Contacta al administrador.',
                    401
                );
            }

            // 4. Revocar tokens previos del mismo dispositivo (evita acumulación)
            $usuario->tokens()
                ->where('name', $request->input('device_name'))
                ->delete();

            // 5. Determinar habilidades del token según roles del usuario
            $abilities = $this->resolverAbilities($usuario);

            $deviceName = $request->string('device_name')->toString();

            // 6. Emitir nuevo token de Sanctum
            $token = $usuario->createToken(
                name: $deviceName,
                abilities: $abilities,
                expiresAt: $this->resolverExpiracion(),
            );

            // 7. Cargar relaciones para la respuesta (eager load eficiente)
            $usuario->loadMissing(['roles.permissions','estatus','configuraciones.estatus']);

            // 8. Construir respuesta exitosa
            return response()->json([
                'success' => true,
                'code'    => 200,
                'message' => 'Autenticación exitosa.',
                'data'    => [
                    'token'        => $token->plainTextToken,
                    'token_type'   => 'Bearer',
                    'expires_at'   => $token->accessToken->expires_at?->toIso8601String(),
                    'abilities'    => $abilities,
                    // Banderas de flujo para que Flutter tome decisiones de navegación
                    'flags' => [
                        'must_change_password' => (bool) $usuario->must_change_password,
                        'two_factor_enabled'   => !is_null($usuario->two_factor_confirmed_at),
                    ],
                    'usuario' => UsuarioResource::make($usuario)->resolve(),
                ],
            ], 200);

        } catch (Throwable $e) {
            // Log seguro: no exponer stack trace al cliente
            Log::error('[AuthController@login] Error inesperado', [
                'login'   => $request->input('login'),
                'device'  => $request->input('device_name'),
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return $this->respuestaError(
                'Ocurrió un error interno. Intenta más tarde.',
                500
            );
        }
    }

    // ─── LOGOUT ───────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/auth/logout
     *
     * Revoca ÚNICAMENTE el token activo con el que se hizo la petición.
     * Ruta protegida por middleware 'auth:sanctum'.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            /** @var Usuario $user */
            $user = $request->user();

            /** @var \Laravel\Sanctum\PersonalAccessToken $currentToken */
            $currentToken = $user->currentAccessToken();
            $tokenName    = $currentToken->name;

            // Revocar solo el token actual (no cierra otras sesiones/dispositivos)
            $currentToken->delete();

            Log::info('[AuthController@logout] Token revocado', [
                'usuario_id' => $user->id,
                'token_name' => $tokenName,
            ]);

            return response()->json([
                'success' => true,
                'code'    => 200,
                'message' => 'Sesión cerrada correctamente.',
                'data'    => null,
            ], 200);

        } catch (Throwable $e) {
            Log::error('[AuthController@logout] Error al revocar token', [
                'message' => $e->getMessage(),
            ]);

            return $this->respuestaError('Error al cerrar sesión.', 500);
        }
    }

    // ─── LOGOUT ALL DEVICES ───────────────────────────────────────────────────

    /**
     * POST /api/v1/auth/logout-all
     *
     * Revoca TODOS los tokens del usuario autenticado (cierre de sesión global).
     * Útil cuando se detecta compromiso de cuenta o cambio de contraseña.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function logoutAll(Request $request): JsonResponse
    {
        try {
            /** @var Usuario $usuario */
            $usuario = $request->user();
            $count   = $usuario->tokens()->count();

            $usuario->tokens()->delete();

            Log::warning('[AuthController@logoutAll] Todos los tokens revocados', [
                'usuario_id'     => $usuario->id,
                'tokens_revoked' => $count,
            ]);

            return response()->json([
                'success' => true,
                'code'    => 200,
                'message' => "Sesión cerrada en todos los dispositivos ({$count} token(s) revocados).",
                'data'    => null,
            ], 200);

        } catch (Throwable $e) {
            Log::error('[AuthController@logoutAll] Error', ['message' => $e->getMessage()]);
            return $this->respuestaError('Error al cerrar sesiones.', 500);
        }
    }

    // ─── ME ───────────────────────────────────────────────────────────────────

    /**
     * GET /api/v1/auth/me
     *
     * Devuelve el perfil del usuario autenticado junto con sus roles y permisos.
     * No re-emite token. Solo lectura de identidad.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var Usuario $usuario */
        $usuario = $user->loadMissing(['roles.permissions', 'estatus', 'configuraciones.estatus']);

        return response()->json([
            'success' => true,
            'code'    => 200,
            'message' => 'Perfil del usuario autenticado.',
            'data'    => [
                'id'              => $usuario->id,
                'uuid'            => $usuario->uuid,
                'nombre_usuario'  => $usuario->usuario,
                'nombre_completo' => trim(
                    "{$usuario->nombres} {$usuario->apellido_paterno} " .
                    ($usuario->apellido_materno ?? '')
                ),
                'correo'  => $usuario->correo,
                'estatus' => $usuario->estatus?->catalogo,
                'flags'   => [
                    'must_change_password' => (bool) $usuario->must_change_password,
                    'two_factor_enabled'   => !is_null($usuario->two_factor_confirmed_at),
                    'sso_managed'          => (bool) $usuario->sso_managed,
                ],
                'roles' => $usuario->roles->map(fn($role) => [
                    'id'          => $role->id,
                    'name'        => $role->name,
                    'permissions' => $role->permissions->pluck('slug'),
                ]),
                'token_abilities' => $user->currentAccessToken()->abilities,
                'usuario'         => UsuarioResource::make($usuario)->resolve(),
            ],
        ], 200);
    }

    // ─── HELPERS PRIVADOS ────────────────────────────────────────────────────

    /**
     * Busca un Usuario por 'usuario' (username) o 'correo' (email).
     * withTrashed(false) implícito: SoftDeletes excluye eliminados automáticamente.
     */
    private function resolverUsuario(string $login): ?Usuario
    {
        return Usuario::where('usuario', $login)
            ->orWhere('correo', $login)
            ->first();
    }

    /**
     * Verifica si el usuario tiene estatus activo comparando contra el catálogo.
     * Evita hardcodear IDs numéricos; usa el slug del catálogo.
     */
    private function usuarioEstaActivo(Usuario $usuario): bool
    {
        $idActivo = Catalogo::where('catalogo', self::CATALOGO_ACTIVO)->value('id');

        if ($idActivo === null || !is_numeric($idActivo)) {
            Log::critical('[AuthController] Catálogo ' . self::CATALOGO_ACTIVO . ' no encontrado o inválido en BD.');
            return false;
        }

        return (int) $usuario->cat_status === (int) $idActivo;
    }

    /**
     * Construye las abilities del token según los roles del usuario.
     * Se pueden extender aquí con lógica de negocio (ej: rol ADMIN → 'admin:all').
     *
     * @return list<string>
     */
    private function resolverAbilities(Usuario $usuario): array
    {
        $abilities = self::TOKEN_ABILITIES_DEFAULT;

        // Cargamos roles si aún no están cargados
        $usuario->loadMissing('roles');

        foreach ($usuario->roles as $role) {
            // Slug del rol como ability: "role:admin", "role:operador", etc.
            $abilities[] = 'role:' . strtolower(str_replace(' ', '_', $role->name));
        }

        // array_values reindexa el arreglo, asegurando que sea un list<string> válido
        return array_values(array_unique($abilities));
    }

    /**
     * Calcula la fecha de expiración del token.
     * Lee SANCTUM_TOKEN_EXPIRATION_MINUTES del .env (null = sin expiración).
     *
     * @return \Carbon\CarbonInterface|null
     */
    private function resolverExpiracion(): ?\Carbon\CarbonInterface
    {
        $minutes = config('sanctum.expiration');

        if ($minutes === null || !is_numeric($minutes)) {
            return null; // Token permanente (hasta logout)
        }

        return now()->addMinutes((int) $minutes);
    }

    /**
     * Construye una respuesta de error JSON estandarizada.
     *
     * @param  string  $message
     * @param  int     $httpCode
     * @return JsonResponse
     */
    private function respuestaError(string $message, int $httpCode = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code'    => $httpCode,
            'message' => $message,
            'data'    => null,
        ], $httpCode);
    }
}
