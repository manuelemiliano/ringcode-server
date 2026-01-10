<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Login as LoginModel;

class CheckActiveSession
{
    public function handle(Request $request, Closure $next)
    {
        // Solo verificamos si el usuario está logueado
        if (Auth::check()) {
            
            // 1. Obtenemos el ID de la sesión actual del navegador
            $currentSessionId = session()->getId();

            // 2. Buscamos en nuestra tabla espejo si esta sesión sigue válida (open = 1)
            $dbSession = LoginModel::where('session_id', $currentSessionId)
                                   ->where('open', true)
                                   ->first();

            // 3. Si NO existe registro abierto, forzamos la salida
            if (!$dbSession) {
                
                // Destruimos la sesión local
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                // Redirigimos al login con mensaje
                return redirect()->route('login')->withErrors(['login' => 'Su sesión ha sido cerrada remotamente por un administrador.']);
            }
        }

        return $next($request);
    }
}