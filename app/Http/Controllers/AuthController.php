<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Catalogo;
use App\Models\Usuario;
use App\Models\ConfiguracionSistema;
use App\Jobs\ProcessAuditLog;
use App\Models\Login as LoginModel;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Redis;
use App\Events\ActiveSessionsChanged;


class AuthController extends Controller
{
    // Mostrar la vista de login
    public function showLogin()
    {
        return view('pages.signin.index', ['pageTitle' => 'Acceso al sistema']);
    }

    // Procesar el login
    public function login(Request $request)
    {
        // Leer configuración (con valores por defecto si no existen)
        $maxIntentos = ConfiguracionSistema::getValor('login_max_attempts', 5);
        $minutosBloqueo = ConfiguracionSistema::getValor('login_decay_minutes', 3);
        $segundosBloqueo = $minutosBloqueo * 60;

        // 1. Validar los datos
        $request->validate([
            'login' => 'required', // Puede ser usuario o correo
            'password' => 'required',
        ]);

        // 1.5 Identificar al usuario para el RateLimiter (usamos IP + Login como llave única)
        // Esto evita que bloqueen a "admin" desde otra IP.
        $throttleKey = Str::lower($request->input('login')) . '|' . $request->ip();

        // 1.6 VERIFICAR SI YA ESTÁ BLOQUEADO POR INTENTOS
        if (RateLimiter::tooManyAttempts($throttleKey, $maxIntentos)) {
            
            // Acción adicional: Marcar en BD como bloqueado temporalmente (Feedback Visual)
            $this->bloquearUsuarioEnBD($request->input('login'));

            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'login' => 'Demasiados intentos. Tu cuenta ha sido bloqueada temporalmente por ' . $seconds . ' segundos.',
            ]);
        }


        // 2. Determinar si es correo o nombre de usuario
        $loginType = filter_var($request->input('login'), FILTER_VALIDATE_EMAIL) ? 'correo' : 'usuario';

        // 3. Credenciales
        $credentials = [
            $loginType => $request->input('login'),
            'password' => $request->input('password')
        ];

        // 3. INTENTAR LOGIN
        if (Auth::attempt($credentials, $request->has('remember'))) {
            
            // --- DEFINIR LA VARIABLE $user AQUÍ ---
            $user = Auth::user(); 

            // A. Validar que el usuario no esté SUSPENDIDO
            // Asegúrate de importar App\Models\Catalogo arriba
            $estatusSuspendido = Catalogo::where('catalogo', 'USR_SUSPENDIDO')->first();

            if ($estatusSuspendido && $user->cat_status == $estatusSuspendido->id) {
                Auth::logout();
                return back()->withErrors(['login' => 'Su cuenta ha sido suspendida por el administrador.']);
            }


            // ---------------------------------------------------------
            // NUEVO: POLÍTICA DE SESIÓN ÚNICA (Matar sesiones anteriores)
            // ---------------------------------------------------------
            
            // 1. Buscamos sesiones abiertas de este usuario
            $sesionesAnteriores = LoginModel::where('usuario_id', $user->id)
                                            ->where('open', true)
                                            ->get();
            
            $huboSesionCerrada = false;

            if ($sesionesAnteriores->count() > 0) {
                foreach ($sesionesAnteriores as $sesion) {
                    // A. Cerrar en Base de Datos
                    $sesion->update(['open' => false]);

                    // B. Intentar destruir en Redis (Limpieza profunda)
                    try {
                        Session::getHandler()->destroy($sesion->session_id);
                        // Por si acaso usamos el borrado directo también
                        Redis::del('laravel_database_' . $sesion->session_id); 
                    } catch (\Exception $e) {
                        // Ignoramos errores de Redis, el Middleware CheckActiveSession es la barrera final
                    }
                }
                $huboSesionCerrada = true;
            }
            // ---------------------------------------------------------


            // B. Éxito: Limpiar contador y asegurar estatus ACTIVO
            RateLimiter::clear($throttleKey);
            $this->activarUsuarioEnBD($user); // Aquí se usa $user, por eso fallaba

            // C. Regenerar Sesión (Seguridad)
            $request->session()->regenerate();

            // D. Guardar la Sesión Activa en BD (Espejo)
            // Usamos $user->id ahora que la variable existe
            LoginModel::updateOrCreate(
                ['session_id' => session()->getId()],
                [
                    'usuario_id' => $user->id,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'last_activity' => now(),
                    'open' => true
                ]
            );

            // DISPARAR EVENTO
            ActiveSessionsChanged::dispatch('login', "Nuevo acceso: {$user->usuario}");

            // Redirección
            $redirect = redirect()->intended('administracion');
            
            // Si cerramos una sesión anterior, le avisamos al usuario
            if ($huboSesionCerrada) {
                return $redirect->with('warning', 'Se detectó una sesión abierta en otro dispositivo y ha sido cerrada automáticamente.');
            }

            return $redirect;
        }

        // 4. FALLO: Incrementar contador
        RateLimiter::hit($throttleKey, $segundosBloqueo); // segundos de castigo

        // 6. Si falla, regresar con error
        return back()->withErrors([
            'login' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('login');
    }

    // --- MÉTODOS AUXILIARES PRIVADOS ---

    private function bloquearUsuarioEnBD($loginInput)
    {
        // 1. Buscar al usuario
        $user = Usuario::where('correo', $loginInput)->orWhere('usuario', $loginInput)->first();
        
        if ($user) {
            // 2. DEFINIR LAS VARIABLES DE CATÁLOGO (Esto es lo que faltaba o estaba fuera de lugar)
            $catBloqueo = Catalogo::where('catalogo', 'USR_BLOQUEO_TEMP')->first();
            $catSuspendido = Catalogo::where('catalogo', 'USR_SUSPENDIDO')->first();

            // 3. Validar: 
            // - Que existan los catálogos en la BD ($catBloqueo && $catSuspendido)
            // - Que el usuario no esté suspendido definitivamente
            if ($catBloqueo && $catSuspendido && $user->cat_status != $catSuspendido->id) {
                
                // 4. Aplicar bloqueo en MySQL
                $user->cat_status = $catBloqueo->id;
                $user->save();

                // 5. Enviar Auditoría a MongoDB
                ProcessAuditLog::dispatch([
                    'usuario_id'     => $user->id,
                    'usuario_nombre' => $user->usuario,
                    'permiso'        => 'sistema_bloqueo_usuario',
                    'url'            => 'sistema_interno',
                    'metodo'         => 'AUTO',
                    'ip'             => request()->ip(),
                    'user_agent'     => request()->userAgent(),
                    'status'         => 429, // Too Many Requests
                    'payload'        => ['motivo' => 'Exceso de intentos fallidos (RateLimiter)'],
                    'created_at'     => now(),
                ]);
            }
        }
    }

    private function activarUsuarioEnBD($user)
    {
        // 1. Buscamos el catálogo ACTIVO
        $catActivo = Catalogo::where('catalogo', 'USR_ACTIVO')->first();
        
        // 2. Si existe el catálogo y el usuario no tiene ese ID
        if ($catActivo && $user->cat_status != $catActivo->id) {
            
            // 3. ASIGNAMOS EL ID
            $user->cat_status = $catActivo->id;
            $user->save();
        }
    }


    // Cerrar sesión
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}