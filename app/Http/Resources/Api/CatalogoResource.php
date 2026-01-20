<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */public function toArray($request)
    public function toArray(Request $request): array
    {
        return [
            'id_interno' => $this['id'],
            'texto' => $this['etiqueta'],
            'codigo_extra' => $this['valor'] ?? null,
        ];
    }
}
