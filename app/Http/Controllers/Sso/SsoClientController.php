<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionSistema;
use App\Models\Login;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Models\SsoSession;
use App\Models\Role;
use App\Models\Usuario;

/**
 * SsoClientController — Aplicativo Cliente
 * ──────────────────────────────────────────
 * Se instala en cada aplicativo cliente (AUTH_MODE=remote).
 * NO existe en el SSO Central.
 *
 * Responsabilidad: completar el lado del cliente del flujo OAuth:
 *   - Iniciar el flujo redirigiendo al SSO (login)
 *   - Recibir el authorization_code en el callback
 *   - Canjear el code por un token (POST /sso/token)
 *   - Establecer la sesión local del aplicativo
 *   - Cerrar sesión local o global
 *
 * Endpoints:
 *   GET  /auth/sso/login     → Inicia el flujo — redirige al SSO
 *   GET  /auth/sso/callback  → Recibe el code del SSO y obtiene el token
 *   POST /auth/sso/logout    → Cierra sesión (local o global)
 *   GET  /sso/roles          → Expone el catálogo de roles del aplicativo (para el SSO)
 *   GET  /sso/roles/hash     → Expone el hash del catálogo (para verificación rápida)
 */
class SsoClientController extends Controller
{
    // ── INICIO DEL FLUJO ──────────────────────────────────────────────────────

