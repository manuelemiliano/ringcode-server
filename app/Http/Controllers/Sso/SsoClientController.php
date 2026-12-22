<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Login;
use App\Services\Organigrama\OrganigramaCanonicalHasher;
use App\Services\Organigrama\OrganigramaReplicaSyncService;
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
    // ── INICIO DEL FLUJO ────────────────────────────────重的──────────────────────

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

        $ssoBaseUrl = config('sso.base_url');
        $baseUrl = is_string($ssoBaseUrl) ? $ssoBaseUrl : '';

        $appKey = config('sso.app_key');
        $clientId = is_string($appKey) ? $appKey : '';

        $authorizeUrl = $baseUrl . '/sso/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => $clientId,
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
        // ── Verificar error del SSO ───────────────────────────────────────────
        if ($request->has('error')) {
            $descripcion = $request->input('error_description', 'Acceso denegado por el SSO.');
            return redirect()->route('sso.client.error')->withErrors(['sso' => $descripcion]);
        }

        // ── Verificar state CSRF ──────────────────────────────────────────────
        $rawState = $request->input('state', '');
        $stateRecibido = is_string($rawState) ? $rawState : '';
        
        $stateKey = 'sso_state_' . $stateRecibido;
        $rawStoredState = cache()->pull($stateKey, '');
        $stateAlmacenado = is_string($rawStoredState) ? $rawStoredState : '';

        if (! hash_equals($stateAlmacenado, $stateRecibido)) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'Error de seguridad: state inválido. Intenta de nuevo.']);
        }

        $rawCode = $request->input('code');
        $code = is_string($rawCode) ? $rawCode : '';

        if ($code === '') {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se recibió el código de autorización.']);
        }

        // ── Canjear el code por un token ──────────────────────────────────────
        $ssoBaseUrl = config('sso.base_url');
        $baseUrl = is_string($ssoBaseUrl) ? $ssoBaseUrl : '';

        $appKey = config('sso.app_key');
        $clientId = is_string($appKey) ? $appKey : '';

        $apiSecret = config('sso.api_secret');
        $clientSecret = is_string($apiSecret) ? $apiSecret : '';

        try {
            $respuesta = Http::asForm()
                ->timeout(10)
                ->post($baseUrl . '/sso/token', [
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'client_id'     => $clientId,
                    'client_secret' => $clientSecret,
                    'redirect_uri'  => route('sso.client.callback'),
                ]);
        } catch (\Exception $e) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se pudo conectar con el SSO. Intenta más tarde.']);
        }

        if (! $respuesta->successful()) {
            $error = $respuesta->json('error_description', 'Error al obtener el token.');
            return redirect()->route('sso.client.error')->withErrors(['sso' => is_string($error) ? $error : 'Error al obtener el token.']);
        }

        $tokenData = $respuesta->json();
        $tokenArray = is_array($tokenData) ? $tokenData : [];
        $accessToken = isset($tokenArray['access_token']) && is_string($tokenArray['access_token']) ? $tokenArray['access_token'] : '';

        // ── Obtener datos del usuario via /sso/userinfo ───────────────────────
        try {
            $userInfoResp = Http::withToken($accessToken)
                ->timeout(10)
                ->get($baseUrl . '/sso/userinfo');
        } catch (\Exception $e) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'No se pudieron obtener los datos del usuario.']);
        }

        if (! $userInfoResp->successful()) {
            return redirect()->route('sso.client.error')
                ->withErrors(['sso' => 'Error al obtener perfil del usuario.']);
        }

        $userInfoData = $userInfoResp->json();
        $userInfo = is_array($userInfoData) ? $userInfoData : [];

        $roleNameVal = isset($userInfo['role_name']) && is_string($userInfo['role_name']) ? $userInfo['role_name'] : '';
        $subVal = isset($userInfo['sub']) && is_string($userInfo['sub']) ? $userInfo['sub'] : '';
        $usuarioVal = isset($userInfo['usuario']) && is_string($userInfo['usuario']) ? $userInfo['usuario'] : '';
        $nombreVal = isset($userInfo['nombre']) && is_string($userInfo['nombre']) ? $userInfo['nombre'] : '';
        $correoVal = isset($userInfo['correo']) && is_string($userInfo['correo']) ? $userInfo['correo'] : '';
        $appIdVal = isset($userInfo['app_id']) ? $userInfo['app_id'] : null;

        // ── Almacenar token y datos en sesión del aplicativo ──────────────────
        $jti = $this->extraerJtiDeToken($accessToken);

        $rolLocal   = Role::where('name', $roleNameVal)->first();
        $roleIdLocal = $rolLocal?->id;  // null si el rol no existe localmente todavía

        $expiresIn = isset($tokenArray['expires_in']) && (is_int($tokenArray['expires_in']) || is_float($tokenArray['expires_in'])) ? $tokenArray['expires_in'] : 3600;

        // Registrar sesión en BD local (sso_sessions)
        $ssoSession = SsoSession::create([
            'jti'              => $jti ?? \Illuminate\Support\Str::uuid(),
            'access_token'     => $accessToken,
            'usuario_id'       => null,
            'usuario_sub'      => $subVal,
            'role_name'        => $roleNameVal,
            'role_id'          => $roleIdLocal,
            'activa'           => true,
            'token_expires_at' => now()->addSeconds($expiresIn),
            'ip_address'       => request()->ip(),
            'user_agent'       => request()->userAgent(),
        ]);

        // Guardar también en session() de Laravel
        session([
            'sso_access_token'  => $accessToken,
            'sso_token_expires' => now()->addSeconds($expiresIn)->toIso8601String(),
            'sso_session_id'    => $ssoSession->id,
            'sso_user'          => [
                'sub'        => $subVal,
                'usuario'    => $usuarioVal,
                'nombre'     => $nombreVal,
                'correo'     => $correoVal,
                'role_id'    => $roleIdLocal,
                'role_name'  => $roleNameVal,
                'app_id'     => $appIdVal,
            ],
        ]);

        // ── Provisionar o sincronizar usuario local ───────────────────────────
        $usuarioLocal = Usuario::where('uuid', $subVal)
            ->orWhere('correo', $correoVal)
            ->orWhere('usuario', $usuarioVal)
            ->first();

        if (! $usuarioLocal) {
            $nombreParts = explode(' ', $nombreVal, 2);
            $rawStatusActivo = Catalogo::where('catalogo', 'USR_ACTIVO')->value('id');
            $statusActivoId = is_numeric($rawStatusActivo) ? (int) $rawStatusActivo : null;

            $usuarioLocal = Usuario::create([
                'uuid'                 => $subVal,
                'usuario'              => $usuarioVal,
                'nombres'              => $nombreParts[0], // Sin operador ?? innecesario
                'apellido_paterno'     => $nombreParts[1] ?? '',
                'correo'               => $correoVal,
                'password'             => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                'cat_status'           => $statusActivoId,
                'must_change_password' => false,
                'sso_managed'          => true,
                'email_verified_at'    => now(),
            ]);
        } else {
            $usuarioLocal->update([
                'uuid'        => $subVal,
                'sso_managed' => true,
            ]);
        }

        // ── Sincronizar roles en role_user ────────────────────────────────────
        $rawRolesSso = isset($userInfo['roles']) && is_array($userInfo['roles']) ? $userInfo['roles'] : [];
        $rolesDelSso = $rawRolesSso;

        if (! empty($rolesDelSso)) {
            \DB::table('role_user')
                ->where('usuario_id', $usuarioLocal->id)
                ->where('sso_managed', true)
                ->delete();

            foreach ($rolesDelSso as $rolSso) {
                if (is_array($rolSso) && isset($rolSso['role_name']) && is_string($rolSso['role_name'])) {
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
        }

        // ── Actualizar sso_session con usuario_id ─────────────────────────────
        $ssoSession->update(['usuario_id' => $usuarioLocal->id]);

        // ── Actualizar session() con todos los roles ──────────────────────────
        $rawExistingSsoUser = session('sso_user', []);
        $existingSsoUser = is_array($rawExistingSsoUser) ? $rawExistingSsoUser : [];
        
        $firstRole = isset($rolesDelSso[0]) && is_array($rolesDelSso[0]) ? $rolesDelSso[0] : [];
        $firstRoleId = isset($firstRole['role_id']) ? $firstRole['role_id'] : null;
        $firstRoleName = isset($firstRole['role_name']) && is_string($firstRole['role_name']) ? $firstRole['role_name'] : null;

        session(['sso_user' => array_merge($existingSsoUser, [
            'roles'    => $rolesDelSso,
            'role_id'  => $firstRoleId,
            'role_name'=> $firstRoleName,
        ])]);

        // ── Zero-Blindness JIT: sincronizar asignaciones de organigrama ───────
        if (config('sso.organigrama_sync') === true && is_array($userInfo['organigrama'] ?? null)) {
            /** @var array<string, mixed> $organigramaInfo */
            $organigramaInfo = $userInfo['organigrama'];
            app(OrganigramaReplicaSyncService::class)->syncUserAssignmentsJit($usuarioLocal, $organigramaInfo);
        }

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
            $payloadDecoded = json_decode(
                base64_decode(strtr($partes[1], '-_', '+/')),
                true
            );
            $payload = is_array($payloadDecoded) ? $payloadDecoded : [];
            return isset($payload['jti']) && is_string($payload['jti']) ? $payload['jti'] : null;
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
        $rawToken = session('sso_access_token');
        $token = is_string($rawToken) ? $rawToken : null;

        $ssoBaseUrl = config('sso.base_url');
        $baseUrl = is_string($ssoBaseUrl) ? $ssoBaseUrl : '';

        if ($token && $baseUrl !== '') {
            try {
                Http::withToken($token)
                    ->timeout(5)
                    ->post($baseUrl . '/sso/logout', ['type' => $tipo]);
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
     */
    public function roles(Request $request): JsonResponse
    {
        if (! $this->validarSsoKey($request)) {
            return response()->json(['error' => 'no_autorizado'], 401);
        }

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
                'slug'        => \Illuminate\Support\Str::slug($r->name),
                'permissions' => $r->permissions->pluck('slug')->toArray(),
            ]);

        return response()->json([
            'hash' => hash('sha256', $roles->toJson()),
        ]);
    }

    /**
     * GET /sso/client/organigrama/hash
     *
     * Expone el hash canónico actual del organigrama replicado para verificación
     * rápida de integridad desde el SSO Central.
     */
    public function organigramaHash(Request $request, OrganigramaCanonicalHasher $hasher): JsonResponse
    {
        if (! $this->validarSsoKey($request)) {
            return response()->json(['error' => 'no_autorizado'], 401);
        }

        $syncEnabled = (bool) config('sso.organigrama_sync', false);

        return response()->json([
            'organigrama_sync' => $syncEnabled,
            'organigrama_hash' => $syncEnabled ? $hasher->computeCurrentHash() : null,
            'versiones'        => $syncEnabled ? $hasher->resumenVersionesVigentes() : [],
        ]);
    }

    // ── HELPER PRIVADO ────────────────────────────────────────────────────────

    /**
     * Valida que la request viene del SSO Central.
     */
    private function validarSsoKey(Request $request): bool
    {
        $keyRecibida = $request->header('X-SSO-Key');
        $keyEsperada = config('sso.api_secret');

        if (!is_string($keyRecibida) || !is_string($keyEsperada) || $keyEsperada === '' || $keyRecibida === '') {
            return false;
        }

        return hash_equals($keyEsperada, $keyRecibida);
    }
}