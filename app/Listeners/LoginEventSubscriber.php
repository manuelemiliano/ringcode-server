<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Events\Dispatcher;
use App\Models\Login as LoginModel;
use App\Models\LoginLog;
use App\Models\Usuario;

class LoginEventSubscriber
{
    /**
     * Se ejecuta cuando el usuario hace Login exitoso.
     */
    public function handleUserLogin(Login $event) {
        // 1. Registrar en el Log Histórico (Esto se queda igual)
        LoginLog::create([
            'usuario_id' => $event->user->id,
            'usuario_input' => $event->user->correo, // Ojo: Asegúrate que $event->user tenga cargado este dato
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'exitoso' => true,
            'mensaje_error' => 'Login Exitoso'
        ]);

        // 2. Crear O ACTUALIZAR registro de Sesión Activa (Espejo)
        // CAMBIO AQUÍ: Usamos updateOrCreate para evitar el error de duplicado
        /*
        LoginModel::updateOrCreate(
            ['session_id' => session()->getId()], // Condición de búsqueda (El ID único)
            [
                'usuario_id' => $event->user->id,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'last_activity' => now(),
                'open' => true
            ]
        );
        */
    }

    /**
     * Se ejecuta cuando el usuario hace Logout.
     */
    public function handleUserLogout(Logout $event) {
        if ($event->user) {
            // Marcamos la sesión como cerrada en SQL
            LoginModel::where('session_id', session()->getId())
                      ->update(['open' => false]);
        }
    }

    /**
     * Se ejecuta cuando fallan las credenciales.
     */
    public function handleFailedLogin(Failed $event) {
        // Intentamos buscar el usuario si existe
        $usuario = null;
        if (isset($event->credentials['login'])) {
            // Lógica simple para intentar hallar el ID (opcional)
             $usuario = Usuario::where('correo', $event->credentials['login'])
                        ->orWhere('usuario', $event->credentials['login'])->first();
        }

        LoginLog::create([
            'usuario_id' => $usuario ? $usuario->id : null,
            'usuario_input' => $event->credentials['login'] ?? 'Desconocido',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'exitoso' => false,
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