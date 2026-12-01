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
     * Obtiene las políticas activas de contraseña para mostrarlas en las vistas.
     *
     * @return array{min_length: int, uppercase: bool, lowercase: bool, numbers: bool, symbols: bool}
     */
    public static function getPolicies(): array
    {
        return [
            'min_length' => self::getIntConfig('security_password_min_length', 8),
            'uppercase' => (bool) ConfiguracionSistema::getValor('security_require_uppercase', false),
            'lowercase' => (bool) ConfiguracionSistema::getValor('security_require_lowercase', false),
            'numbers' => (bool) ConfiguracionSistema::getValor('security_require_numbers', false),
            'symbols' => (bool) ConfiguracionSistema::getValor('security_require_symbols', false),
        ];
    }

    /**
     * Obtiene el límite configurado del historial de contraseñas.
     *
     * @param int $default
     * @return int
     */
    public static function getHistoryLimit(int $default = 3): int
    {
        return self::getIntConfig('security_history_limit', $default);
    }

    /**
     * Valida que la nueva contraseña no coincida con la actual ni con el historial,
     * registra el historial y actualiza la contraseña del usuario.
     *
     * @param Usuario $user
     * @param string $newPassword
     * @param bool $clearForceFlag
     * @return string|null Mensaje de error si falla alguna validación; null si se actualizó correctamente.
     */
    public static function applyPasswordChange(Usuario $user, string $newPassword, bool $clearForceFlag = false): ?string
    {
        if (Hash::check($newPassword, $user->password)) {
            return 'La nueva contraseña debe ser diferente a la contraseña actual.';
        }

        if (! self::checkHistory($user, $newPassword)) {
            $limit = self::getHistoryLimit();

            return "No puedes repetir tus últimas {$limit} contraseñas.";
        }

        self::storeHistory($user, $user->password);

        $attributes = [
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
        ];

        if ($clearForceFlag) {
            $attributes['must_change_password'] = false;
        }

        $user->update($attributes);

        return null;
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