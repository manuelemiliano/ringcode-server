<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Events\ActiveSessionsChanged;
use App\Events\UserSessionTerminated;
use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ExpiredPasswordController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\LegalAcceptanceController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ResetPasswordController;
use App\Http\Controllers\System\LockScreenController;
use App\Jobs\ProcessAuditLog;
use App\Mail\ResetPasswordMail;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\Login;
use App\Models\LostPassword;
use App\Models\Role;
use App\Models\SsoSession;
use App\Models\Usuario;
use App\Services\AdminDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        RateLimiter::clear('test@ejemplo.com|127.0.0.1');
        config()->set('sso.mode', 'local');
    }

    #[Test]
    public function auth_controller_show_login_login_local_bloqueo_y_logout_local_y_sso(): void
    {
        Event::fake([ActiveSessionsChanged::class, UserSessionTerminated::class]);
        Queue::fake();

        $controller = new AuthController();

        // showLogin en modo local vs remote
        $viewLocal = $controller->showLogin();
        $this->assertSame('pages.signin.index', $viewLocal->name());

        config()->set('sso.mode', 'remote');
        $redirRemote = $controller->showLogin();
        $this->assertSame(route('sso.client.login'), $redirRemote->getTargetUrl());

        config()->set('sso.mode', 'local');
        $suspendido = Catalogo::create(['catalogo' => 'USR_SUSPENDIDO', 'etiqueta' => 'Suspendido', 'activo' => 'true', 'orden' => 2]);
        Catalogo::firstOrCreate(['catalogo' => 'USR_ACTIVO'], ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);

        // 1. Usuario suspendido bloqueado en login
        $suspendedUser = Usuario::factory()->create([
            'correo' => 'suspendido@ejemplo.com',
            'password' => Hash::make('Password#2026'),
            'cat_status' => $suspendido->id,
        ]);

        $reqSusp = Request::create('/login', 'POST', [
            'login' => 'suspendido@ejemplo.com',
            'password' => 'Password#2026',
        ]);
        $reqSusp->setLaravelSession(app('session.store'));
        $resSusp = $controller->login($reqSusp);
        $this->assertFalse(Auth::check());
        $this->assertSame(302, $resSusp->getStatusCode());

        // 2. Login exitoso cerrando sesión anterior
        $activeUser = Usuario::factory()->create([
            'correo' => 'activo@ejemplo.com',
            'password' => Hash::make('Password#2026'),
            'must_change_password' => false,
        ]);
        $oldLogin = Login::create([
            'usuario_id' => $activeUser->id,
            'session_id' => 'old-sess-1',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Old',
            'last_activity' => now(),
            'open' => true,
        ]);

        Redis::shouldReceive('del')->once()->with('laravel_database_old-sess-1')->andReturn(1);

        $reqOk = Request::create('/login', 'POST', [
            'login' => 'activo@ejemplo.com',
            'password' => 'Password#2026',
        ]);
        $reqOk->setLaravelSession(app('session.store'));
        $resOk = $controller->login($reqOk);

        $this->assertTrue(Auth::check());
        $this->assertFalse($oldLogin->fresh()->open);
        $this->assertStringContainsString('administracion', (string) $resOk->getTargetUrl());
        Event::assertDispatched(UserSessionTerminated::class);
        Event::assertDispatched(ActiveSessionsChanged::class);

        // 3. Logout en modo local
        $reqLogout = Request::create('/logout', 'POST');
        $reqLogout->setLaravelSession(app('session.store'));
        $resLogout = $controller->logout($reqLogout);
        $this->assertFalse(Auth::check());
        $this->assertStringEndsWith('/login', (string) $resLogout->getTargetUrl());

        // 4. Logout en modo remote SSO
        config()->set('sso.mode', 'remote');
        config()->set('sso.base_url', 'https://sso.ejemplo.local');
        Http::fake(['https://sso.ejemplo.local/sso/logout' => Http::response(['ok' => true], 200)]);

        $ssoSession = SsoSession::create([
            'jti' => 'jti-logout-1',
            'access_token' => 'tok-sso',
            'usuario_id' => $activeUser->id,
            'usuario_sub' => 'sub-logout',
            'activa' => true,
        ]);

        $reqSsoLogout = Request::create('/logout', 'POST');
        $reqSsoLogout->setLaravelSession(app('session.store'));
        $reqSsoLogout->session()->put('sso_access_token', 'tok-sso');
        $reqSsoLogout->session()->put('sso_session_id', $ssoSession->id);

        $resSsoLogout = $controller->logout($reqSsoLogout);
        $this->assertFalse($ssoSession->fresh()->activa);
        $this->assertStringStartsWith('https://sso.ejemplo.local/sso/signout', (string) $resSsoLogout->getTargetUrl());
    }

    #[Test]
    public function auth_controller_bloquea_por_rate_limit_y_despacha_auditoria(): void
    {
        Queue::fake();
        Catalogo::create(['catalogo' => 'USR_BLOQUEO_TEMP', 'etiqueta' => 'Bloqueado', 'activo' => 'true', 'orden' => 3]);
        Catalogo::create(['catalogo' => 'USR_SUSPENDIDO', 'etiqueta' => 'Suspendido', 'activo' => 'true', 'orden' => 4]);
        ConfiguracionSistema::create(['clave' => 'login_max_attempts', 'valor' => '1', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'login_decay_minutes', 'valor' => '3', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $user = Usuario::factory()->create([
            'correo' => 'brute@ejemplo.com',
            'password' => Hash::make('Correcta#2026'),
        ]);

        $controller = new AuthController();
        $req1 = Request::create('/login', 'POST', ['login' => 'brute@ejemplo.com', 'password' => 'Mala1234']);
        $req1->setLaravelSession(app('session.store'));
        $controller->login($req1);

        $req2 = Request::create('/login', 'POST', ['login' => 'brute@ejemplo.com', 'password' => 'Mala1234']);
        $req2->setLaravelSession(app('session.store'));
        $resBlocked = $controller->login($req2);

        $this->assertSame(302, $resBlocked->getStatusCode());
        Queue::assertPushed(ProcessAuditLog::class, static fn (ProcessAuditLog $j): bool => ($j->data['permiso'] ?? null) === 'sistema_bloqueo_usuario');
    }

    #[Test]
    public function confirm_expired_y_force_password_controllers_validan_y_actualizan(): void
    {
        $user = Usuario::factory()->create([
            'password' => Hash::make('Actual#2026!'),
            'must_change_password' => true,
        ]);
        Auth::login($user);

        // ConfirmPasswordController
        $confirmCtrl = new ConfirmPasswordController();
        $this->assertSame('auth.confirm-password', $confirmCtrl->show()->name());

        $reqOk = Request::create('/confirm-password', 'POST', ['password' => 'Actual#2026!']);
        $reqOk->setUserResolver(static fn () => $user);
        $reqOk->setLaravelSession(app('session.store'));
        $this->assertSame(302, $confirmCtrl->store($reqOk)->getStatusCode());

        $reqBad = Request::create('/confirm-password', 'POST', ['password' => 'Incorrecta']);
        $reqBad->setUserResolver(static fn () => $user);
        $reqBad->setLaravelSession(app('session.store'));
        try {
            $confirmCtrl->store($reqBad);
            $this->fail('Debió lanzar ValidationException');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // ForcePasswordChangeController
        $forceCtrl = new ForcePasswordChangeController();
        $this->assertSame('auth.force-password-change', $forceCtrl->show()->name());

        $reqForce = Request::create('/password/force', 'POST', [
            'current_password' => 'Actual#2026!',
            'password' => 'NuevaFuerte#2026!',
            'password_confirmation' => 'NuevaFuerte#2026!',
        ]);
        $reqForce->setLaravelSession(app('session.store'));
        $resForce = $forceCtrl->update($reqForce);
        $this->assertSame(route('administracion.index'), $resForce->getTargetUrl());
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertSame(route('administracion.index'), $forceCtrl->show()->getTargetUrl());

        // ExpiredPasswordController
        $expiredCtrl = new ExpiredPasswordController();
        $this->assertSame('auth.password-expired', $expiredCtrl->show()->name());

        $reqExp = Request::create('/password/expired', 'POST', [
            'current_password' => 'NuevaFuerte#2026!',
            'password' => 'OtraFuerte#2026!',
            'password_confirmation' => 'OtraFuerte#2026!',
        ]);
        $reqExp->setLaravelSession(app('session.store'));
        $resExp = $expiredCtrl->update($reqExp);
        $this->assertSame(route('administracion.index'), $resExp->getTargetUrl());
        $this->assertTrue(Hash::check('OtraFuerte#2026!', $user->fresh()->password));
    }

    #[Test]
    public function forgot_y_reset_password_controllers_crean_token_envian_correo_y_restablecen(): void
    {
        Mail::fake();
        $pendiente = Catalogo::create(['catalogo' => 'LP_PENDIENTE', 'etiqueta' => 'Pendiente', 'activo' => 'true', 'orden' => 1]);
        $usado = Catalogo::create(['catalogo' => 'LP_USADO', 'etiqueta' => 'Usado', 'activo' => 'true', 'orden' => 2]);

        $user = Usuario::factory()->create(['correo' => 'recupera@ejemplo.com']);

        $forgotCtrl = new ForgotPasswordController();
        $this->assertSame('auth.forgot-password', $forgotCtrl->showLinkRequestForm()->name());

        // Correo inexistente regresa con error
        $resMissing = $forgotCtrl->sendResetLinkEmail(Request::create('/forgot', 'POST', ['email' => 'nadie@ejemplo.com']));
        $this->assertSame(302, $resMissing->getStatusCode());
        Mail::assertNothingSent();

        // Correo válido crea LostPassword y envía ResetPasswordMail
        $forgotCtrl->sendResetLinkEmail(Request::create('/forgot', 'POST', ['email' => 'recupera@ejemplo.com']));
        $tokenRow = LostPassword::where('usuario_id', $user->id)->firstOrFail();
        $this->assertSame($pendiente->id, $tokenRow->cat_status);
        Mail::assertSent(ResetPasswordMail::class);

        // ResetPasswordController
        $resetCtrl = new ResetPasswordController();
        $this->assertSame('auth.reset-password', $resetCtrl->showResetForm($tokenRow->token)->name());

        $resReset = $resetCtrl->reset(Request::create('/reset', 'POST', [
            'token' => $tokenRow->token,
            'password' => 'NuevaClave#2026',
            'password_confirmation' => 'NuevaClave#2026',
        ]));
        $this->assertSame(route('login'), $resReset->getTargetUrl());
        $this->assertTrue(Hash::check('NuevaClave#2026', $user->fresh()->password));
        $this->assertSame($usado->id, $tokenRow->fresh()->cat_status);

        // Token ya usado es rechazado
        $resReused = $resetCtrl->reset(Request::create('/reset', 'POST', [
            'token' => $tokenRow->token,
            'password' => 'OtraClave#2026',
            'password_confirmation' => 'OtraClave#2026',
        ]));
        $this->assertNotSame(route('login'), $resReused->getTargetUrl());
    }

    #[Test]
    public function two_factor_controller_gestiona_setup_activacion_verificacion_recovery_y_desactivacion(): void
    {
        $user = Usuario::factory()->create();
        Auth::login($user);

        $ctrl = new TwoFactorController();

        // Setup genera secret y QR
        $setupView = $ctrl->showSetup();
        $this->assertSame('auth.2fa.setup', $setupView->name());
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotEmpty($secret);

        // Código TOTP real para probar enable() y verify()
        $google2fa = new Google2FA();
        $validCode = $google2fa->getCurrentOtp((string) $secret);
        $digits = str_split($validCode);

        $payloadDigits = [
            'code_0' => $digits[0],
            'code_1' => $digits[1],
            'code_2' => $digits[2],
            'code_3' => $digits[3],
            'code_4' => $digits[4],
            'code_5' => $digits[5],
        ];

        $enableReq = Request::create('/2fa/enable', 'POST', $payloadDigits);
        $enableReq->setLaravelSession(app('session.store'));
        $resEnable = $ctrl->enable($enableReq);
        $this->assertSame(route('2fa.show_codes'), $resEnable->getTargetUrl());
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $codes = $user->fresh()->two_factor_recovery_codes;
        $this->assertIsArray($codes);
        $this->assertNotEmpty($codes);

        // showChallenge y verify
        $this->assertSame('auth.2fa.challenge', $ctrl->showChallenge()->name());
        session()->forget('2fa_verified');
        $verifyReq = Request::create('/2fa/verify', 'POST', $payloadDigits);
        $verifyReq->setLaravelSession(app('session.store'));
        $resVerify = $ctrl->verify($verifyReq);
        $this->assertTrue((bool) session('2fa_verified'));
        $this->assertSame(302, $resVerify->getStatusCode());

        // loginWithRecovery consume el código usado
        $this->assertSame('auth.2fa.recovery-login', $ctrl->showRecoveryForm()->name());
        $firstCode = $codes[0];
        $recReq = Request::create('/2fa/recovery', 'POST', ['recovery_code' => $firstCode]);
        $recReq->setLaravelSession(app('session.store'));
        $resRec = $ctrl->loginWithRecovery($recReq);
        $this->assertSame(302, $resRec->getStatusCode());
        $this->assertNotContains($firstCode, $user->fresh()->two_factor_recovery_codes);

        // regenerateCodes, reconfigure y disable
        $this->assertSame(route('2fa.show_codes'), $ctrl->regenerateCodes()->getTargetUrl());
        $this->assertSame(route('2fa.setup'), $ctrl->reconfigure()->getTargetUrl());
        $ctrl->disable();
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    #[Test]
    public function lock_screen_legal_acceptance_public_y_administracion_controllers_funcionan(): void
    {
        $user = Usuario::factory()->create(['password' => Hash::make('ClaveLock#1')]);
        Auth::login($user);

        // LockScreenController
        $lockCtrl = new LockScreenController();
        session()->forget('is_locked');
        $this->assertSame(route('administracion.index'), $lockCtrl->show()->getTargetUrl());

        $lockRes = $lockCtrl->lock(Request::create('/lock', 'POST', ['current_url' => '/admin/users']));
        $this->assertSame(200, $lockRes->getStatusCode());
        $this->assertTrue((bool) session('is_locked'));
        $this->assertSame('auth.lock-screen', $lockCtrl->show()->name());

        $resUnlockOk = $lockCtrl->unlock(Request::create('/unlock', 'POST', ['password' => 'ClaveLock#1']));
        $this->assertFalse((bool) session('is_locked'));
        $this->assertStringEndsWith('/admin/users', (string) $resUnlockOk->getTargetUrl());
        $this->assertGreaterThanOrEqual(time() - 2, (int) session(\App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY));

        // keepAlive renueva actividad si está vigente y rechaza con 423 si expiró inactividad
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

        session([
            'is_locked' => false,
            \App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 20,
        ]);
        $resAlive = $lockCtrl->keepAlive(Request::create('/api/system/keep-alive', 'POST', ['current_url' => '/admin/users']));
        $this->assertSame(200, $resAlive->getStatusCode());
        $this->assertFalse((bool) session('is_locked'));

        session([
            'is_locked' => false,
            \App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 120,
        ]);
        $resExpired = $lockCtrl->keepAlive(Request::create('/api/system/keep-alive', 'POST', ['current_url' => '/admin/users']));
        $this->assertSame(423, $resExpired->getStatusCode());
        $this->assertTrue((bool) session('is_locked'));

        // show() también fuerza bloqueo si la sesión ya expiró en servidor aunque is_locked sea false
        session([
            'is_locked' => false,
            \App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time() - 120,
        ]);
        $this->assertSame('auth.lock-screen', $lockCtrl->show()->name());
        $this->assertTrue((bool) session('is_locked'));
        session(['is_locked' => false]);
        session()->forget(\App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY);

        // LegalAcceptanceController
        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_L', 'etiqueta' => 'Legal', 'activo' => 'true', 'orden' => 1]);
        $pub = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 2]);
        $role = Role::create(['name' => 'General']);
        $user->roles()->attach($role);

        $doc = Documento::create(['nombre' => 'Aviso', 'slug' => 'aviso', 'cat_tipo_documento' => $tipo->id, 'obligatorio' => true]);
        $doc->roles()->attach($role);
        $ver = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => '# Aviso',
            'cat_status' => $pub->id,
            'fecha_publicacion' => now(),
        ]);

        $legalCtrl = new LegalAcceptanceController();
        $this->assertSame('auth.legal-acceptance', $legalCtrl->show()->name());

        $resAccept = $legalCtrl->accept(Request::create('/legal/accept', 'POST'), $doc->id);
        $this->assertSame(route('administracion.index'), $resAccept->getTargetUrl());
        $this->assertDatabaseHas('documento_aceptaciones', [
            'usuario_id' => $user->id,
            'documento_version_id' => $ver->id,
        ]);
        $this->assertSame(route('administracion.index'), $legalCtrl->show()->getTargetUrl());

        // PublicController y AdministracionController
        $this->assertSame('pages.public.index', (new PublicController())->index()->name());

        $dashMock = Mockery::mock(AdminDashboardService::class);
        $dashMock->shouldReceive('getDashboardData')->once()->with($user)->andReturn(['kpis' => []]);
        $adminView = (new AdministracionController($dashMock))->index();
        $this->assertSame('pages.administracion.index', $adminView->name());
    }
}
