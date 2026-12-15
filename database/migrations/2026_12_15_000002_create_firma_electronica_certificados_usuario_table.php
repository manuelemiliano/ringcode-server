<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('firma_electronica_certificados_usuario')) {
            Schema::create('firma_electronica_certificados_usuario', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
                $table->string('alias', 120)->nullable();
                $table->string('storage_disk', 40)->default('s3');
                $table->string('storage_path', 255);
                $table->string('archivo_sha256', 64);
                $table->unsignedInteger('archivo_tamano_bytes');
                $table->string('certificado_serie', 128);
                $table->string('certificado_huella_sha256', 64);
                $table->text('certificado_emisor');
                $table->string('certificado_sujeto_nombre', 255)->nullable();
                $table->string('certificado_sujeto_rfc', 20)->nullable();
                $table->string('certificado_sujeto_curp', 25)->nullable();
                $table->string('algoritmo_llave_publica', 40)->nullable();
                $table->timestamp('vigente_desde');
                $table->timestamp('vigente_hasta');
                $table->string('estado_revocacion', 30)->default('no_verificado');
                $table->timestamp('ultima_verificacion_en')->nullable();
                $table->string('detalle_ultima_verificacion', 500)->nullable();
                $table->boolean('es_predeterminado')->default(false);
                $table->boolean('activo')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['usuario_id', 'certificado_serie'], 'fea_cert_usuario_serie_unique');
                $table->index(['usuario_id', 'activo', 'es_predeterminado'], 'fea_cert_usuario_activo_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('firma_electronica_certificados_usuario');
    }
};
