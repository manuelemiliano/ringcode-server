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
        Schema::create('usuarios', function (Blueprint $table) {
            // id: bigint(20)
            $table->id();
            // UUID del SSO Central — permite identificar al usuario
            // independientemente del ID local del cliente
            $table->uuid('uuid')->nullable()->unique();
            // Indica que este usuario fue provisionado desde el SSO
            // false = usuario local, true = usuario SSO
            $table->boolean('sso_managed')->default(false);
            // usuario: varchar(255) - Lo ponemos unique para login
            $table->string('usuario')->unique();
            // nombres: varchar(255)
            $table->string('nombres');
            // apellido_paterno: varchar(255)
            $table->string('apellido_paterno');
            // apellido_materno: varchar(255)
            // Nota: Lo dejo nullable por si alguien no tiene, pero si es obligatorio quita ->nullable()
            $table->string('apellido_materno')->nullable();
            // correo: varchar(255) - Unique indispensable para auth
            $table->string('correo')->unique();
            // estándar en Laravel para saber si un correo es válido o no
            $table->timestamp('email_verified_at')->nullable();
            // password: varchar(255)
            $table->string('password');
            //2fa
            $table->text('two_factor_secret')->nullable();
            //2fa
            $table->timestamp('two_factor_confirmed_at')->nullable();
            //2fa
            $table->text('two_factor_recovery_codes')->nullable();
            // Obliga a un usuario a cambiar su contraseña
            $table->boolean('must_change_password')->default(false);
            // remember token
            $table->rememberToken();
            // status de usuario login bloqueo
            $table->unsignedBigInteger('cat_status')->nullable()->index();
            // created_at y updated_at: timestamp
            $table->timestamps();
            // softDeletes (Borrado lógico, sugerido por buenas prácticas anteriores)
            $table->softDeletes();

            $table->foreign('cat_status')
                ->references('id')
                ->on('catalogos');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};
