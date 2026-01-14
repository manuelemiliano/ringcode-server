<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Catalogo;

class LegalCatalogsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Estatus de Documentos (Versiones)
        $grupoDocStatus = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_ESTATUS_DOC'],
            ['etiqueta' => 'Estatus de Documento', 'activo' => 'true']
        );

        Catalogo::firstOrCreate(['catalogo' => 'DOC_BORRADOR'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Borrador', 'orden' => 1]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_PUBLICADO'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Publicado (Vigente)', 'orden' => 2]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_OBSOLETO'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Obsoleto / Histórico', 'orden' => 3]);

        // 2. Tipos de Documento
        $grupoDocType = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_TIPO_DOC'],
            ['etiqueta' => 'Tipo de Documento', 'activo' => 'true']
        );

        Catalogo::firstOrCreate(['catalogo' => 'DOC_LEGAL'], ['catalogo_id' => $grupoDocType->id, 'etiqueta' => 'Legal (Términos, Privacidad)', 'orden' => 1]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_AVISO'], ['catalogo_id' => $grupoDocType->id, 'etiqueta' => 'Aviso / Notificación', 'orden' => 2]);
    }
}