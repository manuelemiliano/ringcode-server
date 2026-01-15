<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Events\Dispatcher;
use App\Models\Login as LoginModel;
use App\Models\LoginLog;
use App\Models\Usuario;
use App\Events\ActiveSessionsChanged;

class LoginEventSubscriber
{
    /**
     * Login Exitoso
     */
    public function handleUserLogin(Login $event) {
        LoginLog::create([
            'usuario_id'    => $event->user->id,
            // CORRECCIÓN: Usamos request('login') para guardar lo que escribió (user o email)
            // Si por alguna razón es login social o API, usamos el correo como fallback
            'usuario_input' => request()->input('login', $event->user->correo), 
            'ip_address'    => request()->ip(),
            'user_agent'    => request()->userAgent(),
            'exitoso'       => true,
            'mensaje_error' => 'Login Exitoso'
        ]);

        // (Aquí va tu lógica comentada o movida de LoginModel si la quitaste, o déjala vacía si la moviste al controlador)
    }

    /**
     * Logout
     */
    public function handleUserLogout(Logout $event) {
        if ($event->user) {
            LoginModel::where('session_id', session()->getId())
                      ->update(['open' => false]);
        }

            // DISPARAR EVENTO Websocket
            // Nota: Usamos optional() por si el user viene nulo en casos raros
            $name = optional($event->user)->usuario ?? 'Un usuario';
            ActiveSessionsChanged::dispatch('logout', "Salida: {$name}");
    }

    /**
     * Login Fallido
     */
    public function handleFailedLogin(Failed $event) {
        // CORRECCIÓN: Obtenemos el input directo del request
        $input = request()->input('login') ?? 'Desconocido';
        
        // Intentamos buscar al usuario (Soft match) para llenar el ID si existe
        $usuario = Usuario::withTrashed()
                    ->where('correo', $input)
                    ->orWhere('usuario', $input)
                    ->first();

        LoginLog::create([
            'usuario_id'    => $usuario ? $usuario->id : null,
            'usuario_input' => $input, // Guardamos exactamente lo que escribió
            'ip_address'    => request()->ip(),
            'user_agent'    => request()->userAgent(),
            'exitoso'       => false,
            'mensaje_error' => 'Credenciales inválidas'
        ]);
    }

    /**
     * Registra los eventos.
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