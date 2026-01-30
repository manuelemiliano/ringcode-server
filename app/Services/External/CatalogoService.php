<?php

namespace App\Services\External;

use App\Models\Catalogo;

class CatalogoService
{
    /**
     * Obtiene las opciones de un catálogo específico.
     * * @param string $slug La clave interna del catálogo (Ej: SYS_ESTATUS_USUARIO)
     * @return array<int, array{id: int|string, etiqueta: string, valor: mixed}> Lista de opciones formateada
     */
    public function getOptions(string $slug): array
    {
        // 1. Buscar al Padre
        $padre = Catalogo::where('catalogo', $slug)->first();

        if (!$padre instanceof Catalogo) {
            return []; 
        }

        // 2. Obtener colección de hijos
        $hijos = $padre->hijos()
            ->where('activo', 'true')
            ->orderBy('orden', 'asc')
            ->get();

        // 3. Transformación (Mapeo)
        // Usamos ->values()->all() para obtener el array limpio indexado
        $resultado = $hijos->map(function ($catalogo) {
            /** @var Catalogo $catalogo */
            return [
                'id' => $catalogo->id,
                'etiqueta' => (string) ($catalogo->etiqueta ?? ''), // Aseguramos string
                'valor' => $catalogo->valor,
            ];
        })->values()->all();

        // 4. TRUCO NIVEL 9: "Type Assertion"
        // Le decimos a PHPStan: "Confía en mí, $resultado tiene esta estructura exacta"
        /** @var array<int, array{id: int|string, etiqueta: string, valor: mixed}> $resultado */
        
        return $resultado;
    }

    /**
     * Ping simple para verificar estado del servicio.
     * @return string
     */
    public function ping(): string
    {
        return "Pong! El sistema está en línea: " . (string) now();
    }
}