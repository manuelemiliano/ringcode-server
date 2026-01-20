<?php

namespace App\Services\External;

use App\Models\Catalogo;

class CatalogoService
{
    /**
     * Obtiene las opciones de un catálogo específico.
     * 
     * @param string $slug La clave interna del catálogo (Ej: SYS_ESTATUS_USUARIO)
     * @return array Lista de opciones con id, etiqueta y valor
     */
    public function getOptions(string $slug): array
    {
        // 1. Buscar al Padre
        $padre = Catalogo::where('catalogo', $slug)->first();

        if (!$padre) {
            return []; // O lanzar excepción controlada
        }

        // 2. Retornar Hijos formateados
        return $padre->hijos()
            ->where('activo', 'true')
            ->orderBy('orden', 'asc')
            ->get(['id', 'etiqueta', 'valor'])
            ->toArray();
    }

    /**
     * Ping simple para verificar estado del servicio.
     * @return string
     */
    public function ping(): string
    {
        return "Pong! El sistema está en línea: " . now();
    }
}