<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabla de Sesiones Activas e Históricas (Espejo de Redis)
        Schema::create('login', function (Blueprint $table) {
            $table->id();
            
            $table->unsignedBigInteger('usuario_id');
            $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('cascade');

            $table->string('session_id')->unique(); // El ID que vive en Redis
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_activity')->index(); // Para saber cuándo hizo clic por última vez
            
            // open: 1 = Logueado, 0 = Deslogueado/Expirado
            $table->boolean('open')->default(true); 
            
            $table->timestamps();
        });

        // 2. Tabla de Intentos / Bitácora (Seguridad)
        Schema::create('login_log', function (Blueprint $table) {
            $table->id();
            
            // Puede ser nulo si el usuario no existe (intento con correo falso)
            $table->unsignedBigInteger('usuario_id')->nullable(); 
            
            $table->string('usuario_input')->nullable(); // Qué escribió (correo/user)
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('exitoso')->default(false);
            $table->string('mensaje_error')->nullable(); // Ej: "Contraseña incorrecta"
            
            $table->timestamps();
            $table->foreign('usuario_id')
                ->references('id')
                ->on('usuarios')
                ->onDelete('set null'); // Si (hipotéticamente) se borra físico, no perdemos el log, solo el link.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_log');
        Schema::dropIfExists('login');
    }
};
