<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_policies', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150)
                ->comment('Nombre descriptivo de la política de auditoría.');
            $table->text('description')
                ->nullable()
                ->comment('Justificación operativa o normativa de la política.');

            // Alcance determinista: permission | event | module | global
            $table->string('scope_type', 30)
                ->index()
                ->comment('Tipo de alcance: permission, event, module o global.');

            $table->string('permission_slug', 150)
                ->nullable()
                ->unique()
                ->comment('Slug del permiso RBAC vinculado (opcional).');

            $table->string('module', 120)
                ->nullable()
                ->unique()
                ->comment('Nombre del módulo al que aplica la política (opcional).');

            $table->string('event_key', 150)
                ->nullable()
                ->unique()
                ->comment('Identificador explícito de evento, p. ej. auditar:intento_login (opcional).');

            // Control de activación y modo de captura
            $table->boolean('is_active')
                ->default(true)
                ->comment('Indica si la política está vigente en el motor de resolución.');

            $table->boolean('is_auditable')
                ->default(true)
                ->comment('Permite habilitar o suprimir explícitamente la auditoría para el alcance.');

            $table->string('capture_mode', 40)
                ->default('payload_filtered')
                ->comment('metadata_only | payload_filtered | diff_antes_despues | full_sanitized');

            // Reglas de filtrado y privacidad (JSON)
            $table->json('allowlist')
                ->nullable()
                ->comment('Lista explícita de campos permitidos para conservar.');

            $table->json('denylist')
                ->nullable()
                ->comment('Lista de campos excluidos que nunca deben persistirse.');

            $table->json('masked_fields')
                ->nullable()
                ->comment('Campos sensibles/PII que deben enmascararse antes de persistir.');

            $table->boolean('inherit_global_pii')
                ->default(true)
                ->comment('Si es true, fusiona security_pii_fields de configuracion_sistema.');

            // Parámetros operativos y de retención
            $table->unsignedTinyInteger('sampling_rate')
                ->default(100)
                ->comment('Porcentaje de muestreo (1 a 100), útil para lecturas GET masivas.');

            $table->unsignedInteger('retention_days')
                ->nullable()
                ->comment('Días de retención específicos; NULL hereda security_log_retention_days.');

            $table->boolean('legal_hold_default')
                ->default(false)
                ->comment('Marca los eventos generados bajo esta política con legal_hold=true.');

            $table->unsignedSmallInteger('priority')
                ->default(0)
                ->comment('Prioridad de desempate (mayor valor = mayor prioridad).');

            // Trazabilidad administrativa
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();

            $table->timestamps();

            // Índices compuestos para resolución rápida y consultas administrativas
            $table->index(['scope_type', 'is_active'], 'idx_audit_policies_scope_active');
            $table->index(['permission_slug', 'is_active'], 'idx_audit_policies_permission_active');
            $table->index(['module', 'is_active'], 'idx_audit_policies_module_active');
            $table->index(['event_key', 'is_active'], 'idx_audit_policies_event_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_policies');
    }
};