    /**
     * GET /auth/sso/login
     *
     * Redirige al usuario al SSO Central para autenticarse.
     * Genera y almacena un state CSRF para verificarlo en el callback.
     */
    public function login(): RedirectResponse
    {
        $state = Str::random(40);
        cache()->put('sso_state_' . $state, $state, now()->addMinutes(5));

        $authorizeUrl = config('sso.base_url') . '/sso/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => config('sso.app_key'),
            'redirect_uri'  => route('sso.client.callback'),
            'state'         => $state,
        ]);
        return redirect()->away($authorizeUrl);
    }

    // ── CALLBACK — CANJEAR CODE POR TOKEN ─────────────────────────────────────

    /**
     * GET /auth/sso/callback
     *
     * Recibe el authorization_code del SSO tras la autenticación exitosa.
     * Canjea el code por un JWT y establece la sesión local.
     *
     * Query params recibidos del SSO:
     *   code  → authorization_code (válido por 60 segundos)
     *   state → debe coincidir con el state almacenado en sesión
     *
     * En caso de rechazo del SSO:
     *   error             → ej: "access_denied"
     *   error_description → descripción legible
     */
    public function callback(Request $request): RedirectResponse
    {
        //dd($request->all());
        // ── Verificar error del SSO ───────────────────────────────────────────
        if ($request->has('error')) {
            $descripcion = $request->input('error_description', 'Acceso denegado por el SSO.');
            return redirect()->route('sso.client.error')->withErrors(['sso' => $descripcion]);
        }

        // ── Verificar state CSRF ──────────────────────────────────────────────
        $stateRecibido  = $request->input('state', '');
        $stateAlmacenado = cache()->pull('sso_state_' . $stateRecibido, '');

        if (! hash_equals($stateAlmacenado, $stateRecibido)) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'Error de seguridad: state inválido. Intenta de nuevo.']);
        }

        $code = $request->input('code');

        if (! $code) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se recibió el código de autorización.']);
        }

        // ── Canjear el code por un token ──────────────────────────────────────
        try {
            $respuesta = Http::asForm()
                ->timeout(10)
                ->post(config('sso.base_url') . '/sso/token', [
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'client_id'     => config('sso.app_key'),
                    'client_secret' => config('sso.api_secret'),
                    'redirect_uri'  => route('sso.client.callback'),
                ]);
            \Log::info('SSO token response', [
                'status' => $respuesta->status(),
                'body'   => $respuesta->body(),
            ]);
        } catch (\Exception $e) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se pudo conectar con el SSO. Intenta más tarde.']);
        }

        if (! $respuesta->successful()) {
            $error = $respuesta->json('error_description', 'Error al obtener el token.');
            return redirect()->route('sso.client.error')->withErrors(['sso' => $error]);
        }

        $tokenData = $respuesta->json();

        // ── Obtener datos del usuario via /sso/userinfo ───────────────────────
        try {
            $userInfoResp = Http::withToken($tokenData['access_token'])
                ->timeout(10)
                ->get(config('sso.base_url') . '/sso/userinfo');
        } catch (\Exception $e) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se pudieron obtener los datos del usuario.']);
        }

        if (! $userInfoResp->successful()) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'Error al obtener perfil del usuario.']);
        }

        $userInfo = $userInfoResp->json();

        // ── Almacenar token y datos en sesión del aplicativo ──────────────────
        // El aplicativo cliente NO usa Passport localmente.
        // Guarda el Bearer token en sesión y lo envía en cada request al SSO/API.
        // Extraer JTI del JWT para indexar la sesión
        $jti = $this->extraerJtiDeToken($tokenData['access_token']);

        $rolLocal   = Role::where('name', $userInfo['role_name'])->first();
        $roleIdLocal = $rolLocal?->id;  // null si el rol no existe localmente todavía


        // Registrar sesión en BD local (sso_sessions)
        $ssoSession = SsoSession::create([
            'jti'              => $jti ?? \Illuminate\Support\Str::uuid(),
            'access_token'     => $tokenData['access_token'],   // cast encrypted → cifrado en BD
            'usuario_id'       => null,      // se reconcilia abajo o via ProcessSsoRoleSync
            'usuario_sub'      => $userInfo['sub'],
            'role_name'        => $userInfo['role_name'],
            'role_id'          => $roleIdLocal,  // ← roles.id LOCAL (null si no existe aún)
            'activa'           => true,
            'token_expires_at' => now()->addSeconds($tokenData['expires_in']),
            'ip_address'       => request()->ip(),
            'user_agent'       => request()->userAgent(),
        ]);

        // Guardar también en session() de Laravel para acceso rápido en requests
        // (evita query a BD en cada request — se usa como caché de primer nivel)
        session([
            'sso_access_token'  => $tokenData['access_token'],
            'sso_token_expires' => now()->addSeconds($tokenData['expires_in'])->toIso8601String(),
            'sso_session_id'    => $ssoSession->id,
            'sso_user'          => [
                'sub'        => $userInfo['sub'],
                'usuario'    => $userInfo['usuario'],
                'nombre'     => $userInfo['nombre'],
                'correo'     => $userInfo['correo'],
                'role_id'    => $roleIdLocal,           // ← ID LOCAL, no del SSO
                'role_name'  => $userInfo['role_name'],
                'app_id'     => $userInfo['app_id'],
            ],
        ]);

        // ── Provisionar o sincronizar usuario local ───────────────────────────
        $usuarioLocal = Usuario::where('uuid', $userInfo['sub'])
            ->orWhere('correo', $userInfo['correo'])
            ->orWhere('usuario', $userInfo['usuario'])
            ->first();

        if (! $usuarioLocal) {
            // Primera vez — crear el usuario local con datos del SSO
            $nombreParts = explode(' ', $userInfo['nombre'], 2);
            $usuarioLocal = Usuario::create([
                'uuid'             => $userInfo['sub'],
                'usuario'          => $userInfo['usuario'],
                'nombres'          => $nombreParts[0] ?? $userInfo['nombre'],
                'apellido_paterno' => $nombreParts[1] ?? '',
                'correo'           => $userInfo['correo'],
                'password'         => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                'sso_managed'      => true,
                'email_verified_at' => now(),
            ]);
        } else {
            // Ya existe — actualizar uuid si no lo tenía y sincronizar datos
            $usuarioLocal->update([
                'uuid'        => $userInfo['sub'],
                'sso_managed' => true,
            ]);
        }

        // ── Sincronizar roles en role_user ────────────────────────────────────
        $rolesDelSso = $userInfo['roles'] ?? [];

        if (! empty($rolesDelSso)) {
            // Eliminar solo los roles SSO anteriores
            \DB::table('role_user')
                ->where('usuario_id', $usuarioLocal->id)
                ->where('sso_managed', true)
                ->delete();

            // Insertar todos los roles activos del SSO
            foreach ($rolesDelSso as $rolSso) {
                $rolLocal = \App\Models\Role::where('name', $rolSso['role_name'])->first();
                if ($rolLocal) {
                    \DB::table('role_user')->insertOrIgnore([
                        'usuario_id'  => $usuarioLocal->id,
                        'role_id'     => $rolLocal->id,
                        'sso_managed' => true,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                }
            }
        }

        // ── Actualizar sso_session con usuario_id ─────────────────────────────
        $ssoSession->update(['usuario_id' => $usuarioLocal->id]);

        // ── Actualizar session() con todos los roles ──────────────────────────
        session(['sso_user' => array_merge(session('sso_user', []), [
            'roles'    => $rolesDelSso,
            'role_id'  => $rolesDelSso[0]['role_id'] ?? null,
            'role_name'=> $rolesDelSso[0]['role_name'] ?? null,
        ])]);
        // ── Autenticar en Laravel ─────────────────────────────────────────────
        Auth::login($usuarioLocal);

        // ── Redirigir al destino original ─────────────────────────────────────
        return redirect()->intended(route('administracion.index'));
    }


    private function extraerJtiDeToken(string $token): ?string
    {
        $partes = explode('.', $token);
        if (count($partes) !== 3) {
            return null;
        }
        try {
            $payload = json_decode(
                base64_decode(strtr($partes[1], '-_', '+/')),
                true
            );
            return $payload['jti'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }
    // ── LOGOUT ────────────────────────────────────────────────────────────────

    /**
     * POST /auth/sso/logout
     *
     * Cierra la sesión en el aplicativo y notifica al SSO.
     * Body: { "type": "local" | "global" }
     */
    public function logout(Request $request): RedirectResponse
    {
        $tipo  = $request->input('type', 'local');
        $token = session('sso_access_token');

        if ($token) {
            // Notificar al SSO del cierre de sesión
            try {
                Http::withToken($token)
                    ->timeout(5)
                    ->post(config('sso.base_url') . '/sso/logout', ['type' => $tipo]);
            } catch (\Exception) {
                // Si el SSO no responde, cerramos sesión local de todas formas
            }
        }

        // Limpiar sesión local del aplicativo
        session()->forget(['sso_access_token', 'sso_token_expires', 'sso_user']);
        session()->invalidate();
        session()->regenerateToken();

        return redirect()->route('login');
    }

    // ── ENDPOINTS EXPUESTOS AL SSO (sincronización de roles) ──────────────────

    /**
     * GET /sso/roles
     *
     * Expone el catálogo completo de roles del aplicativo al SSO.
     * El SSO llama este endpoint al sincronizar (RefreshAppRoles job).
     *
     * Autenticación: API key del SSO en header X-SSO-Key
     * (el SSO usa su propia app_key para identificarse)
     *
     * Respuesta esperada:
     *   {
     *     "hash": "sha256...",
     *     "roles": [
     *       { "id": 1, "name": "Administrador", "slug": "admin", "permissions": [...] },
     *       { "id": 2, "name": "Consulta", "slug": "consulta", "permissions": [...] }
     *     ]
     *   }
     */
    public function roles(Request $request): JsonResponse
    {
        if (! $this->validarSsoKey($request)) {
            return response()->json(['error' => 'no_autorizado'], 401);
        }

        // Obtener roles del sistema local (usando el modelo Role del esqueleto)
        $roles = \App\Models\Role::with('permissions:id,slug,name')
            ->get()
            ->map(fn (\App\Models\Role $r) => [
                'id'          => $r->id,
                'name'        => $r->name,
                'slug'        => \Illuminate\Support\Str::slug($r->name),
                'permissions' => $r->permissions->pluck('slug')->toArray(),
            ]);

        $hash = hash('sha256', $roles->toJson());

        return response()->json([
            'hash'  => $hash,
            'roles' => $roles,
        ]);
    }

    /**
     * GET /sso/roles/hash
     *
     * Expone solo el hash del catálogo actual.
     * El SSO lo llama periódicamente para verificar si cambió algo
     * sin transferir el catálogo completo (CheckAppIntegrity job).
     *
     * Respuesta: { "hash": "sha256..." }
     */
    public function rolesHash(Request $request): JsonResponse
    {
        if (! $this->validarSsoKey($request)) {
            return response()->json(['error' => 'no_autorizado'], 401);
        }

        $roles = \App\Models\Role::with('permissions:id,slug')
            ->get()
            ->map(fn (\App\Models\Role $r) => [
                'id'          => $r->id,
                'name'        => $r->name,
                'permissions' => $r->permissions->pluck('slug')->toArray(),
            ]);

        return response()->json([
            'hash' => hash('sha256', $roles->toJson()),
        ]);
    }

    // ── HELPER PRIVADO ────────────────────────────────────────────────────────

    /**
     * Valida que la request viene del SSO Central.
     * El SSO envía su app_key en el header X-SSO-Key.
     * El aplicativo verifica contra SSO_APP_KEY del .env
     * (que es el app_key del SSO como aplicativo — es bidireccional).
     *
     * Por simplicidad en desarrollo, cualquier X-SSO-Key configurada en el
     * .env del cliente se acepta. En producción se debe implementar con HMAC.
     */
    private function validarSsoKey(Request $request): bool
    {
        $keyRecibida  = $request->header('X-SSO-Key', '');
        $keyEsperada  = config('sso.api_secret', '');

        if (! $keyEsperada || ! $keyRecibida) {
            return false;
        }

        return hash_equals($keyEsperada, $keyRecibida);
    }
}
