<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organigrama_delegaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('area_origen_id')
                ->constrained('areas')
                ->cascadeOnDelete();
            $table->foreignId('usuario_otorgante_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('usuario_delegado_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();

            $table->boolean('heredar_subarbol')->default(false);
            $table->json('areas_especificas_json')->nullable();
            $table->json('permisos_json');

            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activo')->default(true)->index();

            $table->text('observaciones')->nullable();
            $table->foreignId('revocado_por')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->timestamp('revocado_en')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['usuario_delegado_id', 'activo'], 'org_del_delegado_act_idx');
            $table->index(['area_origen_id', 'activo'], 'org_del_area_act_idx');
            $table->index(['usuario_otorgante_id', 'activo'], 'org_del_otorgante_act_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organigrama_delegaciones');
    }
};
