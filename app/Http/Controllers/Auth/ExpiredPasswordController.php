<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Models\ConfiguracionSistema;
use App\Services\PasswordSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExpiredPasswordController extends Controller
{
    /**
     * Muestra el formulario de cambio de contraseña obligatoria.
     * * @return View
     */
    public function show(): View
    {
        // Recuperamos las políticas activas
        /** @var array<string, int|string|bool> $policies */
        $policies = [
            'min_length' => (int) ConfiguracionSistema::getValor('security_password_min_length', 8),
            'uppercase' => (bool) ConfiguracionSistema::getValor('security_require_uppercase', false),
            'lowercase' => (bool) ConfiguracionSistema::getValor('security_require_lowercase', false),
            'numbers' => (bool) ConfiguracionSistema::getValor('security_require_numbers', false),
            'symbols' => (bool) ConfiguracionSistema::getValor('security_require_symbols', false),
        ];
        $pageTitle = 'Políticas de contraseña';

        return view('auth.password-expired', compact('policies', 'pageTitle'));
    }

    /**
     * Procesa el cambio obligado de contraseña.
     * * @param Request $request
     * @return RedirectResponse
     */
    public function update(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = auth()->user();

        $request->validate([
            'current_password' => 'required|current_password',
            'password' => PasswordSecurity::getValidationRules(),
        ]);

        // Validar Historial
        if (! PasswordSecurity::checkHistory($user, (string) $request->password)) {
            $limit = ConfiguracionSistema::getValor('security_history_limit');

            return back()->withErrors(['password' => "No puedes repetir tus últimas $limit contraseñas."]);
        }

        // Guardar Historial
        PasswordSecurity::storeHistory($user, $user->password);

        // Actualizar Contraseña y FECHA
        $user->update([
            'password' => Hash::make((string) $request->password),
            'password_changed_at' => now(),
        ]);

        return redirect()->route('administracion.index')
            ->with('status', 'Contraseña actualizada. Acceso restablecido.');
    }
}