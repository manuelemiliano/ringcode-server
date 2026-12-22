<?php

declare(strict_types=1);

namespace App\Services\Organigrama;

use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;

final class OrganigramaCanonicalHasher
{
    public function __construct(
        private readonly OrganigramaService $organigramaService,
    ) {}

    /**
     * Construye la estructura canónica determinista definida en la Sección 3.3
     * del Contrato Congelado de Correlación I/O.
     *
     * @return array{
     *     schema_version: int,
     *     asignaciones_en_vivo: bool,
     *     dependencias: list<array{
     *         uuid: string,
     *         codigo: string,
     *         siglas: string|null,
     *         nombre: string,
     *         activo: bool
     *     }>,
     *     puestos_cargos: list<array{
     *         uuid: string,
     *         codigo: string,
     *         nombre: string,
     *         nivel_sugerido: int,
     *         activo: bool
     *     }>,
     *     versiones_vigentes: list<array{
     *         uuid: string,
     *         dependencia_uuid: string|null,
     *         numero_version: string,
     *         estado: string,
     *         acta_numero: string|null,
     *         acta_fecha: string|null,
     *         acta_archivo_sha256: string|null,
     *         nodos: list<array{
     *             area_uuid: string,
     *             dependencia_uuid: string,
     *             padre_area_uuid: string|null,
     *             area_sucesora_uuid: string|null,
     *             codigo: string,
     *             siglas: string|null,
     *             nombre: string,
     *             activo: bool,
     *             nivel_jerarquico: int,
     *             tipo_unidad_catalogo: string,
     *             tipo_unidad_etiqueta: string,
     *             tipo_unidad_valor: string,
     *             orden: int
     *         }>,
     *         asignaciones_activas: list<array{
     *             uuid: string,
     *             area_uuid: string,
     *             usuario_uuid: string,
     *             puesto_uuid: string,
     *             es_titular: bool,
     *             fecha_inicio: string|null,
     *             fecha_fin: string|null,
     *             documento_numero: string|null,
     *             documento_fecha: string|null,
     *             documento_archivo_sha256: string|null
     *         }>
     *     }>
     * }
     */
    public function buildCanonical(?bool $asignacionesEnVivo = null): array
    {
        $enVivo = $asignacionesEnVivo ?? $this->organigramaService->asignacionesEnVivoHabilitadas();

        $dependencias = [];
        foreach (Dependencia::query()->get() as $dep) {
            $dependencias[] = [
                'uuid' => (string) ($dep->uuid ?? ''),
                'codigo' => (string) $dep->codigo,
                'siglas' => $dep->siglas !== null ? (string) $dep->siglas : null,
                'nombre' => (string) $dep->nombre,
                'activo' => (bool) $dep->activo,
            ];
        }
        usort($dependencias, static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid']));

        $puestosCargos = [];
        foreach (PuestoCargo::query()->get() as $puesto) {
            $puestosCargos[] = [
                'uuid' => (string) ($puesto->uuid ?? ''),
                'codigo' => (string) $puesto->codigo,
                'nombre' => (string) $puesto->nombre,
                'nivel_sugerido' => (int) $puesto->nivel_sugerido,
                'activo' => (bool) $puesto->activo,
            ];
        }
        usort($puestosCargos, static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid']));

        $versionesModelos = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->where('es_vigente', true)
            ->with([
                'dependencia' => static fn ($q) => $q->withTrashed(),
                'nodos.area' => static fn ($q) => $q->withTrashed(),
                'nodos.area.dependencia' => static fn ($q) => $q->withTrashed(),
                'nodos.area.areaSucesora' => static fn ($q) => $q->withTrashed(),
                'nodos.areaPadre' => static fn ($q) => $q->withTrashed(),
                'nodos.tipoUnidad' => static fn ($q) => $q->withTrashed(),
                'asignaciones' => static fn ($q) => $q
                    ->where('activo', true)
                    ->with([
                        'area' => static fn ($aq) => $aq->withTrashed(),
                        'usuario' => static fn ($uq) => $uq->withTrashed(),
                        'puestoCargo' => static fn ($pq) => $pq->withTrashed(),
                    ]),
            ])
            ->get();

        $versionesVigentes = [];
        foreach ($versionesModelos as $version) {
            $nodos = [];
            /** @var OrganigramaNodo $nodo */
            foreach ($version->nodos as $nodo) {
                $area = $nodo->area;
                $tipoUnidad = $nodo->tipoUnidad;
                $areaDep = $area?->dependencia;
                $areaPadre = $nodo->areaPadre;
                $areaSucesora = $area?->areaSucesora;

                $nodos[] = [
                    'area_uuid' => $area !== null ? (string) ($area->uuid ?? '') : '',
                    'dependencia_uuid' => $areaDep !== null ? (string) ($areaDep->uuid ?? '') : '',
                    'padre_area_uuid' => $areaPadre !== null && $areaPadre->uuid !== null ? (string) $areaPadre->uuid : null,
                    'area_sucesora_uuid' => $areaSucesora !== null && $areaSucesora->uuid !== null ? (string) $areaSucesora->uuid : null,
                    'codigo' => $area !== null ? (string) $area->codigo : '',
                    'siglas' => $area !== null && $area->siglas !== null ? (string) $area->siglas : null,
                    'nombre' => $area !== null ? (string) $area->nombre : '',
                    'activo' => $area !== null && (bool) $area->activo,
                    'nivel_jerarquico' => (int) $nodo->nivel_jerarquico,
                    'tipo_unidad_catalogo' => $tipoUnidad !== null ? (string) $tipoUnidad->catalogo : '',
                    'tipo_unidad_etiqueta' => $tipoUnidad !== null ? (string) $tipoUnidad->etiqueta : '',
                    'tipo_unidad_valor' => $tipoUnidad !== null && $tipoUnidad->valor !== null ? (string) $tipoUnidad->valor : 'normal',
                    'orden' => (int) $nodo->orden,
                ];
            }
            usort($nodos, static fn (array $a, array $b): int => strcmp($a['area_uuid'], $b['area_uuid']));

            $asignacionesActivas = [];
            /** @var OrganigramaAsignacion $asig */
            foreach ($version->asignaciones as $asig) {
                if (! $asig->activo || $asig->deleted_at !== null) {
                    continue;
                }

                $asigArea = $asig->area;
                $asigUsuario = $asig->usuario;
                $asigPuesto = $asig->puestoCargo;

                $asignacionesActivas[] = [
                    'uuid' => (string) ($asig->uuid ?? ''),
                    'area_uuid' => $asigArea !== null ? (string) ($asigArea->uuid ?? '') : '',
                    'usuario_uuid' => $asigUsuario !== null ? (string) ($asigUsuario->uuid ?? '') : '',
                    'puesto_uuid' => $asigPuesto !== null ? (string) ($asigPuesto->uuid ?? '') : '',
                    'es_titular' => (bool) $asig->es_titular,
                    'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d'),
                    'fecha_fin' => $asig->fecha_fin?->format('Y-m-d'),
                    'documento_numero' => $asig->documento_numero !== null ? (string) $asig->documento_numero : null,
                    'documento_fecha' => $asig->documento_fecha?->format('Y-m-d'),
                    'documento_archivo_sha256' => $asig->documento_archivo_sha256 !== null ? (string) $asig->documento_archivo_sha256 : null,
                ];
            }
            usort($asignacionesActivas, static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid']));

            $versionesVigentes[] = [
                'uuid' => (string) ($version->uuid ?? ''),
                'dependencia_uuid' => $version->dependencia?->uuid !== null ? (string) $version->dependencia->uuid : null,
                'numero_version' => (string) $version->numero_version,
                'estado' => (string) $version->estado,
                'acta_numero' => $version->acta_numero !== null ? (string) $version->acta_numero : null,
                'acta_fecha' => $version->acta_fecha?->format('Y-m-d'),
                'acta_archivo_sha256' => $version->acta_archivo_sha256 !== null ? (string) $version->acta_archivo_sha256 : null,
                'nodos' => $nodos,
                'asignaciones_activas' => $asignacionesActivas,
            ];
        }
        usort($versionesVigentes, static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid']));

        return [
            'schema_version' => 1,
            'asignaciones_en_vivo' => $enVivo,
            'dependencias' => $dependencias,
            'puestos_cargos' => $puestosCargos,
            'versiones_vigentes' => $versionesVigentes,
        ];
    }

    /**
     * Calcula el SHA-256 determinista sobre una estructura canónica.
     *
     * @param  array<string, mixed>  $canonical
     */
    public function hashCanonical(array $canonical): string
    {
        return hash(
            'sha256',
            json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Calcula el hash canónico actual del organigrama local, o null si no existe
     * ninguna versión definitiva vigente.
     */
    public function computeCurrentHash(): ?string
    {
        $hayVigentes = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->where('es_vigente', true)
            ->exists();

        if (! $hayVigentes) {
            return null;
        }

        return $this->hashCanonical($this->buildCanonical());
    }

    /**
     * Devuelve el resumen liviano de versiones definitivas vigentes ordenado por UUID.
     *
     * @return list<array{uuid: string, dependencia_uuid: string|null, numero_version: string}>
     */
    public function resumenVersionesVigentes(): array
    {
        $versiones = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->where('es_vigente', true)
            ->with(['dependencia' => static fn ($q) => $q->withTrashed()])
            ->get();

        $resumen = [];
        foreach ($versiones as $version) {
            $resumen[] = [
                'uuid' => (string) ($version->uuid ?? ''),
                'dependencia_uuid' => $version->dependencia?->uuid !== null ? (string) $version->dependencia->uuid : null,
                'numero_version' => (string) $version->numero_version,
            ];
        }

        usort($resumen, static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid']));

        return $resumen;
    }
}
