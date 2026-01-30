<?php

namespace App\Services;

use App\Models\ConfiguracionSistema;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Hash;
use App\Models\Usuario;
use App\Models\PasswordHistory;

class PasswordSecurity
{
    /**
     * Genera el objeto de validación de Laravel basado en la BD.
     * @param bool $requireConfirmation
     * @return array<int, string|\Illuminate\Validation\Rules\Password>
     */
    public static function getValidationRules(bool $requireConfirmation = true): array
    {
        // CORRECCIÓN LÍNEA 20: Usamos el helper
        $length = self::getIntConfig('security_password_min_length', 8);
        
        $rule = Password::min($length);

        // Nota: (bool) mixed suele ser permitido en Nivel 9, pero si te falla, 
        // puedes usar (bool) filter_var($val, FILTER_VALIDATE_BOOLEAN)
        if ((bool) ConfiguracionSistema::getValor('security_require_uppercase', false)) $rule->mixedCase();
        if ((bool) ConfiguracionSistema::getValor('security_require_numbers', false))   $rule->numbers();
        if ((bool) ConfiguracionSistema::getValor('security_require_symbols', false))   $rule->symbols();
        if ((bool) ConfiguracionSistema::getValor('security_require_lowercase', false)) $rule->letters();

        $rules = ['required', $rule];

        if ($requireConfirmation) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    /**
     * Valida que la nueva contraseña no esté en el historial.
     * @param Usuario $user
     * @param string $newPassword
     * @return bool
     */
    public static function checkHistory(Usuario $user, string $newPassword): bool
    {
        // CORRECCIÓN LÍNEA 45: Usamos el helper
        $limit = self::getIntConfig('security_history_limit', 0);

        if ($limit <= 0) return true; 

        /** @var \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PasswordHistory, \App\Models\Usuario> $relation */
        $relation = $user->historialPasswords();
        
        $historial = $relation->take($limit)->get();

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
     * @param Usuario $user
     * @param string $currentHash
     * @return void
     */
    public static function storeHistory(Usuario $user, string $currentHash): void
    {
        /** @var \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PasswordHistory, \App\Models\Usuario> $relation */
        $relation = $user->historialPasswords();
        
        $relation->create([
            'password' => $currentHash
        ]);

        // CORRECCIÓN LÍNEA 80: Usamos el helper
        $limit = self::getIntConfig('security_history_limit', 3);
        
        if ($limit > 0) {
            $idsToDelete = $relation
                                ->skip($limit)
                                ->take(100)
                                ->pluck('id');
            
            if ($idsToDelete->isNotEmpty()) {
                \App\Models\PasswordHistory::destroy($idsToDelete->toArray());
            }
        }
    }

    /**
     * Helper privado para convertir mixed a int de forma segura (Nivel 9).
     * @param string $key
     * @param int $default
     * @return int
     */
    private static function getIntConfig(string $key, int $default): int
    {
        $val = ConfiguracionSistema::getValor($key, $default);
        
        // PHPStan Nivel 9 ama is_numeric().
        // "Si es numérico, conviértelo. Si no (es array/null/objeto raro), usa default".
        return is_numeric($val) ? (int) $val : $default;
    }
}