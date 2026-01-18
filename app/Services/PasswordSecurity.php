<?php

namespace App\Services;

use App\Models\ConfiguracionSistema;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Hash;
use App\Models\Usuario;

class PasswordSecurity
{
    /**
     * Genera el objeto de validación de Laravel basado en la BD.
     * * @param bool $requireConfirmation Define si se exige el campo 'password_confirmation'
     * @return array<int, string|\Illuminate\Validation\Rules\Password>
     */
    public static function getValidationRules(bool $requireConfirmation = true): array
    {
        // 1. Obtener Longitud
        $length = (int) ConfiguracionSistema::getValor('security_password_min_length', 8);
        
        // 2. Iniciar Regla Base
        $rule = Password::min($length);

        // 3. Agregar Complejidad Dinámica
        if (ConfiguracionSistema::getValor('security_require_uppercase', false)) $rule->mixedCase();
        if (ConfiguracionSistema::getValor('security_require_numbers', false))   $rule->numbers();
        if (ConfiguracionSistema::getValor('security_require_symbols', false))   $rule->symbols();
        if (ConfiguracionSistema::getValor('security_require_lowercase', false)) $rule->letters();

        // Array base de reglas
        $rules = ['required', $rule];

        // 4. Agregar confirmación condicionalmente
        if ($requireConfirmation) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    /**
     * Valida que la nueva contraseña no esté en el historial.
     * * @param Usuario $user
     * @param string $newPassword
     * @return bool
     */
    public static function checkHistory(Usuario $user, string $newPassword): bool
    {
        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 0);

        if ($limit <= 0) return true; 

        $historial = $user->historialPasswords()->take($limit)->get();

        foreach ($historial as $record) {
            /** @var \App\Models\PasswordHistory $record */
            if (Hash::check($newPassword, (string) $record->password)) {
                return false; 
            }
        }

        return true;
    }

    /**
     * Guarda la contraseña actual en el historial.
     * * @param Usuario $user
     * @param string $currentHash
     * @return void
     */
    public static function storeHistory(Usuario $user, string $currentHash): void
    {
        $user->historialPasswords()->create([
            'password' => $currentHash
        ]);

        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 3);
        if ($limit > 0) {
            $idsToDelete = $user->historialPasswords()
                                ->skip($limit + 2)
                                ->take(100)
                                ->pluck('id');
            
            if ($idsToDelete->isNotEmpty()) {
                \App\Models\PasswordHistory::destroy($idsToDelete);
            }
        }
    }
}