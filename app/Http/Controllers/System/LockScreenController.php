<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class LockScreenController extends Controller
{
    /**
     * Muestra la pantalla de bloqueo
     */
    public function show()
    {
        // Si no está bloqueado, lo mandamos al dashboard para no confundir
        if (!session('is_locked')) {
            return redirect()->route('administracion.index');
        }

        return view('auth.lock-screen', ['user' => Auth::user(),'pageTitle' => 'Bloqueo por inactividad']);
    }

    /**
     * Procesa el desbloqueo
     */
    public function unlock(Request $request)
    {
        $request->validate([
            'password' => 'required',
        ]);

        $user = Auth::user();

        // Validamos contraseña
        if (Hash::check($request->password, $user->password)) {
            
            // 1. Quitar el candado de la sesión
            session(['is_locked' => false]);
            
            // 2. Recuperar la URL donde estaba el usuario
            $targetUrl = session('lock_redirect_url', route('administracion.index'));
            
            // 3. Limpiar la URL temporal
            session()->forget('lock_redirect_url');

            return redirect()->to($targetUrl)->with('success', 'Sesión restaurada.');
        }

        return back()->withErrors(['password' => 'Contraseña incorrecta.']);
    }

    /**
     * Endpoint llamado por JS para activar el bloqueo
     */
    public function lock(Request $request)
    {
        // Guardamos la URL actual para regresar después
        session([
            'is_locked' => true,
            'lock_redirect_url' => $request->input('current_url')
        ]);

        return response()->json(['status' => 'locked']);
    }
}