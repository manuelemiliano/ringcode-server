<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckForcedPasswordChange;
use App\Http\Middleware\CheckPasswordExpiration;
use App\Http\Middleware\CheckPendingDocuments;
use App\Http\Middleware\CheckSessionLock;
use App\Http\Middleware\CheckSystemMaintenance;
use App\Http\Middleware\CheckTwoFactor;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\DocumentoVersion;
use App\Models\Login;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SessionAndAuthMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('sso.mode', 'local');
    }

    private function requestWithRouteName(string $uri, ?string $routeName = null): Request
    {
        $request = Request::create($uri, 'GET');
        $request->setLaravelSession(app('session.store'));

        if ($routeName !== null) {
            $route = (new Route('GET', $uri, static fn () => 'ok'))->name($routeName);
            $route->bind($request);
            $request->setRouteResolver(static fn (): Route => $route);
        }

        return $request;
    }

    #[Test]
    public function check_active_session_permite_sesion_abierta_y_expulsa_si_fue_cerrada(): void
    {
        $middleware = new CheckActiveSession();
        $next = static fn (): Response => new Response('ok', 200);
        $user = Usuario::factory()->create();
        Auth::login($user);

        // Modo remote SSO valida sso_sessions activas
        config()->set('sso.mode', 'remote');
        $ssoSession = \App\Models\SsoSession::create([
            'jti' => 'jti-check-active-1',
            'access_token' => 'tok-active',
            'usuario_id' => $user->id,
            'usuario_sub' => $user->uuid ?? 'sub-check-1',
            'activa' => true,
            'token_expires_at' => now()->addHour(),
        ]);

        $remoteReq = $this->requestWithRouteName('/admin', 'administracion.index');
        $remoteReq->session()->put('sso_session_id', $ssoSession->id);
        $this->assertSame(200, $middleware->handle($remoteReq, $next)->getStatusCode());

        // Si sso_session pasa a activa=false, expulsa y redirige a login
        $ssoSession->update(['activa' => false]);
        $remoteBlocked = $middleware->handle($remoteReq, $next);
        $this->assertSame(302, $remoteBlocked->getStatusCode());
        $this->assertStringContainsString('/login', (string) $remoteBlocked->headers->get('Location'));
        $this->assertFalse(Auth::check());

        // Volvemos a autenticar para probar modo local
        Auth::login($user);

        // Modo local con sesión abierta en BD pasa
        config()->set('sso.mode', 'local');
        $req = $this->requestWithRouteName('/admin');
        $req->session()->start();

        $login = Login::create([
            'usuario_id' => $user->id,
            'session_id' => $req->session()->getId(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'last_activity' => now(),
            'open' => true,
        ]);

        $this->assertSame(200, $middleware->handle($req, $next)->getStatusCode());

        // Si se marca open=false, cierra sesión y redirige a login
        $login->update(['open' => false]);
        $res = $middleware->handle($req, $next);
        $this->assertSame(302, $res->getStatusCode());
        $this->assertStringContainsString('/login', (string) $res->headers->get('Location'));
        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function check_forced_password_change_redirige_cuando_es_obligatorio_y_respeta_excepciones(): void
    {
        $middleware = new CheckForcedPasswordChange();
        $next = static fn (): Response => new Response('ok', 200);

        $user = Usuario::factory()->create(['must_change_password' => true]);
        Auth::login($user);

        // Ruta normal -> redirige a password.force.show
        $resBlocked = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resBlocked->getStatusCode());
        $this->assertSame(route('password.force.show'), $resBlocked->headers->get('Location'));

        // Ruta exenta -> pasa
        $resAllowed = $middleware->handle($this->requestWithRouteName('/password/force', 'password.force.show'), $next);
        $this->assertSame(200, $resAllowed->getStatusCode());

        // Modo remote SSO -> omite
        config()->set('sso.mode', 'remote');
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());
    }

    #[Test]
    public function check_password_expiration_evalua_vigencia_y_exenciones(): void
    {
        $middleware = new CheckPasswordExpiration();
        $next = static fn (): Response => new Response('ok', 200);

        $user = Usuario::factory()->create(['password_changed_at' => now()->subDays(95)]);
        Auth::login($user);

        // Vigencia 0 (deshabilitada) -> pasa
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());

        // Vigencia 90 días -> expirada -> redirige
        ConfiguracionSistema::create(['clave' => 'security_password_lifetime', 'valor' => '90', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $resExpired = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resExpired->getStatusCode());
        $this->assertSame(route('password.expired'), $resExpired->headers->get('Location'));

        // Ruta exenta -> pasa
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/password/expired', 'password.expired'), $next)->getStatusCode());

        // Contraseña reciente -> pasa
        $user->update(['password_changed_at' => now()->subDays(10)]);
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());
    }

    #[Test]
    public function check_session_lock_redirige_cuando_esta_bloqueada_salvo_rutas_permitidas(): void
    {
        $middleware = new CheckSessionLock();
        $next = static fn (): Response => new Response('ok', 200);

        session(['is_locked' => false]);
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());

        session(['is_locked' => true]);
        $resLocked = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resLocked->getStatusCode());
        $this->assertSame(route('system.lock.show'), $resLocked->headers->get('Location'));

        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/lock', 'system.lock.show'), $next)->getStatusCode());
    }

    #[Test]
    public function check_session_lock_bloquea_en_servidor_cuando_expira_inactividad_en_html_y_json(): void
    {
        ConfiguracionSistema::create([
            'clave' => 'security_idle_timeout',
            'valor' => '1',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);
        ConfiguracionSistema::create([
            'clave' => 'security_idle_warning',
            'valor' => '30',
            'tipo_dato' => 'number',
            'categoria' => 'Seguridad',
        ]);
        Cache::flush();

        $middleware = new CheckSessionLock();
        $next = static fn (): Response => new Response('ok', 200);

        // 1. Actividad reciente (dentro de 90s) -> permite paso y actualiza marca
        session([
            'is_locked' => false,
            CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 30,
        ]);
        $resActive = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(200, $resActive->getStatusCode());
        $this->assertFalse((bool) session('is_locked'));
        $this->assertGreaterThanOrEqual(time() - 2, (int) session(CheckSessionLock::SESSION_LAST_ACTIVITY_KEY));

        // 2. Inactividad excedida (>= 90s) en petición HTML -> bloquea sesión y redirige a /bloqueo
        session([
            'is_locked' => false,
            CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 120,
        ]);
        $resExpiredHtml = $middleware->handle($this->requestWithRouteName('/admin/usuarios', 'admin.users.index'), $next);
        $this->assertSame(302, $resExpiredHtml->getStatusCode());
        $this->assertSame(route('system.lock.show'), $resExpiredHtml->headers->get('Location'));
        $this->assertTrue((bool) session('is_locked'));

        // 3. Inactividad excedida en petición JSON/AJAX -> responde 423 Locked con URL de bloqueo
        session([
            'is_locked' => false,
            CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 120,
        ]);
        $jsonReq = $this->requestWithRouteName('/admin/usuarios', 'admin.users.index');
        $jsonReq->headers->set('Accept', 'application/json');
        $resExpiredJson = $middleware->handle($jsonReq, $next);
        $this->assertSame(423, $resExpiredJson->getStatusCode());
        $this->assertTrue((bool) session('is_locked'));
        $payload = json_decode((string) $resExpiredJson->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertSame('locked', $payload['status'] ?? null);
        $this->assertSame(route('system.lock.show'), $payload['redirect'] ?? null);

        // 4. Sanitización de URL de redirección evita open redirect
        $this->assertSame('/admin/users', CheckSessionLock::sanitizeRedirectUrl('/admin/users'));
        $this->assertSame(route('administracion.index'), CheckSessionLock::sanitizeRedirectUrl('https://evil.example.com/phish'));
        $this->assertSame(route('administracion.index'), CheckSessionLock::sanitizeRedirectUrl('//evil.example.com/phish'));
    }

    #[Test]
    public function check_system_maintenance_retorna_503_salvo_super_admin_y_login(): void
    {
        $middleware = new CheckSystemMaintenance();
        $next = static fn (): Response => new Response('ok', 200);

        // Desactivado -> 200
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/home'), $next)->getStatusCode());

        // Activado
        ConfiguracionSistema::create(['clave' => 'system_maintenance_mode', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Sistema']);
        Cache::flush();

        // /login permitido
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/login'), $next)->getStatusCode());

        // Super Admin permitido
        $super = Usuario::factory()->create();
        $role = Role::create(['name' => 'Super Admin']);
        $super->roles()->attach($role);
        Auth::login($super);
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin'), $next)->getStatusCode());

        // Usuario normal -> abort(503)
        $normal = Usuario::factory()->create();
        Auth::login($normal);

        try {
            $middleware->handle($this->requestWithRouteName('/admin'), $next);
            $this->fail('Se esperaba HttpException 503');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
    }

    #[Test]
    public function check_two_factor_exige_challenge_o_setup_segun_configuracion(): void
    {
        $middleware = new CheckTwoFactor();
        $next = static fn (): Response => new Response('ok', 200);

        // Usuario con 2FA confirmado pero sin verificar en sesión -> 2fa.challenge
        $user2fa = Usuario::factory()->create(['two_factor_confirmed_at' => now()]);
        Auth::login($user2fa);
        session()->forget('2fa_verified');

        $resChallenge = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resChallenge->getStatusCode());
        $this->assertSame(route('2fa.challenge'), $resChallenge->headers->get('Location'));

        // Ruta exenta pasa
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/2fa/challenge', '2fa.challenge'), $next)->getStatusCode());

        // Verificado en sesión pasa
        session(['2fa_verified' => true]);
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());

        // Usuario sin 2FA con obligación global -> 2fa.setup
        ConfiguracionSistema::create(['clave' => 'security_2fa_required', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Seguridad']);
        Cache::flush();

        $userNo2fa = Usuario::factory()->create(['two_factor_confirmed_at' => null]);
        Auth::login($userNo2fa);
        session()->forget('2fa_verified');

        $resSetup = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resSetup->getStatusCode());
        $this->assertSame(route('2fa.setup'), $resSetup->headers->get('Location'));
    }

    #[Test]
    public function check_pending_documents_redirige_si_falta_aceptar_documento_obligatorio_y_permite_al_aceptar(): void
    {
        $middleware = new CheckPendingDocuments();
        $next = static fn (): Response => new Response('ok', 200);

        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_POL', 'etiqueta' => 'Política', 'activo' => 'true', 'orden' => 1]);
        $pub = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 2]);

        $role = Role::create(['name' => 'Empleado']);
        $user = Usuario::factory()->create();
        $user->roles()->attach($role);

        $doc = Documento::create([
            'nombre' => 'Política Seguridad',
            'slug' => 'politica-seguridad',
            'cat_tipo_documento' => $tipo->id,
            'obligatorio' => true,
        ]);
        $doc->roles()->attach($role);

        $version = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => 'Contenido',
            'cat_status' => $pub->id,
            'fecha_publicacion' => now(),
        ]);

        Auth::login($user);

        // Sin aceptar -> redirige a legal.show_pending
        $resPending = $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next);
        $this->assertSame(302, $resPending->getStatusCode());
        $this->assertSame(route('legal.show_pending'), $resPending->headers->get('Location'));

        // Ruta exenta pasa
        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/legal/pending', 'legal.show_pending'), $next)->getStatusCode());

        // Tras aceptar -> pasa
        DocumentoAceptacion::create([
            'usuario_id' => $user->id,
            'documento_version_id' => $version->id,
            'aceptado_en' => now(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertSame(200, $middleware->handle($this->requestWithRouteName('/admin', 'administracion.index'), $next)->getStatusCode());
    }
}
