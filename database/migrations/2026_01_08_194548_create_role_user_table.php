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
        Schema::create('role_user', function (Blueprint $table) {
            $table->id();

            // 1. Las dos llaves foráneas
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('role_id');

            // 2. Definición de restricciones (Constraints)
            $table->foreign('usuario_id')
                  ->references('id')
                  ->on('usuarios')
                  ->onDelete('cascade'); // Si borran al usuario, se quita la relación

            $table->foreign('role_id')
                  ->references('id')
                  ->on('roles')
                  ->onDelete('cascade'); // Si borran el rol, se quita la relación

            // 3. Evitar duplicados exactos
            // Un usuario no puede tener el mismo rol dos veces
            $table->unique(['usuario_id', 'role_id']); 

            // Opcional: timestamps si quieres saber cuándo se le asignó el rol
            $table->timestamps(); 
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_user');
    }
};
