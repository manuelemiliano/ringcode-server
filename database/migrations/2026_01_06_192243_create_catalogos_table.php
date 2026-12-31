<?php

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
        Schema::create('catalogos', function (Blueprint $table) {
            // id: bigint(20)
            $table->id();

            // catalogo_id: bigint(20) - Relación recursiva (Padre -> Hijo)
            // Lo hacemos nullable porque los elementos "raíz" no tienen padre.
            $table->unsignedBigInteger('catalogo_id')->nullable();

            // catalogo: varchar(255) - Nombre interno o código (ej: 'ESTATUS_USUARIO')
            $table->string('catalogo')->nullable()->index();;

            // etiqueta: varchar(255) - Lo que ve el usuario (ej: 'Activo')
            $table->string('etiqueta')->nullable();

            // activo: varchar(5) - Control de baja lógica visual
            $table->string('activo', 5)->default('true')->index();;

            // orden: int(12) - Para ordenar listas desplegables
            $table->integer('orden')->default(0);

            // valor: varchar(255) - Valor extra si se requiere
            $table->string('valor')->nullable();

            // Campos de auditoría estándar
            $table->timestamps();
            $table->softDeletes();

            // Constraint: La llave foránea se apunta a sí misma (self-referencing)
            $table->foreign('catalogo_id')
                ->references('id')
                ->on('catalogos')
                ->onDelete('cascade'); // O set null, según prefieras
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogos');
    }
};
