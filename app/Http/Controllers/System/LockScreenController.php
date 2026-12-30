<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CheckSessionLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
        // Si la sesión ya expiró por inactividad en servidor, aseguramos el bloqueo aunque el POST cliente fallara
        if (! session('is_locked') && CheckSessionLock::isIdleExpired()) {
            CheckSessionLock::lockSession();
        }

        // Si no está bloqueado, lo mandamos al dashboard para no confundir
        if (! session('is_locked')) {
            return redirect()->route('administracion.index');
        }

        return view('auth.lock-screen', [
            'user' => Auth::user(),
            'pageTitle' => 'Bloqueo por inactividad',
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

            // 1. Quitar el candado de la sesión y reiniciar marca de actividad
            session(['is_locked' => false]);
            CheckSessionLock::touchActivity();

            $rawTargetUrl = session('lock_redirect_url');
            $targetUrl = CheckSessionLock::sanitizeRedirectUrl(is_string($rawTargetUrl) ? $rawTargetUrl : null);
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
        $rawCurrentUrl = $request->input('current_url');
        CheckSessionLock::lockSession(is_string($rawCurrentUrl) ? $rawCurrentUrl : null);

        return response()->json([
            'status' => 'locked',
            'redirect' => route('system.lock.show'),
        ]);
    }

    /**
     * Endpoint ligero para mantener viva la sesión únicamente si aún no ha expirado por inactividad.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function keepAlive(Request $request): JsonResponse
    {
        $rawCurrentUrl = $request->input('current_url');
        $currentUrl = is_string($rawCurrentUrl) ? $rawCurrentUrl : null;

        if (session('is_locked', false) || CheckSessionLock::isIdleExpired()) {
            CheckSessionLock::lockSession($currentUrl);

            return response()->json([
                'status' => 'locked',
                'message' => 'Sesión bloqueada por inactividad.',
                'redirect' => route('system.lock.show'),
            ], 423);
        }

        $timestamp = CheckSessionLock::touchActivity();

        return response()->json([
            'status' => 'alive',
            'last_activity_at' => $timestamp,
            'idle_timeout_seconds' => CheckSessionLock::getIdleTimeoutSeconds(),
            'warning_duration_seconds' => CheckSessionLock::getWarningDurationSeconds(),
        ]);
    }
}