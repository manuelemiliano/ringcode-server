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
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // Ej: 'users.create' (Lo que usas en el código @can)
            $table->string('name');           // Ej: 'Crear Usuarios' (Lo que ve el usuario)
            $table->string('description')->nullable(); // Ej: 'Permite acceder al formulario y guardar'
            $table->string('module');         // Ej: 'Usuarios' (Para agrupar en la vista)
            $table->boolean('auditable')->default(false); // Permite estableces si es o no auditable
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
