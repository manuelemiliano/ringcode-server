<?php

namespace App\Http\Controllers;

use App\Events\ActiveSessionsChanged;
use App\Jobs\ProcessAuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Login as LoginModel;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Events\UserSessionTerminated;

class AuthController extends Controller
{
    /**
     * Mostrar la vista de login.
     *
     * @return View
     */
    public function showLogin(): View|RedirectResponse
    {
        if (config('sso.mode') === 'remote') {
            return redirect()->route('sso.client.login');
        }
    
        return view('pages.signin.index', ['pageTitle' => 'Acceso al sistema']);
    }

    /**
     * Procesar el login.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function login(Request $request): RedirectResponse
    {
        // 1. Validar los datos (Esto detiene inputs vacíos, pero no ataques de tipo array)
        $request->validate([
            'login' => 'required',
            'password' => 'required',
        ]);

        // --- CORRECCIÓN NIVEL 9: CONFIGURACIÓN SEGURA ---
        // getValor devuelve mixed. Validamos numérico antes de castear.
        $valMax = ConfiguracionSistema::getValor('login_max_attempts', 5);
        $maxIntentos = is_numeric($valMax) ? (int) $valMax : 5;

        $valMin = ConfiguracionSistema::getValor('login_decay_minutes', 3);
        $minutosBloqueo = is_numeric($valMin) ? (int) $valMin : 3;
        
        $segundosBloqueo = $minutosBloqueo * 60;

        // --- CORRECCIÓN NIVEL 9: INPUT SEGURO ---
        // input() devuelve mixed. Validamos string antes de usar.
        $rawLogin = $request->input('login');
        // Si mandan un array (ataque), lo convertimos en string vacío.
        $loginInput = is_string($rawLogin) ? $rawLogin : '';
        
        // Ahora usamos $loginInput (que es string puro) en lugar de llamar al request
        $throttleKey = Str::lower($loginInput) . '|' . $request->ip();

        // 1.6 VERIFICAR SI YA ESTÁ BLOQUEADO
        if (RateLimiter::tooManyAttempts($throttleKey, $maxIntentos)) {
            // Aquí usamos la variable segura
            $this->bloquearUsuarioEnBD($loginInput);

            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'login' => 'Demasiados intentos. Tu cuenta ha sido bloqueada temporalmente por '.$seconds.' segundos.',
            ]);
        }

        // Usamos filter_var sobre la variable segura
        $loginType = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'correo' : 'usuario';

        $credentials = [
            $loginType => $loginInput,
            'password' => $request->input('password'), // Auth::attempt maneja el password mixed internamente bien
        ];

        // 3. INTENTAR LOGIN
        if (Auth::attempt($credentials, $request->has('remember'))) {

            /** @var Usuario $user */
            $user = Auth::user();

            // A. Validar que el usuario no esté SUSPENDIDO
            $estatusSuspendido = Catalogo::where('catalogo', 'USR_SUSPENDIDO')->first();

            if ($estatusSuspendido && $user->cat_status == $estatusSuspendido->id) {
                Auth::logout();
                return back()->withErrors(['login' => 'Su cuenta ha sido suspendida por el administrador.']);
            }

            // POLÍTICA DE SESIÓN ÚNICA
            $sesionesAnteriores = LoginModel::where('usuario_id', $user->id)
                ->where('open', true)
                ->get();

            $huboSesionCerrada = false;

