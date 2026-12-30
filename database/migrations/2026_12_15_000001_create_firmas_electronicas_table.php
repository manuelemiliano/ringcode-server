<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('firmas_electronicas')) {
            Schema::create('firmas_electronicas', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('contexto', 100)->index();
                $table->string('firmable_type', 191);
                $table->string('firmable_id', 64);
                $table->string('actor_type', 191)->nullable();
                $table->string('actor_id', 64);
                $table->string('modo_firma', 20);
                $table->string('driver', 60);
                $table->string('algoritmo', 30);
                $table->string('hash_documento', 128)->index();
                $table->longText('cadena_original');
                $table->longText('firma_digital');
                $table->string('certificado_serie', 128)->index();
                $table->text('certificado_emisor');
                $table->string('certificado_sujeto_nombre', 255)->nullable();
                $table->string('certificado_sujeto_rfc', 20)->nullable()->index();
                $table->string('certificado_sujeto_curp', 25)->nullable();
                $table->timestamp('certificado_vigente_desde');
                $table->timestamp('certificado_vigente_hasta');
                $table->longText('certificado_pem');
                $table->string('estado_revocacion', 30);
                $table->longText('sello_tiempo_token')->nullable();
                $table->string('sello_tiempo_storage_path', 255)->nullable();
                $table->timestamp('sello_tiempo_en')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->json('metadatos_json')->nullable();
                $table->timestamp('firmado_en');
                $table->timestamps();

                $table->index(['firmable_type', 'firmable_id'], 'fea_firmable_idx');
                $table->index(['contexto', 'firmable_type', 'firmable_id'], 'fea_contexto_firmable_idx');
                $table->index(['actor_type', 'actor_id'], 'fea_actor_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('firmas_electronicas');
    }
};
