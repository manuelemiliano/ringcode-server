<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Contrato ligero para que cualquier modelo de usuario de un paquete externo
 * (incluso alojado en una base de datos independiente) pueda consumir el motor
 * de encapsulamiento jerárquico (`OrganigramaService` y `AppliesOrganigramaScope`)
 * sin acoplarse a `App\Models\Usuario`.
 */
interface OrganigramaActor
{
    /**
     * Identificador único del usuario/actor (usado opcionalmente para `columnaPropietario`).
     */
    public function organigramaActorId(): int|string;

    /**
     * Devuelve las asignaciones activas del actor en su tabla puente o catálogo propio.
     *
     * @return array<int, array{area_id: int, es_titular: bool}>
     */
    public function organigramaAsignacionesActivas(?int $versionId = null): array;

    /**
     * Indica si el actor tiene permiso de alcance global (bypass del encapsulamiento jerárquico).
     */
    public function tieneAlcanceGlobalOrganigrama(?string $permisoBypass = 'organigrama.scope.all'): bool;
}
