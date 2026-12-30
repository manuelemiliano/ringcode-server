<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dependencias')) {
            Schema::create('dependencias', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 50)->unique();
                $table->string('siglas', 50)->nullable();
                $table->string('nombre', 255);
                $table->boolean('activo')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('puestos_cargos')) {
            Schema::create('puestos_cargos', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 50)->unique();
                $table->string('nombre', 255);
                $table->unsignedTinyInteger('nivel_sugerido')->default(1);
                $table->text('descripcion')->nullable();
                $table->boolean('activo')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('areas')) {
            Schema::create('areas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dependencia_id')->constrained('dependencias')->cascadeOnUpdate()->restrictOnDelete();
                $table->foreignId('area_padre_id')->nullable()->constrained('areas')->nullOnDelete();
                $table->foreignId('tipo_unidad_id')->constrained('catalogos')->restrictOnDelete();
                $table->unsignedTinyInteger('nivel_jerarquico')->default(1);
                $table->string('codigo', 60)->unique();
                $table->string('siglas', 50)->nullable();
                $table->string('nombre', 255);
                $table->boolean('activo')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['dependencia_id', 'activo']);
                $table->index(['area_padre_id', 'nivel_jerarquico']);
            });
        }

        Schema::create('organigrama_versiones', function (Blueprint $table) {
            $table->id();
            $table->string('numero_version', 20)->unique();
            $table->string('estado', 20)->default('borrador')->index(); // borrador | definitiva | historica
            $table->boolean('es_vigente')->default(false)->index();
            $table->string('acta_numero', 120)->nullable();
            $table->date('acta_fecha')->nullable();
            $table->string('acta_archivo_path', 500)->nullable();
            $table->string('acta_archivo_nombre', 255)->nullable();
            $table->string('acta_archivo_sha256', 64)->nullable();
            $table->longText('snapshot_json')->nullable();
            $table->string('hash_sha256', 64)->nullable();
            $table->text('observaciones')->nullable();
            $table->foreignId('emitida_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('emitida_en')->nullable();
            $table->foreignId('creada_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('organigrama_nodos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organigrama_version_id')->constrained('organigrama_versiones')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->cascadeOnDelete();
            $table->foreignId('area_padre_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->unsignedTinyInteger('nivel_jerarquico')->default(1);
            $table->foreignId('tipo_unidad_id')->constrained('catalogos')->restrictOnDelete();
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['organigrama_version_id', 'area_id'], 'org_nodos_version_area_unique');
            $table->index(['organigrama_version_id', 'area_padre_id'], 'org_nodos_version_padre_idx');
        });

        Schema::create('organigrama_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organigrama_version_id')->constrained('organigrama_versiones')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->foreignId('puesto_cargo_id')->constrained('puestos_cargos')->restrictOnDelete();
            $table->boolean('es_titular')->default(false)->index();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organigrama_version_id', 'area_id', 'activo'], 'org_asig_ver_area_act_idx');
            $table->index(['organigrama_version_id', 'usuario_id', 'activo'], 'org_asig_ver_usr_act_idx');
        });

        Schema::create('organigrama_auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organigrama_version_id')->nullable()->constrained('organigrama_versiones')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('accion', 100)->index();
            $table->string('entidad_tipo', 100)->nullable();
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->boolean('password_verificado')->default(false);
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entidad_tipo', 'entidad_id'], 'org_aud_entidad_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organigrama_auditoria');
        Schema::dropIfExists('organigrama_asignaciones');
        Schema::dropIfExists('organigrama_nodos');
        Schema::dropIfExists('organigrama_versiones');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('puestos_cargos');
        Schema::dropIfExists('dependencias');
    }
};
