<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\PasswordSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ForcePasswordChangeController extends Controller
{
    /**
     * Muestra el formulario de cambio de contraseña forzoso.
     *
     * @return View|RedirectResponse
     */
    public function show(): View|RedirectResponse
    {
        /** @var Usuario|null $user */
        $user = Auth::user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->must_change_password) {
            return redirect()->route('administracion.index');
        }

        $policies = PasswordSecurity::getPolicies();
        $pageTitle = 'Cambio de Contraseña Requerido';

        return view('auth.force-password-change', compact('policies', 'pageTitle'));
    }

    /**
     * Procesa la actualización de la contraseña obligatoria.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function update(Request $request): RedirectResponse
    {
        /** @var Usuario|null $user */
        $user = Auth::user();

        if (! $user) {
            return redirect()->route('login');
        }

        $request->validate([
            'current_password' => 'required|current_password',
            'password' => PasswordSecurity::getValidationRules(),
        ]);

        $rawPass = $request->input('password');
        $password = is_string($rawPass) ? $rawPass : '';

        $error = PasswordSecurity::applyPasswordChange($user, $password, true);

        if ($error !== null) {
            return back()->withErrors(['password' => $error]);
        }

        return redirect()->route('administracion.index')
            ->with('success', 'Contraseña establecida correctamente.');
    }
}