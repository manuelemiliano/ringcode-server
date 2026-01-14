<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Cabecera del Documento (El "Contenedor")
        Schema::create('documentos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre'); // Ej: Términos y Condiciones
            $table->string('slug')->unique(); // Ej: terminos-y-condiciones
            
            // Tipo: Legal (Bloqueante) o Aviso (Informativo)
            $table->unsignedBigInteger('cat_tipo_documento'); 
            $table->foreign('cat_tipo_documento')->references('id')->on('catalogos');

            $table->boolean('obligatorio')->default(true); // Si es false, es opcional
            $table->timestamps();
            $table->softDeletes();
        });

        // 2. Versiones del Contenido (El "Historial")
        Schema::create('documento_versiones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('documento_id');
            $table->foreign('documento_id')->references('id')->on('documentos')->onDelete('cascade');

            $table->string('version'); // Ej: "1.0", "2.1"
            $table->longText('contenido'); // HTML del documento
            
            // Estatus: Borrador, Publicado, Obsoleto
            $table->unsignedBigInteger('cat_status'); 
            $table->foreign('cat_status')->references('id')->on('catalogos');

            $table->timestamp('fecha_publicacion')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // 3. Asignación a Roles (¿Quién debe firmarlo?)
        Schema::create('documento_rol', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('documento_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('documento_id')->references('id')->on('documentos')->onDelete('cascade');
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
        });

        // 4. Aceptaciones (La firma del usuario)
        Schema::create('documento_aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('documento_version_id'); // Acepta una versión específica

            $table->foreign('usuario_id')->references('id')->on('usuarios');
            $table->foreign('documento_version_id')->references('id')->on('documento_versiones');

            $table->timestamp('aceptado_en'); // Fecha exacta
            $table->string('ip_address', 45)->nullable(); // Auditoría
            $table->text('user_agent')->nullable(); // Auditoría
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documento_aceptaciones');
        Schema::dropIfExists('documento_rol');
        Schema::dropIfExists('documento_versiones');
        Schema::dropIfExists('documentos');
    }
};