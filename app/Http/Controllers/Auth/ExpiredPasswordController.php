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
        return view('auth.password-expired');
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

        return redirect()->route('administracion')
                         ->with('status', 'Contraseña actualizada. Acceso restablecido.');
    }
}