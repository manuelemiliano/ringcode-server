<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_sistema', function (Blueprint $table) {
            $table->id();

            $table->string('categoria')->default('General')->index();

            // Clave única (Ej: 'login_max_intentos')
            $table->string('clave')->unique();

            // Valor (Ej: '5')
            $table->text('valor');

            // Descripción para que el Admin sepa qué está editando en la UI
            $table->string('descripcion')->nullable();

            // Tipo de dato (opcional, para validación en el frontend: 'number', 'boolean', 'string')
            $table->string('tipo_dato')->default('string');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion_sistema');
    }
};
