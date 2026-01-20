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
     * * @param bool $requireConfirmation
     * @return array<int, string|\Illuminate\Validation\Rules\Password>
     */
    public static function getValidationRules(bool $requireConfirmation = true): array
    {
        $length = (int) ConfiguracionSistema::getValor('security_password_min_length', 8);
        $rule = Password::min($length);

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
        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 0);

        if ($limit <= 0) return true; 

        // Forzamos a Larastan a reconocer que $user tiene la relación historialPasswords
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

        $limit = (int) ConfiguracionSistema::getValor('security_history_limit', 3);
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
}