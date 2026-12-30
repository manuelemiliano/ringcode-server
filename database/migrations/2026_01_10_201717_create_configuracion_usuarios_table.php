<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_usuarios', function (Blueprint $table) {
            $table->id();

            // 1. Relación con el Usuario
            $table->unsignedBigInteger('usuario_id');
            $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('cascade');

            // 2. La Clave (Ej: 'paginacion', 'avatar', 'terminos_aceptados')
            $table->string('clave')->index();

            // 3. El Valor (Ej: '10', 'https://...', '2024-01-01 10:00')
            // Lo ponemos TEXT para que quepan URLs largas o JSONs
            $table->text('valor')->nullable();

            // 4. Estatus (Vigente vs Histórico)
            $table->unsignedBigInteger('cat_status')->index();
            $table->foreign('cat_status')->references('id')->on('catalogos');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion_usuarios');
    }
};
