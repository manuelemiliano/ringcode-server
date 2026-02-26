
```php
<?php

// 🟢 APLICACIÓN: Cliente
// Archivo: database/migrations/2026_02_25_001_create_sso_sessions_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * sso_sessions — Sesiones JWT remotas del cliente (v2 con FK correcta)
 * ──────────────────────────────────────────────────────────────────────
 *
 * POR QUÉ usuario_id ES NULLABLE Y TIENE FK CON nullOnDelete():
 *
 * El flujo de creación de una sesión tiene dos momentos:
 *
 *   Momento 1 — callback() recibe el token del SSO:
 *     Se crea el registro con usuario_id = NULL porque aún no sabemos si el
 *     usuario existe en la BD local del cliente. La reconciliación es async.
 *
 *   Momento 2 — reconciliación inmediata (o via ProcessSsoRoleSync):
 *     Se busca Usuario por correo/usuario y se actualiza usuario_id con el
 *     ID local si existe. Si no existe, ProcessSsoRoleSync lo provisiona.
 *
 *   FK con nullable() permite NULL sin violar la constraint.
 *   nullOnDelete() → si el Usuario se elimina, usuario_id queda NULL.
 *     - No se hace cascade delete de la sesión (preserva historial de auditoría)
 *     - El usuario puede ser soft-deleted en usuarios — la FK apunta a la fila
 *       que persiste aunque tenga deleted_at (Eloquent SoftDeletes no borra en BD)
 *
 * RELACIÓN EXPLÍCITA:
 *   sso_sessions.usuario_id → usuarios.id  (FK nullable, nullOnDelete)
 *
 * NOTA sobre role_id:
 *   sso_sessions.role_id NO tiene FK hacia roles.id porque:
 *   a) Es caché de referencia rápida — la fuente de verdad es role_user
 *   b) Puede ser NULL si el rol aún no está sincronizado localmente
 *   c) Una FK aquí no aportaría seguridad adicional real — el rol ya está
 *      validado en ProcessSsoRoleSync antes de asignarse en role_user
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_sessions', function (Blueprint $table) {
            $table->id();

            // ── Token ─────────────────────────────────────────────────────────
            $table->string('jti', 100)
                  ->unique()
                  ->comment('JWT ID único del token emitido por el SSO.');

            $table->text('access_token')
                  ->comment('Bearer token cifrado con APP_KEY (cast: encrypted).');

            // ── Usuario ───────────────────────────────────────────────────────
            // FK EXPLÍCITA → usuarios.id
            // nullable: la sesión puede crearse antes de reconciliar al usuario
            // nullOnDelete: si el usuario se elimina, preservar el historial
            $table->foreignId('usuario_id')
                  ->nullable()
                  ->constrained('usuarios')
                  ->nullOnDelete()
                  ->comment(
                      'FK → usuarios.id. NULL mientras se reconcilia el usuario local. ' .
                      'nullOnDelete: si el usuario se elimina, se preserva el historial.'
                  );

            $table->string('usuario_sub', 100)
                  ->comment('UUID del usuario en el SSO. Clave de reconciliación entre sistemas.');

            // ── Rol (caché de referencia — fuente de verdad: role_user) ───────
            // Sin FK hacia roles.id — explicación en el docblock de clase
            $table->string('role_name', 120)
                  ->nullable()
                  ->comment('Nombre del rol en este aplicativo. Caché — fuente de verdad: role_user.');

            $table->unsignedBigInteger('role_id')
                  ->nullable()
                  ->comment(
                      'ID del rol en la tabla roles LOCAL del cliente (roles.id). ' .
                      'NO es el role_id del SSO. Resuelto por nombre en callback(). ' .
                      'Caché de referencia — la fuente de verdad es role_user.'
                  );

            // ── Control de sesión ─────────────────────────────────────────────
            $table->boolean('activa')
                  ->default(true)
                  ->comment('true = sesión válida. false = cerrada.');

            $table->timestamp('token_expires_at')
                  ->nullable()
                  ->comment('Expiración del JWT emitido por el SSO.');

            $table->timestamp('last_activity_at')
                  ->nullable()
                  ->comment('Última actividad. Actualizado por ValidateSsoSession (throttled ~30s).');

            // ── Trazabilidad ──────────────────────────────────────────────────
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();

            $table->string('cerrada_razon', 100)
                  ->nullable()
                  ->comment('logout_local | logout_global | webhook_revoked | expired | etc.');

            $table->timestamp('cerrada_at')->nullable();

            $table->timestamps();

            // ── Índices ───────────────────────────────────────────────────────
            $table->index('usuario_id');       // ya cubierto por la FK, pero explícito
            $table->index('usuario_sub');
            $table->index('activa');
            $table->index('token_expires_at');
            // jti → ya tiene unique() = índice implícito
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_sessions');
    }
};
