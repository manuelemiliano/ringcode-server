<?php

namespace App\Http\Controllers\Admin;

use App\Events\ActiveSessionsChanged;
use App\Events\UserSessionTerminated;
use App\Http\Controllers\Controller; // <--- USAR REDIS DIRECTO
use App\Models\Login as LoginModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class ActiveSessionController extends Controller
{
    public function index(Request $request) // <--- Inyectamos Request
    {
        $query = LoginModel::where('open', true)
            ->with('usuario.roles'); // Eager Loading

        // --- LÓGICA DE BÚSQUEDA ---
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                // 1. Buscar por IP
                $q->where('ip_address', 'like', "%{$search}%")
                  // 2. Buscar por datos del Usuario (Relación)
                    ->orWhereHas('usuario', function ($subQ) use ($search) {
                        $subQ->where('nombres', 'like', "%{$search}%")
                            ->orWhere('apellido_paterno', 'like', "%{$search}%")
                            ->orWhere('correo', 'like', "%{$search}%")
                            ->orWhere('usuario', 'like', "%{$search}%"); // Username
                    });
            });
        }
        // --------------------------

        $sesiones = $query->orderBy('last_activity', 'desc')->get();
        $pageTitle = 'Sesiones activas';

        return view('admin.sessions.index', compact('sesiones', 'pageTitle'));
    }

    public function destroy($id)
    {
        $sesionModel = LoginModel::findOrFail($id);
        $usuario = $sesionModel->usuario;

        // ---------------------------------------------------------
        // 1. INTENTO DE BORRADO EXACTO EN REDIS
        // ---------------------------------------------------------
        // Probamos las combinaciones comunes de tu prefijo

        // Opción A: Prefijo + Dos puntos + ID (Estándar Laravel)
        Redis::del('laravel-cache-:'.$sesionModel->session_id);

        // Opción B: Prefijo + ID (Concatenado directo)
        Redis::del('laravel-cache-'.$sesionModel->session_id);

        // Opción C: ID puro (Por si el prefijo ya lo maneja la conexión)
        Redis::del($sesionModel->session_id);

        // ---------------------------------------------------------
        // 2. INVALIDAR "REMEMBER ME" (Base de Datos)
        // ---------------------------------------------------------
        if ($usuario instanceof \App\Models\Usuario) {
            // Ahora Larastan sabe que aquí $usuario tiene remember_token e id
            $usuario->remember_token = Str::random(60);
            $usuario->save();

            // 3. Actualizar estado visual
            $sesionModel->update(['open' => false]);

            // 4. Disparar Websockets con tipos seguros
            UserSessionTerminated::dispatch($usuario->id);
            
            // Usamos la propiedad 'usuario' que definimos en el modelo
            ActiveSessionsChanged::dispatch('kill', "Expulsado: {$usuario->usuario}");
        } else {
            // En caso de que no haya usuario (sesión huérfana), solo cerramos el log
            $sesionModel->update(['open' => false]);
            ActiveSessionsChanged::dispatch('kill', "Sesión huérfana cerrada");
        }

        return back()->with('status', 'Sesión cerrada correctamente.');
    }
}
