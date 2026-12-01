<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\ConfiguracionSistema;
use App\Models\PasswordHistory;
use App\Models\Usuario;
use App\Services\PasswordSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PasswordSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function construye_reglas_de_validacion_y_politicas_dinamicas_desde_configuracion(): void
    {
        ConfiguracionSistema::create(['clave' => 'security_password_min_length', 'valor' => '10', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'security_require_uppercase', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'security_require_lowercase', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'security_require_numbers', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'security_require_symbols', 'valor' => 'true', 'tipo_dato' => 'boolean', 'categoria' => 'Seguridad']);
        ConfiguracionSistema::create(['clave' => 'security_history_limit', 'valor' => '5', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $policies = PasswordSecurity::getPolicies();
        $this->assertSame([
            'min_length' => 10,
            'uppercase' => true,
            'lowercase' => true,
            'numbers' => true,
            'symbols' => true,
        ], $policies);
        $this->assertSame(5, PasswordSecurity::getHistoryLimit());

        // Sin confirmación
        $rulesNoConfirm = PasswordSecurity::getValidationRules(false);
        $this->assertNotContains('confirmed', $rulesNoConfirm);

        $weakValidator = Validator::make(['password' => 'simple1234'], ['password' => $rulesNoConfirm]);
        $this->assertTrue($weakValidator->fails());

        $strongValidator = Validator::make(['password' => 'Fuerte#2026!'], ['password' => $rulesNoConfirm]);
        $this->assertFalse($strongValidator->fails());

        // Con confirmación
        $rulesWithConfirm = PasswordSecurity::getValidationRules(true);
        $this->assertContains('confirmed', $rulesWithConfirm);
        $mismatch = Validator::make([
            'password' => 'Fuerte#2026!',
            'password_confirmation' => 'Otra#2026!',
        ], ['password' => $rulesWithConfirm]);
        $this->assertTrue($mismatch->fails());
    }

    #[Test]
    public function aplica_cambio_de_contrasena_valida_historial_y_poda_excedentes(): void
    {
        ConfiguracionSistema::create(['clave' => 'security_history_limit', 'valor' => '2', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $user = Usuario::factory()->create([
            'password' => Hash::make('Actual#2026!'),
            'must_change_password' => true,
        ]);

        // 1. Rechaza reutilizar contraseña actual
        $errSame = PasswordSecurity::applyPasswordChange($user, 'Actual#2026!');
        $this->assertNotNull($errSame);
        $this->assertStringContainsString('actual', $errSame);

        // 2. Cambio exitoso almacena contraseña anterior en historial y limpia must_change_password
        $err1 = PasswordSecurity::applyPasswordChange($user, 'NuevaUno#2026!', true);
        $this->assertNull($err1);
        $user->refresh();
        $this->assertTrue(Hash::check('NuevaUno#2026!', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertSame(1, PasswordHistory::where('usuario_id', $user->id)->count());

        // 3. Rechaza contraseña presente en historial
        $errHistory = PasswordSecurity::applyPasswordChange($user, 'Actual#2026!');
        $this->assertNotNull($errHistory);
        $this->assertStringContainsString('últimas', $errHistory);

        // 4. Dos cambios más deben podar el historial a máximo 2 entradas
        $this->assertNull(PasswordSecurity::applyPasswordChange($user, 'NuevaDos#2026!'));
        $this->assertNull(PasswordSecurity::applyPasswordChange($user, 'NuevaTres#2026!'));
        $this->assertSame(2, PasswordHistory::where('usuario_id', $user->id)->count());
    }

    #[Test]
    public function check_history_permite_cualquier_contrasena_cuando_limite_es_cero(): void
    {
        ConfiguracionSistema::create(['clave' => 'security_history_limit', 'valor' => '0', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $user = Usuario::factory()->create();
        PasswordHistory::create(['usuario_id' => $user->id, 'password' => Hash::make('Vieja#2026!')]);

        $this->assertTrue(PasswordSecurity::checkHistory($user, 'Vieja#2026!'));
    }
}
