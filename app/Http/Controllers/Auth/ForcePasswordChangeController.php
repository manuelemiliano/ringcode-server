<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Services\PasswordSecurity;
use Illuminate\Support\Facades\Auth;

class ForcePasswordChangeController extends Controller
{
    public function show()
    {
        // Reutilizamos la lógica de mostrar políticas
        $policies = [
            'min_length' => (int) \App\Models\ConfiguracionSistema::getValor('security_password_min_length', 8),
            'uppercase'  => \App\Models\ConfiguracionSistema::getValor('security_require_uppercase', false),
            'lowercase'  => \App\Models\ConfiguracionSistema::getValor('security_require_lowercase', false),
            'numbers'    => \App\Models\ConfiguracionSistema::getValor('security_require_numbers', false),
            'symbols'    => \App\Models\ConfiguracionSistema::getValor('security_require_symbols', false),
        ];

        $pageTitle = 'Cambio de Contraseña Requerido';

        return view('auth.force-password-change', compact('policies','pageTitle'));
    }

    public function update(Request $request)
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        // 1. Validaciones
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => \App\Services\PasswordSecurity::getValidationRules(),
        ]);

        // 2. Historial
        if (!\App\Services\PasswordSecurity::checkHistory($user, $request->password)) {
            $limit = \App\Models\ConfiguracionSistema::getValor('security_history_limit');
            return back()->withErrors(['password' => "No puedes repetir tus últimas $limit contraseñas."]);
        }

        \App\Services\PasswordSecurity::storeHistory($user, $user->password);

        // 3. ACTUALIZACIÓN (Ahora sí funcionará porque llegará al controlador correcto)
        // Usamos update() normal ya que agregaste el campo a $fillable en el Modelo Usuario
        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'password_changed_at' => now(),
            'must_change_password' => false, // ¡Adiós bandera!
        ]);

        return redirect()->route('administracion.index')
                         ->with('success', 'Contraseña establecida correctamente.');
    }
}