            /** @var LoginModel $sesion */
            foreach ($sesionesAnteriores as $sesion) {
                $sesion->update(['open' => false]);
                try {
                    Session::getHandler()->destroy($sesion->session_id);
                    Redis::del('laravel_database_'.$sesion->session_id);
                } catch (\Exception $e) {
                    // Ignorado por diseño
                }
                // C. WEBSOCKET KILL SWITCH
                try {
                    UserSessionTerminated::dispatch($user->id);
                } catch (\Throwable $e) {
                    Log::warning('No se pudo emitir UserSessionTerminated por Reverb durante login.', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                $huboSesionCerrada = true;
            }

            RateLimiter::clear($throttleKey);
            $this->activarUsuarioEnBD($user);

            $request->session()->regenerate();
            $request->session()->put([
                'is_locked' => false,
                \App\Http\Middleware\CheckSessionLock::SESSION_LAST_ACTIVITY_KEY => time(),
            ]);

            LoginModel::updateOrCreate(
                ['session_id' => session()->getId()],
                [
                    'usuario_id' => $user->id,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'last_activity' => now(),
                    'open' => true,
                ]
            );

            ActiveSessionsChanged::dispatch('login', "Nuevo acceso: {$user->usuario}", $user->id);

            if ($user->must_change_password) {
                return redirect()->route('password.force.show')
                    ->with('warning', 'El administrador requiere que cambies tu contraseña por seguridad.');
            }

            /** @var RedirectResponse $redirect */
            $redirect = redirect()->intended('administracion');

            if ($huboSesionCerrada) {
                return $redirect->with('warning', 'Se detectó una sesión abierta en otro dispositivo y ha sido cerrada automáticamente.');
            }

            return $redirect;
        }

        RateLimiter::hit($throttleKey, $segundosBloqueo);

        return back()->withErrors([
            'login' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('login');
    }

    /**
     * Aplica bloqueo temporal en BD.
     *
     * @param string $loginInput
     * @return void
     */
    private function bloquearUsuarioEnBD(string $loginInput): void
    {
        $user = Usuario::where('correo', $loginInput)->orWhere('usuario', $loginInput)->first();

        if ($user) {
            $catBloqueo = Catalogo::where('catalogo', 'USR_BLOQUEO_TEMP')->first();
            $catSuspendido = Catalogo::where('catalogo', 'USR_SUSPENDIDO')->first();

            if ($catBloqueo && $catSuspendido && $user->cat_status != $catSuspendido->id) {
                $user->cat_status = $catBloqueo->id;
                $user->save();

                ProcessAuditLog::dispatch([
                    'usuario_id' => $user->id,
                    'usuario_nombre' => $user->usuario,
                    'permiso' => 'sistema_bloqueo_usuario',
                    'url' => 'sistema_interno',
                    'metodo' => 'AUTO',
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'status' => 429,
                    'payload' => ['motivo' => 'Exceso de intentos fallidos (RateLimiter)'],
                    'created_at' => now(),
                ]);
            }
        }
    }

    /**
     * Asegura que el usuario tenga estatus activo al entrar.
     *
     * @param Usuario $user
     * @return void
     */
    private function activarUsuarioEnBD(Usuario $user): void
    {
        $catActivo = Catalogo::where('catalogo', 'USR_ACTIVO')->first();

        if ($catActivo && $user->cat_status != $catActivo->id) {
            $user->cat_status = $catActivo->id;
            $user->save();
        }
    }

    /**
     * Cerrar sesión.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function logout(Request $request): RedirectResponse
    {
        if (config('sso.mode') === 'remote') {
            $rawType = $request->input('type', 'global');
            $logoutType = is_string($rawType) ? $rawType : 'global';
            $isLocalOnly = $logoutType === 'local' || $request->boolean('local_only');

            // Aseguramos que la URL base de config sea tratada como string
            $ssoBaseUrl = config('sso.base_url');
            $baseUrl = is_string($ssoBaseUrl) ? $ssoBaseUrl : '';

            // Solo notificamos logout global al SSO cuando el usuario cierra sesión manualmente.
            // Las expulsiones remotas (.session.terminated) cierran únicamente la sesión local.
            if (! $isLocalOnly) {
                // Aseguramos que el token sea string o null de forma estricta
                $rawToken = session('sso_access_token');
                $token = is_string($rawToken) ? $rawToken : null;

                if ($token && $baseUrl !== '') {
                    try {
                        $resp = \Illuminate\Support\Facades\Http::withToken($token)
                            ->timeout(5)
                            ->post($baseUrl . '/sso/logout', [
                                'type' => 'global',
                            ]);

                        \Log::info('SSO logout response', [
                            'status' => $resp->status(),
                            'body'   => $resp->body(),
                        ]);
                    } catch (\Throwable $e) {
                        \Log::error('SSO logout http error', [
                            'error' => $e->getMessage(),
                            'class' => get_class($e),
                        ]);
                    }
                }
            }

            $ssoSessionId = session('sso_session_id');
            if (is_int($ssoSessionId) || (is_string($ssoSessionId) && $ssoSessionId !== '')) {
                $rawReason = $request->input('reason');
                $reason = is_string($rawReason) && $rawReason !== ''
                    ? $rawReason
                    : ($isLocalOnly ? 'session_terminated' : 'logout_global');

                \App\Models\SsoSession::where('id', $ssoSessionId)
                    ->update([
                        'activa' => false,
                        'cerrada_razon' => $reason,
                        'cerrada_at' => now(),
                    ]);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($isLocalOnly) {
                return redirect()->route('login')->withErrors([
                    'login' => 'Su sesión ha sido cerrada remotamente por un administrador.',
                ]);
            }

            return $baseUrl !== ''
                ? redirect($baseUrl . '/sso/signout?redirect=' . urlencode(url('/')))
                : redirect()->route('login');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}