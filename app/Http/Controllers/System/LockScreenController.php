<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class LockScreenController extends Controller
{
    /**
     * Muestra la pantalla de bloqueo
     *
     * @return View|RedirectResponse
     */
    public function show(): View|RedirectResponse
    {
        // Si no está bloqueado, lo mandamos al dashboard para no confundir
        if (! session('is_locked')) {
            return redirect()->route('administracion.index');
        }

        return view('auth.lock-screen', [
            'user' => Auth::user(),
            'pageTitle' => 'Bloqueo por inactividad'
        ]);
    }

    /**
     * Procesa el desbloqueo
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function unlock(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => 'required',
        ]);

        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        // CORRECCIÓN NIVEL 9:
        // 1. Obtenemos el input de forma explícita (mixed)
        $inputPassword = $request->input('password');
        
        // 2. Garantizamos que sea string ("Type Narrowing")
        // Si mandaron un array o null, usamos string vacío para que falle la validación de Hash de forma segura.
        $plainPassword = is_string($inputPassword) ? $inputPassword : '';

        // Ahora Hash::check recibe (string, string)
        if (Hash::check($plainPassword, $user->password)) {

            // 1. Quitar el candado de la sesión
            session(['is_locked' => false]);

            // ... resto del código igual ...
            
            /** @var string $targetUrl */
            $targetUrl = session('lock_redirect_url', route('administracion.index'));
            session()->forget('lock_redirect_url');

            return redirect()->to($targetUrl)->with('success', 'Sesión restaurada.');
        }

        return back()->withErrors(['password' => 'Contraseña incorrecta.']);
    }

    /**
     * Endpoint llamado por JS para activar el bloqueo
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function lock(Request $request): JsonResponse
    {
        // Guardamos la URL actual para regresar después
        session([
            'is_locked' => true,
            'lock_redirect_url' => $request->input('current_url'),
        ]);

        return response()->json(['status' => 'locked']);
    }
}