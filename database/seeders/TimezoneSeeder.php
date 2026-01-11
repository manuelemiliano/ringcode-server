<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Catalogo;
use DateTimeZone;

class TimezoneSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Crear el Agrupador Padre
        $grupoTZ = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_ZONA_HORARIA'],
            [
                'catalogo_id' => null,
                'etiqueta'    => 'Zonas Horarias',
                'activo'      => 'true',
                'orden'       => 50
            ]
        );

        // 2. Obtener listado oficial de PHP
        $zonas = DateTimeZone::listIdentifiers();
        $contador = 1;

        foreach ($zonas as $zona) {
            // Filtro opcional: Solo América y Europa para no llenar de basura
            // Si quieres todas, quita este if.
            if (str_starts_with($zona, 'America/') || str_starts_with($zona, 'Europe/') || $zona === 'UTC') {
                
                Catalogo::updateOrCreate(
                    [
                        'catalogo' => 'TZ_' . strtoupper(str_replace(['/', '-'], '_', $zona)), // Slug único
                        'catalogo_id' => $grupoTZ->id
                    ],
                    [
                        'etiqueta' => str_replace('_', ' ', $zona), // Ej: America/Mexico City
                        'valor'    => $zona,                        // Ej: America/Mexico_City (Valor real para PHP)
                        'activo'   => 'true',
                        'orden'    => $contador++
                    ]
                );
            }
        }
    }
}