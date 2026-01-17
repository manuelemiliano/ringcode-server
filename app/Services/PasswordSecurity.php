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
     * * Nivel 6: Especificamos que es un array cuyos valores pueden ser string o objetos (mixed).
     * @return array<int, string|\Illuminate\Validation\Rules\Password>
     */
    public static function getValidationRules(): array
    {
        // 1. Obtener Longitud
        $length = (int) ConfiguracionSistema::getValor('security_password_min_length', 8);

        // 2. Iniciar Regla Base
        $rule = Password::min($length);

        // 3. Agregar Complejidad Dinámica
        if (ConfiguracionSistema::getValor('security_require_uppercase', false)) {
            $rule->mixedCase();
        } 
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
    public static function checkHistory(Usuario $user, string $newPassword): bool
    {
        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 0);

        if ($limit <= 0) {
            return true;
        }

        // Obtenemos las últimas N contraseñas
        $historial = $user->historialPasswords()->take($limit)->get();

        foreach ($historial as $record) {
            /** @var \App\Models\PasswordHistory $record */
            if (Hash::check($newPassword, $record->password)) {
                return false; 
            }
        }

        return true;
    }

    /**
     * Guarda la contraseña actual en el historial antes de cambiarla.
     */
    public static function storeHistory(Usuario $user, string $currentHash): void
    {
        // Guardamos
        $user->historialPasswords()->create([
            'password' => $currentHash,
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