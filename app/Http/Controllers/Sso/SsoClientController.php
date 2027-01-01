<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Login;
use App\Services\Organigrama\OrganigramaCanonicalHasher;
use App\Services\Organigrama\OrganigramaReplicaSyncService;
use App\Services\Sso\SsoClientLogoutService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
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
     * Genera y almacena state CSRF, nonce OIDC y PKCE S256 ligados a la sesión.
     */
    public function login(Request $request): RedirectResponse
    {
        abort_if(config('sso.mode') !== 'remote', 404);

        $state = Str::random(40);
        $nonce = Str::random(40);

        $request->session()->put([
            'sso_oauth_state' => $state,
            'sso_oidc_nonce'  => $nonce,
        ]);

        $ssoBaseUrl = config('sso.base_url');
        $baseUrl = is_string($ssoBaseUrl) ? $ssoBaseUrl : '';

        $appKey = config('sso.app_key');
        $clientId = is_string($appKey) ? $appKey : '';

        $query = [
            'response_type' => 'code',
            'client_id'     => $clientId,
            'redirect_uri'  => route('sso.client.callback'),
            'state'         => $state,
            'nonce'         => $nonce,
        ];

        $rawScopes = config('sso.scopes');
        if (is_string($rawScopes) && trim($rawScopes) !== '') {
            $query['scope'] = trim($rawScopes);
        }

        if ((bool) config('sso.pkce_enabled', true)) {
            $codeVerifier = Str::random(64);
            $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
            $request->session()->put('sso_pkce_verifier', $codeVerifier);
            $query['code_challenge'] = $codeChallenge;
            $query['code_challenge_method'] = 'S256';
        } else {
            $request->session()->forget('sso_pkce_verifier');
        }

        $authorizeUrl = $baseUrl . '/sso/authorize?' . http_build_query($query);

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
        abort_if(config('sso.mode') !== 'remote', 404);

        // ── Verificar error del SSO ───────────────────────────────────────────
        if ($request->has('error')) {
            $rawDescripcion = $request->input('error_description', 'Acceso denegado por el SSO.');
            $descripcion = is_string($rawDescripcion) && $rawDescripcion !== ''
                ? $rawDescripcion
                : 'Acceso denegado por el SSO.';
            return redirect()->route('sso.client.error')->withErrors(['sso' => $descripcion]);
        }

        // ── Verificar state CSRF (ligado a sesión, un solo uso) ───────────────
        $rawStateAlmacenado = $request->session()->pull('sso_oauth_state');
        $stateAlmacenado = is_string($rawStateAlmacenado) ? $rawStateAlmacenado : '';

        $rawCodeVerifier = $request->session()->pull('sso_pkce_verifier');
        $codeVerifier = is_string($rawCodeVerifier) ? $rawCodeVerifier : '';

        $rawNonceAlmacenado = $request->session()->pull('sso_oidc_nonce');
        $nonceAlmacenado = is_string($rawNonceAlmacenado) ? $rawNonceAlmacenado : '';

        $rawState = $request->input('state', '');
        $stateRecibido = is_string($rawState) ? $rawState : '';

        if ($stateAlmacenado === '' || $stateRecibido === '' || ! hash_equals($stateAlmacenado, $stateRecibido)) {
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

        $tokenPayload = [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri'  => route('sso.client.callback'),
        ];

        if ($codeVerifier !== '') {
            $tokenPayload['code_verifier'] = $codeVerifier;
        }

        try {
            $respuesta = Http::asForm()
                ->timeout(10)
                ->post($baseUrl . '/sso/token', $tokenPayload);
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
        $refreshToken = isset($tokenArray['refresh_token']) && is_string($tokenArray['refresh_token']) && $tokenArray['refresh_token'] !== ''
            ? $tokenArray['refresh_token']
            : null;
        $idToken = isset($tokenArray['id_token']) && is_string($tokenArray['id_token']) && $tokenArray['id_token'] !== ''
            ? $tokenArray['id_token']
            : null;

        // ── Validar id_token OIDC si fue emitido por el SSO ───────────────────
        if ($idToken !== null) {
            $errorIdToken = $this->validarIdToken($idToken, $nonceAlmacenado);
            if ($errorIdToken !== null) {
                return redirect()->route('sso.client.error')->withErrors(['sso' => $errorIdToken]);
            }
        }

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
            'refresh_token'    => $refreshToken,
            'id_token'         => $idToken,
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
        $sessionData = [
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
        ];

        if ($idToken !== null) {
            $sessionData['sso_id_token'] = $idToken;
        }

        $request->session()->put($sessionData);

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
        $rawExistingSsoUser = $request->session()->get('sso_user', []);
        $existingSsoUser = is_array($rawExistingSsoUser) ? $rawExistingSsoUser : [];
        
        $firstRole = isset($rolesDelSso[0]) && is_array($rolesDelSso[0]) ? $rolesDelSso[0] : [];
        $firstRoleId = isset($firstRole['role_id']) ? $firstRole['role_id'] : null;
        $firstRoleName = isset($firstRole['role_name']) && is_string($firstRole['role_name']) ? $firstRole['role_name'] : null;

        $request->session()->put('sso_user', array_merge($existingSsoUser, [
            'roles'     => $rolesDelSso,
            'role_id'   => $firstRoleId,
            'role_name' => $firstRoleName,
        ]));

        // ── Zero-Blindness JIT: sincronizar asignaciones de organigrama ───────
        if (config('sso.organigrama_sync') === true && is_array($userInfo['organigrama'] ?? null)) {
            /** @var array<string, mixed> $organigramaInfo */
            $organigramaInfo = $userInfo['organigrama'];
            app(OrganigramaReplicaSyncService::class)->syncUserAssignmentsJit($usuarioLocal, $organigramaInfo);
        }

        // ── Autenticar en Laravel y regenerar sesión (anti Session Fixation) ──
        Auth::login($usuarioLocal);

        $ssoMetadata = [
            'sso_access_token'  => $request->session()->get('sso_access_token'),
            'sso_token_expires' => $request->session()->get('sso_token_expires'),
            'sso_session_id'    => $request->session()->get('sso_session_id'),
            'sso_user'          => $request->session()->get('sso_user'),
        ];

        if ($idToken !== null) {
            $ssoMetadata['sso_id_token'] = $idToken;
        }

        $request->session()->regenerate();
        $request->session()->put($ssoMetadata);

        // ── Redirigir al destino original ─────────────────────────────────────
        return redirect()->intended(route('administracion.index'));
    }

    /**
     * Valida estructura, nonce y firma RS256 (si hay clave pública o JWKS) de un id_token OIDC.
     *
     * @return string|null Null si es válido; mensaje de error descriptivo si falla.
     */
    private function validarIdToken(string $idToken, string $nonceEsperado): ?string
    {
        $partes = explode('.', $idToken);
        if (count($partes) !== 3) {
            return 'Error de seguridad: el id_token tiene un formato inválido.';
        }

        $headerBytes = $this->base64UrlDecode($partes[0]);
        $payloadBytes = $this->base64UrlDecode($partes[1]);
        $signatureBytes = $this->base64UrlDecode($partes[2]);

        if ($headerBytes === null || $payloadBytes === null || $signatureBytes === null) {
            return 'Error de seguridad: no se pudo decodificar el id_token.';
        }

        $headerDecoded = json_decode($headerBytes, true);
        $payloadDecoded = json_decode($payloadBytes, true);

        if (! is_array($headerDecoded) || ! is_array($payloadDecoded)) {
            return 'Error de seguridad: contenido JSON inválido en el id_token.';
        }

        if ($nonceEsperado !== '') {
            $nonceToken = $payloadDecoded['nonce'] ?? null;
            if (! is_string($nonceToken) || $nonceToken === '' || ! hash_equals($nonceEsperado, $nonceToken)) {
                return 'Error de seguridad: nonce inválido en el id_token.';
            }
        }

        $rawPublicKey = config('sso.jwt_public_key');
        $rawJwksUri = config('sso.jwks_uri');
        $hasPublicKey = is_string($rawPublicKey) && trim($rawPublicKey) !== '';
        $hasJwksUri = is_string($rawJwksUri) && trim($rawJwksUri) !== '';

        if ($hasPublicKey || $hasJwksUri) {
            $alg = $headerDecoded['alg'] ?? null;
            if ($alg !== 'RS256') {
                return 'Error de seguridad: algoritmo no soportado en el id_token.';
            }

            $kid = isset($headerDecoded['kid']) && is_string($headerDecoded['kid']) ? $headerDecoded['kid'] : null;
            $pem = $this->resolverClavePublicaIdToken(
                $hasPublicKey ? trim($rawPublicKey) : null,
                $hasJwksUri ? trim($rawJwksUri) : null,
                $kid
            );

            if ($pem === null) {
                return 'Error de seguridad: no se pudo obtener la clave pública para verificar el id_token.';
            }

            $publicKeyResource = openssl_pkey_get_public($pem);
            if ($publicKeyResource === false) {
                return 'Error de seguridad: clave pública inválida para verificar el id_token.';
            }

            $signingInput = $partes[0] . '.' . $partes[1];
            $verificado = openssl_verify($signingInput, $signatureBytes, $publicKeyResource, OPENSSL_ALGO_SHA256);

            if ($verificado !== 1) {
                return 'Error de seguridad: firma criptográfica inválida en el id_token.';
            }
        }

        return null;
    }

    private function base64UrlDecode(string $input): ?string
    {
        $replaced = strtr($input, '-_', '+/');
        $padding = strlen($replaced) % 4;
        if ($padding > 0) {
            $replaced .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($replaced, true);

        return $decoded === false ? null : $decoded;
    }

    private function resolverClavePublicaIdToken(?string $configuredKey, ?string $jwksUri, ?string $kid): ?string
    {
        if ($configuredKey !== null) {
            if (is_file($configuredKey)) {
                $content = file_get_contents($configuredKey);

                return is_string($content) && trim($content) !== '' ? $content : null;
            }

            return str_replace('\n', "\n", $configuredKey);
        }

        if ($jwksUri === null) {
            return null;
        }

        try {
            $resp = Http::timeout(5)->get($jwksUri);
            if (! $resp->successful()) {
                return null;
            }

            $jwks = $resp->json();
            if (! is_array($jwks) || ! isset($jwks['keys']) || ! is_array($jwks['keys'])) {
                return null;
            }

            $selectedJwk = null;
            foreach ($jwks['keys'] as $jwk) {
                if (! is_array($jwk) || ($jwk['kty'] ?? null) !== 'RSA') {
                    continue;
                }
                if ($kid !== null && isset($jwk['kid']) && is_string($jwk['kid']) && hash_equals($kid, $jwk['kid'])) {
                    $selectedJwk = $jwk;
                    break;
                }
                if ($selectedJwk === null) {
                    $selectedJwk = $jwk;
                }
            }

            if ($selectedJwk === null) {
                return null;
            }

            $n = $selectedJwk['n'] ?? null;
            $e = $selectedJwk['e'] ?? null;
            if (! is_string($n) || ! is_string($e) || $n === '' || $e === '') {
                return null;
            }

            return $this->jwkRsaToPem($n, $e);
        } catch (\Throwable) {
            return null;
        }
    }

    private function jwkRsaToPem(string $nB64Url, string $eB64Url): ?string
    {
        $modulus = $this->base64UrlDecode($nB64Url);
        $exponent = $this->base64UrlDecode($eB64Url);

        if ($modulus === null || $exponent === null || $modulus === '' || $exponent === '') {
            return null;
        }

        $rsaPublicKey = $this->derSequence(
            $this->derInteger($modulus) . $this->derInteger($exponent)
        );

        // OID 1.2.840.113549.1.1.1 (rsaEncryption) + NULL
        $algorithmIdentifier = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03" . $this->derLength(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $subjectPublicKeyInfo = $this->derSequence($algorithmIdentifier . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derSequence(string $content): string
    {
        return "\x30" . $this->derLength(strlen($content)) . $content;
    }

    private function derInteger(string $value): string
    {
        if ((ord($value[0]) & 0x80) !== 0) {
            $value = "\x00" . $value;
        }

        return "\x02" . $this->derLength(strlen($value)) . $value;
    }

    /**
     * @param  int<0, max>  $length
     */
    private function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xff) . $bytes;
            $length >>= 8;
        }

        return chr((0x80 | strlen($bytes)) & 0xff) . $bytes;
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
     * Cierra la sesión en el aplicativo y notifica al SSO si type=global.
     * Body: { "type": "local" | "global" }
     */
    public function logout(Request $request, SsoClientLogoutService $logoutService): RedirectResponse
    {
        abort_if(config('sso.mode') !== 'remote', 404);

        return $logoutService->logout($request, 'local');
    }

    /**
     * GET /auth/sso/logged-out
     *
     * Vista neutra de sesión cerrada para evitar el bucle de auto-login en logout local
     * o expulsión remota.
     */
    public function loggedOut(): View
    {
        abort_if(config('sso.mode') !== 'remote', 404);

        return view('sso.logged-out');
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