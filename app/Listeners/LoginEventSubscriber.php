<?php

namespace App\Listeners;

use App\Events\ActiveSessionsChanged;
use App\Models\Login as LoginModel;
use App\Models\LoginLog;
use App\Models\Usuario;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

class LoginEventSubscriber
{
    /**
     * Login Exitoso
     */
    public function handleUserLogin(Login $event): void
    {
        /** @var \App\Models\Usuario $user */
        $user = $event->user;

        LoginLog::create([
            'usuario_id' => $user->id,
            'usuario_input' => request()->input('login', $user->correo),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'exitoso' => true,
            'mensaje_error' => 'Login Exitoso',
        ]);
    }

    /**
     * Logout
     */
    public function handleUserLogout(Logout $event): void
    {
        $user = $event->user;

        if ($user instanceof \App\Models\Usuario) {
            LoginModel::where('session_id', session()->getId())
                ->update(['open' => false]);
            
            $name = $user->usuario;
        } else {
            $name = 'Un usuario';
        }

        // DISPARAR EVENTO Websocket
        ActiveSessionsChanged::dispatch('logout', "Salida: {$name}");
    }

    /**
     * Login Fallido
     */
    public function handleFailedLogin(Failed $event): void
    {
        // CORRECCIÓN NIVEL 9:
        // request()->input() devuelve mixed. Si envían un array, (string) explota.
        // Validamos que sea string, si no, usamos 'Desconocido'.
        $rawInput = request()->input('login');
        $input = is_string($rawInput) ? $rawInput : 'Desconocido';

        /** @var \App\Models\Usuario|null $usuario */
        $usuario = Usuario::withTrashed()
            ->where('correo', $input)
            ->orWhere('usuario', $input)
            ->first();

        LoginLog::create([
            'usuario_id' => $usuario ? $usuario->id : null,
            'usuario_input' => $input,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'exitoso' => false,
            'mensaje_error' => 'Credenciales inválidas',
        ]);
    }

    /**
     * Registra los eventos.
     *
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleUserLogin',
            Logout::class => 'handleUserLogout',
            Failed::class => 'handleFailedLogin',
        ];
    }
}