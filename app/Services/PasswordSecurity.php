<?php

namespace App\Services;

use App\Models\ConfiguracionSistema;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordSecurity
{
    /**
     * Genera el objeto de validación de Laravel basado en la BD.
     */
    public static function getValidationRules()
    {
        // 1. Obtener Longitud
        $length = (int) ConfiguracionSistema::getValor('security_password_min_length', 8);

        // 2. Iniciar Regla Base
        $rule = Password::min($length);

        // 3. Agregar Complejidad Dinámica
        if (ConfiguracionSistema::getValor('security_require_uppercase', false)) {
            $rule->mixedCase();
        } // Pide Mayus y Minus
        if (ConfiguracionSistema::getValor('security_require_numbers', false)) {
            $rule->numbers();
        }
        if (ConfiguracionSistema::getValor('security_require_symbols', false)) {
            $rule->symbols();
        }

        return ['required', 'confirmed', $rule];
    }

    /**
     * Valida que la nueva contraseña no esté en el historial.
     */
    public static function checkHistory(Usuario $user, $newPassword)
    {
        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 0);

        if ($limit <= 0) {
            return true;
        } // Funcionalidad desactivada

        // Obtenemos las últimas N contraseñas
        $historial = $user->historialPasswords()->take($limit)->get();

        foreach ($historial as $record) {
            if (Hash::check($newPassword, $record->password)) {
                return false; // ¡Error! La contraseña ya fue usada
            }
        }

        return true;
    }

    /**
     * Guarda la contraseña actual en el historial antes de cambiarla.
     */
    public static function storeHistory(Usuario $user, $currentHash)
    {
        // Guardamos
        $user->historialPasswords()->create([
            'password' => $currentHash,
        ]);

        // Mantenimiento: Borrar las muy viejas para no llenar la BD infinitamente
        // (Opcional pero recomendado)
        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 3);
        if ($limit > 0) {
            $idsToDelete = $user->historialPasswords()
                ->skip($limit + 2) // Dejamos un margen
                ->take(100)
                ->pluck('id');

            if ($idsToDelete->isNotEmpty()) {
                \App\Models\PasswordHistory::destroy($idsToDelete);
            }
        }
    }
}
