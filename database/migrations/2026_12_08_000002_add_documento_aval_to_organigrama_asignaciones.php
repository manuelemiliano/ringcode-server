<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organigrama_asignaciones', function (Blueprint $table) {
            $table->string('documento_numero', 120)->nullable()->after('activo');
            $table->date('documento_fecha')->nullable()->after('documento_numero');
            $table->string('documento_archivo_path', 500)->nullable()->after('documento_fecha');
            $table->string('documento_archivo_nombre', 255)->nullable()->after('documento_archivo_path');
            $table->string('documento_archivo_sha256', 64)->nullable()->after('documento_archivo_nombre');
        });
    }

    public function down(): void
    {
        Schema::table('organigrama_asignaciones', function (Blueprint $table) {
            $table->dropColumn([
                'documento_numero',
                'documento_fecha',
                'documento_archivo_path',
                'documento_archivo_nombre',
                'documento_archivo_sha256',
            ]);
        });
    }
};
