<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_password', function (Blueprint $table) {
            $table->id();

            // 1. Relación con Usuarios (Optimización solicitada: ID en vez de Email)
            $table->unsignedBigInteger('usuario_id');
            $table->foreign('usuario_id')
                ->references('id')
                ->on('usuarios')
                ->onDelete('cascade'); // Si borran al usuario, se borran sus tokens

            // 2. El Token de seguridad
            $table->string('token');

            // 3. Estatus (Relación con la tabla 'catalogos' usando 'cat_status')
            $table->unsignedBigInteger('cat_status')->nullable();
            $table->foreign('cat_status')
                ->references('id')
                ->on('catalogos');

            // Campos de control
            $table->timestamps();
            $table->index('created_at');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_password');
    }
};
