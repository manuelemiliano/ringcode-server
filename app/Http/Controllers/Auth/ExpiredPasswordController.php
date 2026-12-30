<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\PasswordSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ExpiredPasswordController extends Controller
{
    /**
     * Muestra el formulario de cambio de contraseña obligatoria.
     *
     * @return View
     */
    public function show(): View
    {
        $policies = PasswordSecurity::getPolicies();
        $pageTitle = 'Políticas de contraseña';

        return view('auth.password-expired', compact('policies', 'pageTitle'));
    }

    /**
     * Procesa el cambio obligado de contraseña.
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
            ->with('status', 'Contraseña actualizada. Acceso restablecido.');
    }
}