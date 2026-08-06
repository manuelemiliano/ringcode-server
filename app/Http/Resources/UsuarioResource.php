<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\ConfiguracionUsuarioResource;

/**
 * @mixin \App\Models\Usuario
 */
class UsuarioResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'usuario' => $this->usuario,
            'nombres' => $this->nombres,
            'apellido_paterno' => $this->apellido_paterno,
            'apellido_materno' => $this->apellido_materno,
            'nombre_completo' => trim("{$this->nombres} {$this->apellido_paterno} {$this->apellido_materno}"),
            'correo' => $this->correo,
            'estatus' => [
                'id' => $this->whenLoaded('estatus', fn() => $this->estatus?->id),
                'nombre' => $this->whenLoaded('estatus', fn() => $this->estatus?->nombre),
                'catalogo' => $this->whenLoaded('estatus', fn() => $this->estatus?->catalogo),
            ],
            'email_verified' => !is_null($this->email_verified_at),
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'must_change_password' => (bool) $this->must_change_password,
            'password_changed_at' => $this->password_changed_at?->toISOString(),
            'roles' => $this->whenLoaded('roles', fn() => $this->roles->map(fn($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'permissions' => $role->permissions->map(fn($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                ]),
            ])),
            'configuraciones' => $this->whenLoaded('configuraciones', fn() => 
                ConfiguracionUsuarioResource::collection(
                    $this->configuraciones->where('cat_status', $this->getActivoConfigStatus())
                )
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Obtiene el ID de estatus activo para configuraciones
     */
    private function getActivoConfigStatus(): ?int
    {
        static $activoId = null;
        if ($activoId === null) {
            $activoId = \App\Models\Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        }
        return $activoId;
    }

    /**
     * Estructura de respuesta estandarizada
     */
    public function toResponse($request)
    {
        return response()->json([
            'success' => true,
            'code' => 200,
            'message' => 'Datos de usuario obtenidos exitosamente',
            'data' => [
                'usuario' => $this->resolve($request),
            ],
        ]);
    }
}