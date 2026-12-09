<?php

declare(strict_types=1);

namespace App\Traits;

use App\Contracts\OrganigramaActor;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Trait reutilizable de encapsulamiento jerárquico (Row-Level Security) basado en el Organigrama.
 *
 * Permite a cualquier modelo del marco o paquete externo (ej. SimpleDoc: Documento, Expediente, Oficio)
 * filtrar consultas SQL automáticamente al subárbol visible para el usuario autenticado
 * (`WHERE area_id IN (...)`) y validar acceso puntual anti-IDOR (`$modelo->esVisiblePara($usuario)`).
 */
trait AppliesOrganigramaScope
{
    /**
     * Nombre de la columna que referencia el `area_id` propietario del registro.
     * Los modelos pueden sobreescribir este método si su FK tiene otro nombre.
     */
    public function getOrganigramaAreaColumn(): string
    {
        return 'area_id';
    }

    /**
     * Scope Eloquent: limita la consulta a los registros cuyas áreas sean visibles
     * para el usuario según su posición en el organigrama vigente (o una versión dada).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  string|null  $permisoBypass  Permiso RBAC que otorga visibilidad global (null para desactivar bypass).
     * @param  int|null  $versionId  Versión específica del organigrama (null = versión definitiva vigente).
     * @param  string|null  $columnaPropietario  Columna opcional (ej. 'created_by' o 'usuario_id') para incluir registros propios del usuario aunque cambie de área.
     * @return Builder<TModel>
     */
    public function scopeVisiblePara(
        Builder $query,
        Usuario|OrganigramaActor $usuario,
        ?string $permisoBypass = 'organigrama.scope.all',
        ?int $versionId = null,
        ?string $columnaPropietario = null,
        bool $incluirSubarbolParaAdscritos = false
    ): Builder {
        /** @var OrganigramaService $service */
        $service = app(OrganigramaService::class);

        if ($service->usuarioTieneAlcanceGlobal($usuario, $permisoBypass)) {
            return $query;
        }

        $areaIds = $service->obtenerAreasVisiblesParaUsuario($usuario, $versionId, $incluirSubarbolParaAdscritos);
        $qualifiedAreaColumn = $this->qualifyColumn($this->getOrganigramaAreaColumn());
        $actorId = $usuario instanceof OrganigramaActor ? $usuario->organigramaActorId() : $usuario->id;

        if ($areaIds === []) {
            if ($columnaPropietario !== null && $columnaPropietario !== '') {
                return $query->where($this->qualifyColumn($columnaPropietario), $actorId);
            }

            return $query->whereRaw('1 = 0');
        }

        if ($columnaPropietario !== null && $columnaPropietario !== '') {
            $qualifiedOwnerColumn = $this->qualifyColumn($columnaPropietario);

            return $query->where(static function (Builder $sub) use ($qualifiedAreaColumn, $areaIds, $qualifiedOwnerColumn, $actorId): void {
                $sub->whereIn($qualifiedAreaColumn, $areaIds)
                    ->orWhere($qualifiedOwnerColumn, $actorId);
            });
        }

        return $query->whereIn($qualifiedAreaColumn, $areaIds);
    }

    /**
     * Verificación puntual (anti-IDOR) para Policies o Controladores:
     * determina si esta instancia específica es visible para el usuario o actor externo.
     */
    public function esVisiblePara(
        Usuario|OrganigramaActor $usuario,
        ?string $permisoBypass = 'organigrama.scope.all',
        ?int $versionId = null,
        ?string $columnaPropietario = null,
        bool $incluirSubarbolParaAdscritos = false
    ): bool {
        /** @var OrganigramaService $service */
        $service = app(OrganigramaService::class);

        if ($service->usuarioTieneAlcanceGlobal($usuario, $permisoBypass)) {
            return true;
        }

        $actorId = $usuario instanceof OrganigramaActor ? $usuario->organigramaActorId() : $usuario->id;

        if ($columnaPropietario !== null && $columnaPropietario !== '') {
            $ownerValue = $this->getAttribute($columnaPropietario);
            if (is_scalar($ownerValue) && (string) $ownerValue === (string) $actorId) {
                return true;
            }
        }

        $areaValue = $this->getAttribute($this->getOrganigramaAreaColumn());
        if (! is_numeric($areaValue)) {
            return false;
        }

        return $service->usuarioPuedeAccederAArea(
            $usuario,
            (int) $areaValue,
            $permisoBypass,
            $versionId,
            $incluirSubarbolParaAdscritos
        );
    }
}
