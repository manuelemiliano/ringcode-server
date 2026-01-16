<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Services\PasswordSecurity; // Reusamos tu servicio de reglas

class ExpiredPasswordController extends Controller
{
    // 1. Mostrar formulario de bloqueo
    public function show()
    {
        // Recuperamos las políticas activas
        $policies = [
            'min_length' => (int) \App\Models\ConfiguracionSistema::getValor('security_password_min_length', 8),
            'uppercase'  => \App\Models\ConfiguracionSistema::getValor('security_require_uppercase', false),
            'lowercase'  => \App\Models\ConfiguracionSistema::getValor('security_require_lowercase', false),
            'numbers'    => \App\Models\ConfiguracionSistema::getValor('security_require_numbers', false),
            'symbols'    => \App\Models\ConfiguracionSistema::getValor('security_require_symbols', false),
        ];
        $pageTitle = 'Políticas de contraseña';
        return view('auth.password-expired', compact('policies','pageTitle'));
    }

    // 2. Procesar cambio obligado
    public function update(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'current_password' => 'required|current_password',
            'password' => PasswordSecurity::getValidationRules(), // Reglas dinámicas (longitud, símbolos)
        ]);

        // Validar Historial
        if (!PasswordSecurity::checkHistory($user, $request->password)) {
            $limit = \App\Models\ConfiguracionSistema::getValor('security_history_limit');
            return back()->withErrors(['password' => "No puedes repetir tus últimas $limit contraseñas."]);
        }

        // Guardar Historial
        PasswordSecurity::storeHistory($user, $user->password);

        // Actualizar Contraseña y FECHA
        $user->update([
            'password' => Hash::make($request->password),
            'password_changed_at' => now() // ¡Esto desbloquea al usuario!
        ]);

        return redirect()->route('administracion.index')
                         ->with('status', 'Contraseña actualizada. Acceso restablecido.');
    }
}