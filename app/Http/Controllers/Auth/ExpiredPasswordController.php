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
        // CORRECCIÓN NIVEL 9:
        // getValor devuelve mixed. Validamos numérico antes de usar (int).
        $valMin = ConfiguracionSistema::getValor('security_password_min_length', 8);
        $minLength = is_numeric($valMin) ? (int) $valMin : 8;

        /** @var array<string, int|string|bool> $policies */
        $policies = [
            'min_length' => $minLength, // Usamos la variable segura
            // Los (bool) casts suelen ser permitidos por PHPStan sobre mixed,
            // pero si te dieran error, aplicaríamos la misma lógica (boolval).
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

        // CORRECCIÓN NIVEL 9: Input Seguro
        // Extraemos el password una sola vez y garantizamos que sea string.
        $rawPass = $request->input('password');
        $password = is_string($rawPass) ? $rawPass : '';

        // Validar Historial
        // Usamos la variable $password segura
        if (! PasswordSecurity::checkHistory($user, $password)) {
            
            // CORRECCIÓN NIVEL 9: Configuración Segura
            // Validamos que el límite sea un número antes de usarlo en el string.
            $valLimit = ConfiguracionSistema::getValor('security_history_limit');
            $limit = is_numeric($valLimit) ? (int) $valLimit : 3;

            return back()->withErrors(['password' => "No puedes repetir tus últimas $limit contraseñas."]);
        }

        // Guardar Historial
        PasswordSecurity::storeHistory($user, $user->password);

        // Actualizar Contraseña y FECHA
        $user->update([
            'password' => Hash::make($password), // Usamos la variable segura
            'password_changed_at' => now(),
        ]);

        return redirect()->route('administracion.index')
            ->with('status', 'Contraseña actualizada. Acceso restablecido.');
    }
}