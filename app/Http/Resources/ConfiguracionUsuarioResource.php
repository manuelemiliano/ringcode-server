<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Crypt;
use App\Models\ConfiguracionSistema;

/**
 * @mixin \App\Models\ConfiguracionUsuario
*/

class ConfiguracionUsuarioResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $valor = $this->valor;
        
        // Verificar si la clave debe ser desencriptada
        if ($this->isEncryptedKey($this->clave)) {
            try {
                $valor = Crypt::decryptString($this->valor);
            } catch (\Exception $e) {
                $valor = null;
            }
        }

        return [
            'id' => $this->id,
            'clave' => $this->clave,
            'valor' => $valor,
            'estatus' => [
                'id' => $this->whenLoaded('estatus', fn() => $this->estatus->id),
                'nombre' => $this->whenLoaded('estatus', fn() => $this->estatus->nombre),
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Determina si una clave debe ser desencriptada
     */
    private function isEncryptedKey(string $key): bool
    {
        /** @var array<int, string>|mixed $encryptedKeys */
        $encryptedKeys = ConfiguracionSistema::getValor('security_pii_fields', []);
        
        if (!is_array($encryptedKeys)) {
            $encryptedKeys = [];
        }
        
        return in_array($key, $encryptedKeys);
    }
}