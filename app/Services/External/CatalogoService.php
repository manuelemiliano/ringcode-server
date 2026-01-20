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
        // 1. Buscar al Padre (Type Narrowing para Nivel 8)
        $padre = Catalogo::where('catalogo', $slug)->first();

        if (!$padre instanceof Catalogo) {
            return []; 
        }

        // 2. Retornar Hijos formateados
        // Larastan ahora entiende que get() devuelve una colección de modelos Catalogo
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
        return "Pong! El sistema está en línea: " . (string) now();
    }
}