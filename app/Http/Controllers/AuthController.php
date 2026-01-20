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
    public function showLogin(): View
    {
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
        // Leer configuración (con valores por defecto si no existen)
        $maxIntentos = (int) ConfiguracionSistema::getValor('login_max_attempts', 5);
        $minutosBloqueo = (int) ConfiguracionSistema::getValor('login_decay_minutes', 3);
        $segundosBloqueo = $minutosBloqueo * 60;

        // 1. Validar los datos
        $request->validate([
            'login' => 'required',
            'password' => 'required',
        ]);

        $throttleKey = Str::lower((string) $request->input('login')) . '|' . $request->ip();

        // 1.6 VERIFICAR SI YA ESTÁ BLOQUEADO
        if (RateLimiter::tooManyAttempts($throttleKey, $maxIntentos)) {
            $this->bloquearUsuarioEnBD((string) $request->input('login'));

            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'login' => 'Demasiados intentos. Tu cuenta ha sido bloqueada temporalmente por '.$seconds.' segundos.',
            ]);
        }

        $loginType = filter_var($request->input('login'), FILTER_VALIDATE_EMAIL) ? 'correo' : 'usuario';

        $credentials = [
            $loginType => $request->input('login'),
            'password' => $request->input('password'),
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
                    // C. WEBSOCKET KILL SWITCH (NUEVO)
                    // Esto envía la señal "Recárgate" a todos los dispositivos del usuario.
                    // El dispositivo viejo se recargará, el middleware verá open=0 y lo sacará.
                    // El dispositivo nuevo (este que está entrando) aún no tiene el listener cargado o
                    // si lo tuviera, al recargar vería open=1 y seguiría dentro.
                    UserSessionTerminated::dispatch($user->id);

                $huboSesionCerrada = true;
            }

            RateLimiter::clear($throttleKey);
            $this->activarUsuarioEnBD($user);

            $request->session()->regenerate();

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
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}