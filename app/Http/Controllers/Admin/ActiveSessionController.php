<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Login as LoginModel;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Redis; // <--- USAR REDIS DIRECTO
use Illuminate\Support\Str;

class ActiveSessionController extends Controller
{
    public function index()
    {
        $sesiones = LoginModel::where('open', true)
                              ->with('usuario.roles')
                              ->orderBy('last_activity', 'desc')
                              ->get();
        $user = auth()->user();
        return view('admin.sessions.index', compact(['sesiones','user']));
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
        Redis::del('laravel-cache-:' . $sesionModel->session_id);
        
        // Opción B: Prefijo + ID (Concatenado directo)
        Redis::del('laravel-cache-' . $sesionModel->session_id);
        
        // Opción C: ID puro (Por si el prefijo ya lo maneja la conexión)
        Redis::del($sesionModel->session_id);

        // ---------------------------------------------------------
        // 2. INVALIDAR "REMEMBER ME" (Base de Datos)
        // ---------------------------------------------------------
        if ($usuario) {
            // Esto invalida la cookie de larga duración
            $usuario->remember_token = Str::random(60);
            $usuario->save();
        }

        // ---------------------------------------------------------
        // 3. ACTUALIZAR ESTADO VISUAL (Base de Datos)
        // ---------------------------------------------------------
        $sesionModel->update(['open' => false]);

        return back()->with('status', "Sesión cerrada correctamente.");
    }
}