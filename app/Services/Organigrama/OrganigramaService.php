<?php

declare(strict_types=1);

namespace App\Services\Organigrama;

use App\Contracts\Auth\CredentialVerifier;
use App\Contracts\OrganigramaActor;
use App\Exceptions\OrganigramaInmutableException;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaDelegacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\Permission;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrganigramaService
{
    public const ACTAS_DISK = 's3';
    public const ACTAS_DIR = 'organigrama/actas';

    public function esGestionadoPorSso(): bool
    {
        return config('sso.mode') === 'remote' && config('sso.organigrama_sync') === true;
    }

    public function actasDisk(): string
    {
        $disk = config('organigrama.actas_disk', self::ACTAS_DISK);

        return is_string($disk) && $disk !== '' ? $disk : self::ACTAS_DISK;
    }

    public function actasDir(): string
    {
        $dir = config('organigrama.actas_dir', self::ACTAS_DIR);

        return is_string($dir) && $dir !== '' ? trim($dir, '/') : self::ACTAS_DIR;
    }

    public function nombramientosDir(): string
    {
        $dir = config('organigrama.nombramientos_dir', 'organigrama/nombramientos');

        return is_string($dir) && $dir !== '' ? trim($dir, '/') : 'organigrama/nombramientos';
    }

    /**
     * Indica si está habilitado el Modo Flexible (cambios de personal en vivo sobre la estructura vigente sin nueva Acta ni Nombramiento obligatorio).
     * false = Modo Estricto (exige documento de aval/nombramiento PDF en S3 y borrador tras existir versión definitiva).
     */
    public function asignacionesEnVivoHabilitadas(): bool
    {
        $raw = ConfiguracionSistema::getValor('organigrama_asignaciones_en_vivo', false);

        if (is_bool($raw)) {
            return $raw;
        }
        if (is_string($raw)) {
            return in_array(strtolower(trim($raw)), ['true', '1', 'si', 'yes'], true);
        }

        return (bool) $raw;
    }

    public function actualizarModoAsignaciones(bool $enVivo, Usuario $actor, ?string $password = null): void
    {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, 'config_modo_asignaciones');

        $anterior = $this->asignacionesEnVivoHabilitadas();

        ConfiguracionSistema::updateOrCreate(
            ['clave' => 'organigrama_asignaciones_en_vivo'],
            [
                'valor' => $enVivo ? 'true' : 'false',
                'tipo_dato' => 'boolean',
                'categoria' => 'Organigrama',
                'descripcion' => 'Modo de adscripciones del Organigrama: false = Estricto (exige documento de nombramiento PDF y borrador); true = Flexible (cambios de personal en vivo sobre la estructura vigente).',
            ]
        );

        Cache::forget('sys_config_organigrama_asignaciones_en_vivo');
        Cache::forget('global_site_config');

        $this->registrarAuditoria(
            accion: 'config_modo_asignaciones',
            actor: $actor,
            version: $this->versionVigente(),
            entidadTipo: ConfiguracionSistema::class,
            entidadId: null,
            passwordVerificado: $passwordVerificado,
            datosAnteriores: ['organigrama_asignaciones_en_vivo' => $anterior],
            datosNuevos: ['organigrama_asignaciones_en_vivo' => $enVivo],
            observaciones: $enVivo
                ? 'Activado Modo Flexible: cambios de personal en vivo sobre la estructura vigente.'
                : 'Activado Modo Estricto: cambios de personal requieren documento de nombramiento (PDF) y borrador.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Contrato Público de Consulta (para el Marco y paquetes como SimpleDoc)
    |--------------------------------------------------------------------------
    */

    /**
     * Devuelve la versión definitiva vigente del organigrama (o null si aún no se emite ninguna).
     */
    public function versionVigente(?int $dependenciaId = null): ?OrganigramaVersion
    {
        if ($dependenciaId !== null) {
            $especifica = OrganigramaVersion::query()
                ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
                ->where('es_vigente', true)
                ->where('dependencia_id', $dependenciaId)
                ->latest('emitida_en')
                ->first();

            if ($especifica instanceof OrganigramaVersion) {
                return $especifica;
            }

            return OrganigramaVersion::query()
                ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
                ->where('es_vigente', true)
                ->whereNull('dependencia_id')
                ->latest('emitida_en')
                ->first();
        }

        return OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->where('es_vigente', true)
            ->latest('emitida_en')
            ->first();
    }

    /**
     * Indica si ya existe al menos una versión definitiva (activa o histórica).
     * Cuando es true, toda modificación exige contraseña y se trabaja sobre borrador.
     */
    public function existeVersionDefinitiva(): bool
    {
        return OrganigramaVersion::query()
            ->whereIn('estado', [
                OrganigramaVersion::ESTADO_DEFINITIVA,
                OrganigramaVersion::ESTADO_HISTORICA,
            ])
            ->exists();
    }

    public function requierePasswordParaModificar(): bool
    {
        return $this->existeVersionDefinitiva();
    }

    /**
     * Devuelve el árbol jerárquico de la versión definitiva vigente.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerArbolVigente(?int $dependenciaId = null): array
    {
        $vigente = $this->versionVigente();
        if (! $vigente instanceof OrganigramaVersion) {
            return [];
        }

        return $this->obtenerArbolDeVersion($vigente, $dependenciaId);
    }

    /**
     * Devuelve las áreas pertenecientes a la versión definitiva vigente.
     *
     * @return Collection<int, Area>
     */
    public function areasVigentes(?int $dependenciaId = null): Collection
    {
        $vigente = $this->versionVigente();
        if (! $vigente instanceof OrganigramaVersion) {
            return collect();
        }

        $areaIds = $vigente->nodos()->pluck('area_id');

        $query = Area::query()
            ->with(['dependencia', 'tipoUnidad', 'areaPadre'])
            ->whereIn('id', $areaIds)
            ->where('activo', true)
            ->orderBy('nivel_jerarquico')
            ->orderBy('nombre');

        if ($dependenciaId !== null) {
            $query->where('dependencia_id', $dependenciaId);
        }

        return $query->get();
    }

    /**
     * Obtiene el titular activo de un área en la versión vigente (o en una versión específica).
     *
     * @return array<string, mixed>|null
     */
    public function obtenerTitularDeArea(int $areaId, ?int $versionId = null): ?array
    {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return null;
        }

        /** @var OrganigramaAsignacion|null $asignacion */
        $asignacion = OrganigramaAsignacion::query()
            ->with(['usuario', 'puestoCargo'])
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $areaId)
            ->where('es_titular', true)
            ->where('activo', true)
            ->first();

        if (! $asignacion instanceof OrganigramaAsignacion || ! $asignacion->usuario instanceof Usuario) {
            return null;
        }

        return [
            'asignacion_id' => $asignacion->id,
            'usuario_id' => $asignacion->usuario->id,
            'nombre_completo' => $this->formatearNombreUsuario($asignacion->usuario),
            'correo' => $asignacion->usuario->correo,
            'usuario' => $asignacion->usuario->usuario,
            'puesto_cargo_id' => $asignacion->puesto_cargo_id,
            'puesto' => $asignacion->puestoCargo->nombre ?? '',
            'es_titular' => true,
            'fecha_inicio' => $asignacion->fecha_inicio?->format('Y-m-d'),
            'fecha_fin' => $asignacion->fecha_fin?->format('Y-m-d'),
        ];
    }

    /**
     * Obtiene la cadena de mando ascendente desde un área hasta la raíz en la versión vigente (o indicada).
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerCadenaDeMando(int $areaId, ?int $versionId = null): array
    {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return [];
        }

        $nodos = $version->nodos()
            ->with(['area.dependencia', 'tipoUnidad'])
            ->get()
            ->keyBy('area_id');

        $cadena = [];
        $visitados = [];
        $actualId = $areaId;

        while ($actualId !== null && ! in_array($actualId, $visitados, true)) {
            $visitados[] = $actualId;

            /** @var OrganigramaNodo|null $nodo */
            $nodo = $nodos->get($actualId);
            if (! $nodo instanceof OrganigramaNodo || ! $nodo->area instanceof Area) {
                break;
            }

            $cadena[] = [
                'area_id' => $nodo->area_id,
                'area_padre_id' => $nodo->area_padre_id,
                'codigo' => $nodo->area->codigo,
                'siglas' => $nodo->area->siglas,
                'nombre' => $nodo->area->nombre,
                'dependencia_id' => $nodo->area->dependencia_id,
                'dependencia' => $nodo->area->dependencia->nombre ?? null,
                'nivel_jerarquico' => $nodo->nivel_jerarquico,
                'tipo_unidad' => $nodo->tipoUnidad->etiqueta ?? '',
                'es_staff' => strtolower((string) ($nodo->tipoUnidad->valor ?? 'normal')) === 'staff',
                'titular' => $this->obtenerTitularDeArea($nodo->area_id, $version->id),
            ];

            $actualId = $nodo->area_padre_id;
        }

        return $cadena;
    }

    /**
     * Obtiene las áreas y puestos a los que está adscrito un usuario en la versión vigente (o indicada).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function obtenerAreasDeUsuario(int $usuarioId, ?int $versionId = null): Collection
    {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return collect();
        }

        $asignaciones = OrganigramaAsignacion::query()
            ->with(['area.dependencia', 'area.tipoUnidad', 'puestoCargo'])
            ->where('organigrama_version_id', $version->id)
            ->where('usuario_id', $usuarioId)
            ->where('activo', true)
            ->get();

        /** @var Collection<int, array<string, mixed>> $resultado */
        $resultado = $asignaciones->map(function (OrganigramaAsignacion $asig) use ($version): array {
            return [
                'asignacion_id' => $asig->id,
                'organigrama_version_id' => $version->id,
                'numero_version' => $version->numero_version,
                'area_id' => $asig->area_id,
                'area_codigo' => $asig->area->codigo ?? '',
                'area_siglas' => $asig->area->siglas ?? null,
                'area_nombre' => $asig->area->nombre ?? '',
                'dependencia_id' => $asig->area->dependencia_id ?? null,
                'dependencia_nombre' => $asig->area->dependencia->nombre ?? null,
                'puesto_cargo_id' => $asig->puesto_cargo_id,
                'puesto_nombre' => $asig->puestoCargo->nombre ?? '',
                'es_titular' => $asig->es_titular,
                'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d'),
                'fecha_fin' => $asig->fecha_fin?->format('Y-m-d'),
            ];
        });

        return $resultado;
    }

    /**
     * Obtiene el historial completo de adscripciones de un área (titulares y personal),
     * incluyendo registros cerrados y eliminados lógicamente (SoftDeletes), a través de todas las versiones.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function obtenerHistorialDeArea(int $areaId, bool $soloTitulares = false): Collection
    {
        $query = OrganigramaAsignacion::withTrashed()
            ->with(['usuario', 'puestoCargo', 'version', 'area'])
            ->where('area_id', $areaId)
            ->orderByDesc('activo')
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id');

        if ($soloTitulares) {
            $query->where('es_titular', true);
        }

        /** @var Collection<int, array<string, mixed>> $resultado */
        $resultado = $query->get()->map(function (OrganigramaAsignacion $asig): array {
            return [
                'asignacion_id' => $asig->id,
                'organigrama_version_id' => $asig->organigrama_version_id,
                'numero_version' => $asig->version->numero_version ?? '',
                'estado_version' => $asig->version->estado ?? '',
                'area_id' => $asig->area_id,
                'area_nombre' => $asig->area->nombre ?? '',
                'usuario_id' => $asig->usuario_id,
                'usuario_nombre' => $asig->usuario instanceof Usuario ? $this->formatearNombreUsuario($asig->usuario) : '',
                'usuario_correo' => $asig->usuario->correo ?? '',
                'puesto_cargo_id' => $asig->puesto_cargo_id,
                'puesto_nombre' => $asig->puestoCargo->nombre ?? '',
                'es_titular' => $asig->es_titular,
                'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d'),
                'fecha_fin' => $asig->fecha_fin?->format('Y-m-d'),
                'activo' => $asig->activo && $asig->deleted_at === null,
                'eliminado_en' => $asig->deleted_at?->format('Y-m-d H:i:s'),
            ];
        });

        return $resultado;
    }

    /**
     * Obtiene la trayectoria histórica completa de un usuario (todas las áreas, puestos y niveles por los que ha pasado),
     * incluyendo adscripciones concluidas y eliminadas lógicamente.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function obtenerTrayectoriaDeUsuario(int $usuarioId): Collection
    {
        $asignaciones = OrganigramaAsignacion::withTrashed()
            ->with(['area.dependencia', 'puestoCargo', 'version'])
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id')
            ->get();

        /** @var Collection<int, array<string, mixed>> $resultado */
        $resultado = $asignaciones->map(static function (OrganigramaAsignacion $asig): array {
            return [
                'asignacion_id' => $asig->id,
                'organigrama_version_id' => $asig->organigrama_version_id,
                'numero_version' => $asig->version->numero_version ?? '',
                'area_id' => $asig->area_id,
                'area_codigo' => $asig->area->codigo ?? '',
                'area_nombre' => $asig->area->nombre ?? '',
                'nivel_jerarquico' => $asig->area->nivel_jerarquico ?? null,
                'dependencia_nombre' => $asig->area->dependencia->nombre ?? null,
                'puesto_cargo_id' => $asig->puesto_cargo_id,
                'puesto_nombre' => $asig->puestoCargo->nombre ?? '',
                'es_titular' => $asig->es_titular,
                'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d'),
                'fecha_fin' => $asig->fecha_fin?->format('Y-m-d'),
                'activo' => $asig->activo && $asig->deleted_at === null,
                'eliminado_en' => $asig->deleted_at?->format('Y-m-d H:i:s'),
            ];
        });

        return $resultado;
    }

    /**
     * Devuelve el mapa precalculado de descendientes [area_id => [area_id, ...hijos]] para una versión.
     * Se cachea por versión para resolver consultas de visibilidad en O(1) sin CTEs recursivos.
     *
     * @return array<int, array<int, int>>
     */
    public function obtenerMapaDescendientes(?int $versionId = null): array
    {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return [];
        }

        $cacheKey = "org_descendants_v{$version->id}";

        /** @var array<int, array<int, int>> $mapa */
        $mapa = Cache::remember($cacheKey, 3600, static function () use ($version): array {
            $nodos = $version->nodos()->get(['area_id', 'area_padre_id']);

            /** @var array<int, array<int, int>> $hijosPorPadre */
            $hijosPorPadre = [];
            /** @var array<int, int> $todosIds */
            $todosIds = [];

            foreach ($nodos as $nodo) {
                $todosIds[] = $nodo->area_id;
                if ($nodo->area_padre_id !== null) {
                    $hijosPorPadre[$nodo->area_padre_id][] = $nodo->area_id;
                }
            }

            /** @var array<int, array<int, int>> $descendientes */
            $descendientes = [];
            foreach ($todosIds as $rootId) {
                $resultado = [];
                $cola = [$rootId];
                $visitados = [];

                while ($cola !== []) {
                    $actual = array_shift($cola);
                    if (isset($visitados[$actual])) {
                        continue;
                    }
                    $visitados[$actual] = true;
                    $resultado[] = $actual;

                    foreach ($hijosPorPadre[$actual] ?? [] as $hijoId) {
                        if (! isset($visitados[$hijoId])) {
                            $cola[] = $hijoId;
                        }
                    }
                }

                $descendientes[$rootId] = $resultado;
            }

            return $descendientes;
        });

        return $mapa;
    }

    /**
     * Invalida la caché de subárboles de una versión (al editar nodos o emitir versión definitiva).
     */
    public function limpiarCacheSubarboles(int $versionId): void
    {
        Cache::forget("org_descendants_v{$versionId}");
    }

    /**
     * Devuelve todos los IDs de áreas pertenecientes al subárbol de un área (incluyéndose a sí misma).
     *
     * @return array<int, int>
     */
    public function obtenerSubarbolDeArea(int $areaId, ?int $versionId = null): array
    {
        $mapa = $this->obtenerMapaDescendientes($versionId);

        return $mapa[$areaId] ?? [];
    }

    /**
     * Calcula el conjunto de `area_id` visibles para un usuario nativo o actor de paquete externo (`OrganigramaActor`):
     * - Titular de un área -> su área + todo su subárbol descendente (incluyendo saltos de nivel).
     * - Adscrito sin titularidad -> únicamente su propia área (salvo $incluirSubarbolParaAdscritos = true).
     * - Unidad Staff -> solo su propia unidad (y sub-unidades Staff si existieran), sin heredar ramas hermanas.
     * - Usuario multi-área -> unión de los alcances de todas sus asignaciones activas.
     *
     * @return array<int, int>
     */
    public function obtenerAreasVisiblesParaUsuario(
        int|Usuario|OrganigramaActor $usuario,
        ?int $versionId = null,
        bool $incluirSubarbolParaAdscritos = false
    ): array {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return [];
        }

        /** @var array<int, array{area_id: int, es_titular: bool}> $asignaciones */
        $asignaciones = [];

        if ($usuario instanceof OrganigramaActor) {
            $asignaciones = $usuario->organigramaAsignacionesActivas($version->id);
        } else {
            $usuarioId = $usuario instanceof Usuario ? $usuario->id : $usuario;
            $rows = OrganigramaAsignacion::query()
                ->where('organigrama_version_id', $version->id)
                ->where('usuario_id', $usuarioId)
                ->where('activo', true)
                ->get(['area_id', 'es_titular']);

            foreach ($rows as $row) {
                $asignaciones[] = [
                    'area_id' => $row->area_id,
                    'es_titular' => $row->es_titular,
                ];
            }
        }

        if ($asignaciones === [] && $usuario instanceof OrganigramaActor) {
            return [];
        }

        $mapa = $this->obtenerMapaDescendientes($version->id);
        $visibles = [];

        foreach ($asignaciones as $asig) {
            $areaId = (int) $asig['area_id'];
            $esTitular = (bool) $asig['es_titular'];

            if ($esTitular || $incluirSubarbolParaAdscritos) {
                foreach ($mapa[$areaId] ?? [$areaId] as $idDescendiente) {
                    $visibles[$idDescendiente] = $idDescendiente;
                }
            } else {
                $visibles[$areaId] = $areaId;
            }
        }

        if (! $usuario instanceof OrganigramaActor) {
            $usuarioId = $usuario instanceof Usuario ? $usuario->id : $usuario;
            foreach ($this->obtenerDelegacionesEfectivasDeUsuario($usuarioId, $version->id) as $delegacion) {
                foreach ($delegacion['areas_ids'] as $idDelegado) {
                    $visibles[$idDelegado] = $idDelegado;
                }
            }
        }

        return array_values($visibles);
    }

    /**
     * Verifica si un usuario tiene facultad operativa (por rol propio o por delegación vigente de un titular)
     * para ejecutar una acción (`$permisoSlug`) sobre recursos de un `area_id`.
     */
    public function usuarioPuedeEnArea(
        Usuario|OrganigramaActor $usuario,
        string $permisoSlug,
        int $areaId,
        ?int $versionId = null,
        ?string $permisoBypass = 'organigrama.scope.all'
    ): bool {
        if ($usuario instanceof OrganigramaActor) {
            return $this->usuarioPuedeAccederAArea($usuario, $areaId, $permisoBypass, $versionId);
        }

        if ($this->usuarioTieneAlcanceGlobal($usuario, $permisoBypass) && $usuario->hasPermission($permisoSlug)) {
            return true;
        }

        if ($usuario->hasPermission($permisoSlug) && $this->usuarioPuedeAccederAArea($usuario, $areaId, $permisoBypass, $versionId)) {
            return true;
        }

        foreach ($this->obtenerDelegacionesEfectivasDeUsuario($usuario->id, $versionId) as $delegacion) {
            if (in_array($areaId, $delegacion['areas_ids'], true) && in_array($permisoSlug, $delegacion['permisos'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indica si un usuario o actor externo cuenta con permiso de alcance global (bypass de encapsulamiento jerárquico).
     */
    public function usuarioTieneAlcanceGlobal(Usuario|OrganigramaActor $usuario, ?string $permisoBypass = 'organigrama.scope.all'): bool
    {
        if ($usuario instanceof OrganigramaActor) {
            return $usuario->tieneAlcanceGlobalOrganigrama($permisoBypass);
        }

        return $permisoBypass !== null && $permisoBypass !== '' && $usuario->hasPermission($permisoBypass);
    }

    /**
     * Verifica si un usuario o actor externo tiene permiso jerárquico para acceder a recursos de un `area_id` específico.
     */
    public function usuarioPuedeAccederAArea(
        Usuario|OrganigramaActor $usuario,
        int $areaId,
        ?string $permisoBypass = 'organigrama.scope.all',
        ?int $versionId = null,
        bool $incluirSubarbolParaAdscritos = false
    ): bool {
        if ($this->usuarioTieneAlcanceGlobal($usuario, $permisoBypass)) {
            return true;
        }

        return in_array($areaId, $this->obtenerAreasVisiblesParaUsuario($usuario, $versionId, $incluirSubarbolParaAdscritos), true);
    }

    /**
     * Determina si un usuario ($superiorId) ejerce mando jerárquico sobre otro ($subordinadoId)
     * en la versión vigente (o indicada).
     */
    public function usuarioEsSuperiorDe(int $superiorId, int $subordinadoId, ?int $versionId = null): bool
    {
        if ($superiorId === $subordinadoId) {
            return false;
        }

        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return false;
        }

        $asigsSuperior = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('usuario_id', $superiorId)
            ->where('es_titular', true)
            ->where('activo', true)
            ->get(['area_id']);

        if ($asigsSuperior->isEmpty()) {
            return false;
        }

        $asigsSub = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('usuario_id', $subordinadoId)
            ->where('activo', true)
            ->get(['area_id', 'es_titular']);

        if ($asigsSub->isEmpty()) {
            return false;
        }

        $mapa = $this->obtenerMapaDescendientes($version->id);

        foreach ($asigsSuperior as $sup) {
            $subarbol = $mapa[$sup->area_id] ?? [$sup->area_id];
            foreach ($asigsSub as $sub) {
                if (! in_array($sub->area_id, $subarbol, true)) {
                    continue;
                }
                // Si están en la misma área, solo es superior si el subordinado no es titular
                if ($sub->area_id === $sup->area_id && $sub->es_titular) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Devuelve el árbol jerárquico anidado de cualquier versión (borrador, definitiva o histórica).
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerArbolDeVersion(OrganigramaVersion $version, ?int $dependenciaId = null): array
    {
        $planos = $this->obtenerNodosPlanosParaDiagrama($version, $dependenciaId);
        /** @var array<int, array<string, mixed>> $porId */
        $porId = [];

        foreach ($planos as $nodo) {
            $areaIdKey = is_int($nodo['area_id'] ?? null) ? $nodo['area_id'] : 0;
            $nodo['hijos'] = [];
            $porId[$areaIdKey] = $nodo;
        }

        $raices = [];
        foreach ($porId as $areaId => $nodo) {
            $padreId = is_int($nodo['area_padre_id'] ?? null) ? $nodo['area_padre_id'] : null;
            if ($padreId !== null && isset($porId[$padreId])) {
                /** @var array<int, array<string, mixed>> $hijosPadre */
                $hijosPadre = is_array($porId[$padreId]['hijos'] ?? null) ? $porId[$padreId]['hijos'] : [];
                $hijosPadre[] = &$porId[$areaId];
                $porId[$padreId]['hijos'] = $hijosPadre;
            } else {
                $raices[] = &$porId[$areaId];
            }
        }

        return $raices;
    }

    /**
     * Devuelve los nodos planos listos para `d3-org-chart` (incluyendo titular y conteo de personal).
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerNodosPlanosParaDiagrama(OrganigramaVersion $version, ?int $dependenciaId = null): array
    {
        $nodosQuery = $version->nodos()
            ->with(['area.dependencia', 'tipoUnidad'])
            ->orderBy('nivel_jerarquico')
            ->orderBy('orden')
            ->orderBy('id');

        $nodos = $nodosQuery->get();

        if ($dependenciaId !== null) {
            $nodos = $nodos->filter(static fn (OrganigramaNodo $n): bool => $n->area !== null && $n->area->dependencia_id === $dependenciaId)->values();
        }

        $asignacionesPorArea = OrganigramaAsignacion::query()
            ->with(['usuario', 'puestoCargo'])
            ->where('organigrama_version_id', $version->id)
            ->where('activo', true)
            ->get()
            ->groupBy('area_id');

        $titularUserIds = $asignacionesPorArea
            ->map(static fn (Collection $asigs): mixed => $asigs->firstWhere('es_titular', true)?->usuario_id)
            ->filter(static fn (mixed $id): bool => is_int($id))
            ->unique()
            ->values()
            ->all();

        $avataresPorUsuario = [];
        if ($titularUserIds !== []) {
            $idCfgActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
            if ($idCfgActivo !== null) {
                /** @var array<int, mixed> $rows */
                $rows = ConfiguracionUsuario::query()
                    ->whereIn('usuario_id', $titularUserIds)
                    ->where('clave', 'avatar')
                    ->where('cat_status', $idCfgActivo)
                    ->pluck('valor', 'usuario_id')
                    ->all();
                foreach ($rows as $uid => $path) {
                    if (is_string($path) && trim($path) !== '') {
                        $avataresPorUsuario[(int) $uid] = Storage::url($path);
                    }
                }
            }
        }
        $avatarGenericoUrl = asset('assets/media/avatars/blank.png');

        $nodosIdsPresentes = $nodos->pluck('area_id')->all();

        return $nodos->map(function (OrganigramaNodo $nodo) use ($asignacionesPorArea, $nodosIdsPresentes, $avataresPorUsuario, $avatarGenericoUrl): array {
            $area = $nodo->area;
            $tipo = $nodo->tipoUnidad;
            $asigs = $asignacionesPorArea->get($nodo->area_id, collect());
            /** @var OrganigramaAsignacion|null $titularAsig */
            $titularAsig = $asigs->firstWhere('es_titular', true);

            $padreId = $nodo->area_padre_id;
            if ($padreId !== null && ! in_array($padreId, $nodosIdsPresentes, true)) {
                $padreId = null;
            }

            $titular = null;
            if ($titularAsig instanceof OrganigramaAsignacion && $titularAsig->usuario instanceof Usuario) {
                $titular = [
                    'asignacion_id' => $titularAsig->id,
                    'usuario_id' => $titularAsig->usuario->id,
                    'nombre_completo' => $this->formatearNombreUsuario($titularAsig->usuario),
                    'correo' => $titularAsig->usuario->correo,
                    'avatar_url' => $avataresPorUsuario[$titularAsig->usuario->id] ?? $avatarGenericoUrl,
                    'puesto_cargo_id' => $titularAsig->puesto_cargo_id,
                    'puesto' => $titularAsig->puestoCargo->nombre ?? '',
                ];
            }

            return [
                'id' => (string) $nodo->area_id,
                'parentId' => $padreId !== null ? (string) $padreId : null,
                'nodo_id' => $nodo->id,
                'area_id' => $nodo->area_id,
                'area_padre_id' => $padreId,
                'dependencia_id' => $area->dependencia_id ?? null,
                'dependencia_nombre' => $area->dependencia->nombre ?? '',
                'dependencia_siglas' => $area->dependencia->siglas ?? '',
                'codigo' => $area->codigo ?? '',
                'siglas' => $area->siglas ?? '',
                'nombre' => $area->nombre ?? '',
                'nivel_jerarquico' => $nodo->nivel_jerarquico,
                'tipo_unidad_id' => $nodo->tipo_unidad_id,
                'tipo_unidad' => $tipo->etiqueta ?? '',
                'es_staff' => strtolower((string) ($tipo->valor ?? 'normal')) === 'staff',
                'orden' => $nodo->orden,
                'titular' => $titular,
                'total_asignaciones' => $asigs->count(),
            ];
        })->values()->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Gestión de Versiones (Borrador → Definitiva Inmutable)
    |--------------------------------------------------------------------------
    */

    /**
     * Obtiene el borrador activo o crea uno nuevo (clonando la versión base o la definitiva vigente si existe).
     */
    public function obtenerOCrearBorradorActivo(?Usuario $actor = null, ?OrganigramaVersion $versionBase = null, ?int $dependenciaId = null): OrganigramaVersion
    {
        $borradorQuery = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_BORRADOR);

        if ($dependenciaId !== null) {
            $borradorQuery->where('dependencia_id', $dependenciaId);
        }

        /** @var OrganigramaVersion|null $borrador */
        $borrador = $borradorQuery
            ->latest('id')
            ->first();

        if ($borrador instanceof OrganigramaVersion) {
            return $borrador;
        }

        return DB::transaction(function () use ($actor, $versionBase, $dependenciaId): OrganigramaVersion {
            $numeroVersion = $this->calcularSiguienteNumeroBorrador();

            $payload = [
                'numero_version' => $numeroVersion,
                'estado' => OrganigramaVersion::ESTADO_BORRADOR,
                'es_vigente' => false,
                'creada_por' => $actor?->id,
            ];

            if ($dependenciaId !== null) {
                $payload['dependencia_id'] = $dependenciaId;
            }

            $borrador = OrganigramaVersion::create($payload);

            $origen = $versionBase ?? $this->versionVigente($dependenciaId);
            if ($origen instanceof OrganigramaVersion) {
                foreach ($origen->nodos()->orderBy('nivel_jerarquico')->orderBy('orden')->get() as $nodo) {
                    OrganigramaNodo::create([
                        'organigrama_version_id' => $borrador->id,
                        'area_id' => $nodo->area_id,
                        'area_padre_id' => $nodo->area_padre_id,
                        'nivel_jerarquico' => $nodo->nivel_jerarquico,
                        'tipo_unidad_id' => $nodo->tipo_unidad_id,
                        'orden' => $nodo->orden,
                    ]);
                }

                foreach ($origen->asignaciones()->where('activo', true)->get() as $asig) {
                    OrganigramaAsignacion::create([
                        'organigrama_version_id' => $borrador->id,
                        'area_id' => $asig->area_id,
                        'usuario_id' => $asig->usuario_id,
                        'puesto_cargo_id' => $asig->puesto_cargo_id,
                        'es_titular' => $asig->es_titular,
                        'fecha_inicio' => $asig->fecha_inicio,
                        'fecha_fin' => $asig->fecha_fin,
                        'activo' => true,
                    ]);
                }
            } else {
                // Si no hay versión definitiva pero ya existen áreas activas, las incorporamos al borrador inicial
                $areasQuery = Area::query()->where('activo', true)->orderBy('nivel_jerarquico')->orderBy('id');
                if ($dependenciaId !== null) {
                    $areasQuery->where('dependencia_id', $dependenciaId);
                }
                $areas = $areasQuery->get();
                foreach ($areas as $idx => $area) {
                    OrganigramaNodo::create([
                        'organigrama_version_id' => $borrador->id,
                        'area_id' => $area->id,
                        'area_padre_id' => $area->area_padre_id,
                        'nivel_jerarquico' => max(1, $area->nivel_jerarquico),
                        'tipo_unidad_id' => $area->tipo_unidad_id,
                        'orden' => $idx + 1,
                    ]);
                }
            }

            $this->registrarAuditoria(
                accion: 'version_borrador_creada',
                actor: $actor,
                version: $borrador,
                entidadTipo: OrganigramaVersion::class,
                entidadId: $borrador->id,
                passwordVerificado: false,
                datosNuevos: [
                    'numero_version' => $borrador->numero_version,
                    'clonada_de' => $origen?->numero_version,
                ],
                observaciones: $origen instanceof OrganigramaVersion
                    ? "Borrador {$borrador->numero_version} creado a partir de la versión {$origen->numero_version}."
                    : "Borrador inicial {$borrador->numero_version} creado."
            );

            return $borrador;
        });
    }

    /**
     * Emite una versión definitiva inmutable a partir de un borrador, exigiendo Acta (PDF + SHA-256) y contraseña.
     *
     * @param  array{acta_numero: string, acta_fecha: string, observaciones?: string|null}  $datosActa
     */
    public function emitirVersionDefinitiva(
        OrganigramaVersion $borrador,
        array $datosActa,
        UploadedFile $actaPdf,
        Usuario $actor,
        string $password
    ): OrganigramaVersion {
        if (! $borrador->esBorrador()) {
            throw new OrganigramaInmutableException(
                "Solo se puede emitir una versión definitiva a partir de un borrador. La versión {$borrador->numero_version} está en estado '{$borrador->estado}'."
            );
        }

        // Siempre exige verificación de contraseña
        $this->verificarPassword($actor, $password, $borrador, 'version_definitiva_emitida');

        if ($borrador->nodos()->count() === 0) {
            throw ValidationException::withMessages([
                'version' => ['No es posible emitir una versión definitiva sin al menos un área registrada en el organigrama.'],
            ]);
        }

        $realPath = $actaPdf->getRealPath();
        $rawBytes = $actaPdf->get();
        $bytes = is_string($rawBytes) ? $rawBytes : '';
        $actaSha256 = is_string($realPath) && file_exists($realPath)
            ? (hash_file('sha256', $realPath) ?: hash('sha256', $bytes))
            : hash('sha256', $bytes);

        $numeroDefinitivo = $this->calcularSiguienteNumeroDefinitivo();
        $nombreSeguro = sprintf(
            'acta_v%s_%s.pdf',
            str_replace('.', '_', $numeroDefinitivo),
            now()->format('Ymd_His')
        );
        $rutaActa = Storage::disk($this->actasDisk())->putFileAs(
            $this->actasDir(),
            $actaPdf,
            $nombreSeguro,
            ['visibility' => 'private']
        );

        if (! is_string($rutaActa) || $rutaActa === '') {
            throw ValidationException::withMessages([
                'acta_pdf' => ['No se pudo almacenar el archivo PDF del Acta en el almacenamiento distribuido (S3).'],
            ]);
        }

        return DB::transaction(function () use (
            $borrador,
            $datosActa,
            $actaPdf,
            $actaSha256,
            $rutaActa,
            $numeroDefinitivo,
            $actor
        ): OrganigramaVersion {
            $vigenteAnterior = $this->versionVigente();

            if ($vigenteAnterior instanceof OrganigramaVersion && $vigenteAnterior->id !== $borrador->id) {
                $vigenteAnterior->estado = OrganigramaVersion::ESTADO_HISTORICA;
                $vigenteAnterior->es_vigente = false;
                $vigenteAnterior->save();
            }

            $nodosPlanos = $this->obtenerNodosPlanosParaDiagrama($borrador);
            $asignaciones = $borrador->asignaciones()
                ->with(['usuario', 'puestoCargo', 'area'])
                ->where('activo', true)
                ->get()
                ->map(fn (OrganigramaAsignacion $asig): array => [
                    'area_id' => $asig->area_id,
                    'area_codigo' => $asig->area->codigo ?? '',
                    'usuario_id' => $asig->usuario_id,
                    'usuario_nombre' => $asig->usuario instanceof Usuario ? $this->formatearNombreUsuario($asig->usuario) : '',
                    'usuario_correo' => $asig->usuario->correo ?? '',
                    'puesto_cargo_id' => $asig->puesto_cargo_id,
                    'puesto_nombre' => $asig->puestoCargo->nombre ?? '',
                    'es_titular' => $asig->es_titular,
                    'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d'),
                    'fecha_fin' => $asig->fecha_fin?->format('Y-m-d'),
                ])
                ->values()
                ->all();

            $emitidaEn = now();
            $snapshot = [
                'numero_version' => $numeroDefinitivo,
                'acta_numero' => $datosActa['acta_numero'],
                'acta_fecha' => $datosActa['acta_fecha'],
                'acta_archivo_sha256' => $actaSha256,
                'emitida_por' => $actor->id,
                'emitida_por_nombre' => $this->formatearNombreUsuario($actor),
                'emitida_en' => $emitidaEn->toIso8601String(),
                'nodos' => $nodosPlanos,
                'asignaciones' => $asignaciones,
            ];

            $snapshotJsonString = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $snapshotHash = hash('sha256', $snapshotJsonString);

            $numeroBorradorPrevio = $borrador->numero_version;

            $borrador->numero_version = $numeroDefinitivo;
            $borrador->estado = OrganigramaVersion::ESTADO_DEFINITIVA;
            $borrador->es_vigente = true;
            $borrador->acta_numero = $datosActa['acta_numero'];
            $borrador->acta_fecha = \Illuminate\Support\Carbon::parse($datosActa['acta_fecha']);
            $borrador->acta_archivo_path = $rutaActa;
            $borrador->acta_archivo_nombre = $actaPdf->getClientOriginalName();
            $borrador->acta_archivo_sha256 = $actaSha256;
            $borrador->snapshot_json = $snapshot;
            $borrador->hash_sha256 = $snapshotHash;
            $borrador->observaciones = $datosActa['observaciones'] ?? null;
            $borrador->emitida_por = $actor->id;
            $borrador->emitida_en = $emitidaEn;
            $borrador->save();

            // Sincronizar tabla maestra de áreas con la jerarquía recién oficializada
            foreach ($borrador->nodos as $nodo) {
                Area::where('id', $nodo->area_id)->update([
                    'area_padre_id' => $nodo->area_padre_id,
                    'nivel_jerarquico' => $nodo->nivel_jerarquico,
                    'tipo_unidad_id' => $nodo->tipo_unidad_id,
                ]);
            }

            $this->registrarAuditoria(
                accion: 'version_definitiva_emitida',
                actor: $actor,
                version: $borrador,
                entidadTipo: OrganigramaVersion::class,
                entidadId: $borrador->id,
                passwordVerificado: true,
                datosAnteriores: [
                    'borrador_origen' => $numeroBorradorPrevio,
                    'vigente_anterior' => $vigenteAnterior?->numero_version,
                ],
                datosNuevos: [
                    'numero_version' => $borrador->numero_version,
                    'acta_numero' => $borrador->acta_numero,
                    'acta_fecha' => $datosActa['acta_fecha'],
                    'acta_archivo_sha256' => $actaSha256,
                    'hash_sha256' => $snapshotHash,
                    'total_nodos' => count($nodosPlanos),
                ],
                observaciones: $datosActa['observaciones'] ?? "Versión definitiva {$borrador->numero_version} emitida oficialmente."
            );

            $this->limpiarCacheSubarboles($borrador->id);
            if ($vigenteAnterior instanceof OrganigramaVersion) {
                $this->limpiarCacheSubarboles($vigenteAnterior->id);
            }

            return $borrador->fresh() ?? $borrador;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Mutaciones Controladas (Dependencias, Áreas, Nodos y Asignaciones)
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $data
     */
    public function guardarDependencia(
        array $data,
        Usuario $actor,
        ?Dependencia $dependencia = null,
        ?string $password = null
    ): Dependencia {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, $dependencia ? 'dependencia_actualizada' : 'dependencia_creada');

        return DB::transaction(function () use ($data, $actor, $dependencia, $passwordVerificado): Dependencia {
            $esEdicion = $dependencia instanceof Dependencia;
            $antes = $esEdicion ? $dependencia->only(['codigo', 'siglas', 'nombre', 'activo']) : null;

            $payload = [
                'codigo' => trim($this->toString($data['codigo'] ?? '')),
                'siglas' => isset($data['siglas']) && $this->toString($data['siglas']) !== '' ? trim($this->toString($data['siglas'])) : null,
                'nombre' => trim($this->toString($data['nombre'] ?? '')),
                'activo' => array_key_exists('activo', $data) ? (bool) $data['activo'] : true,
            ];

            if ($esEdicion) {
                $dependencia->update($payload);
                $modelo = $dependencia->fresh() ?? $dependencia;
            } else {
                $modelo = Dependencia::create($payload);
            }

            $this->registrarAuditoria(
                accion: $esEdicion ? 'dependencia_actualizada' : 'dependencia_creada',
                actor: $actor,
                version: null,
                entidadTipo: Dependencia::class,
                entidadId: $modelo->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                datosNuevos: $modelo->only(['codigo', 'siglas', 'nombre', 'activo'])
            );

            return $modelo;
        });
    }

    public function eliminarDependencia(Dependencia $dependencia, Usuario $actor, ?string $password = null): void
    {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, 'dependencia_eliminada');

        if ($dependencia->areas()->exists()) {
            throw ValidationException::withMessages([
                'dependencia' => ['No se puede eliminar la dependencia porque tiene áreas asociadas.'],
            ]);
        }

        DB::transaction(function () use ($dependencia, $actor, $passwordVerificado): void {
            $antes = $dependencia->only(['id', 'codigo', 'siglas', 'nombre']);
            $dependencia->delete();

            $this->registrarAuditoria(
                accion: 'dependencia_eliminada',
                actor: $actor,
                version: null,
                entidadTipo: Dependencia::class,
                entidadId: $dependencia->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes
            );
        });
    }

    /**
     * Crea o actualiza un Área y su correspondiente nodo en la versión borrador activa.
     * Si ya existe una versión definitiva, exige contraseña y trabaja estrictamente sobre borrador.
     *
     * @param  array<string, mixed>  $data
     */
    public function guardarArea(
        array $data,
        Usuario $actor,
        ?Area $area = null,
        ?string $password = null,
        ?OrganigramaVersion $borradorObjetivo = null
    ): Area {
        $existeDefinitiva = $this->existeVersionDefinitiva();
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, $area ? 'area_actualizada' : 'area_creada');

        $areaPadreId = isset($data['area_padre_id']) && $data['area_padre_id'] !== '' ? $this->toInt($data['area_padre_id']) : null;
        $nivelJerarquico = max(1, $this->toInt($data['nivel_jerarquico'] ?? 1));
        $tipoUnidadId = $this->toInt($data['tipo_unidad_id'] ?? 0);
        $dependenciaId = $this->toInt($data['dependencia_id'] ?? 0);

        return DB::transaction(function () use (
            $data,
            $actor,
            $area,
            $existeDefinitiva,
            $passwordVerificado,
            $areaPadreId,
            $nivelJerarquico,
            $tipoUnidadId,
            $dependenciaId,
            $borradorObjetivo
        ): Area {
            $borrador = ($borradorObjetivo instanceof OrganigramaVersion && $borradorObjetivo->esBorrador())
                ? $borradorObjetivo
                : $this->obtenerOCrearBorradorActivo($actor);

            if ($area instanceof Area) {
                $this->validarSinCicloJerarquico($borrador, $area->id, $areaPadreId);
            }

            $esEdicion = $area instanceof Area;
            $antes = $esEdicion ? $area->only([
                'dependencia_id', 'area_padre_id', 'tipo_unidad_id',
                'nivel_jerarquico', 'codigo', 'siglas', 'nombre', 'activo',
            ]) : null;

            $payloadArea = [
                'dependencia_id' => $dependenciaId,
                'tipo_unidad_id' => $tipoUnidadId,
                'codigo' => trim($this->toString($data['codigo'] ?? '')),
                'siglas' => isset($data['siglas']) && $this->toString($data['siglas']) !== '' ? trim($this->toString($data['siglas'])) : null,
                'nombre' => trim($this->toString($data['nombre'] ?? '')),
                'activo' => array_key_exists('activo', $data) ? (bool) $data['activo'] : true,
            ];

            if (! $existeDefinitiva || ! $esEdicion) {
                $payloadArea['area_padre_id'] = $areaPadreId;
                $payloadArea['nivel_jerarquico'] = $nivelJerarquico;
            }

            if ($esEdicion) {
                $area->update($payloadArea);
                $modelo = $area->fresh() ?? $area;
            } else {
                $modelo = Area::create($payloadArea);
            }

            // Actualizar o crear nodo en el borrador activo (sin tocar nunca versiones definitivas)
            $maxOrden = $borrador->nodos()->max('orden');
            $ordenDefault = is_numeric($maxOrden) ? ((int) $maxOrden + 1) : 1;
            $orden = isset($data['orden']) ? $this->toInt($data['orden']) : $ordenDefault;

            OrganigramaNodo::updateOrCreate(
                [
                    'organigrama_version_id' => $borrador->id,
                    'area_id' => $modelo->id,
                ],
                [
                    'area_padre_id' => $areaPadreId,
                    'nivel_jerarquico' => $nivelJerarquico,
                    'tipo_unidad_id' => $tipoUnidadId,
                    'orden' => $orden,
                ]
            );

            // Si viene titular en el mismo formulario (alta/edición directa desde tarjeta del organigrama)
            if (! empty($data['titular_usuario_id']) && ! empty($data['titular_puesto_cargo_id'])) {
                $this->sincronizarTitularEnBorrador(
                    borrador: $borrador,
                    areaId: $modelo->id,
                    usuarioId: $this->toInt($data['titular_usuario_id']),
                    puestoCargoId: $this->toInt($data['titular_puesto_cargo_id']),
                );
            }

            $this->registrarAuditoria(
                accion: $esEdicion ? 'area_actualizada' : 'area_creada',
                actor: $actor,
                version: $borrador,
                entidadTipo: Area::class,
                entidadId: $modelo->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                datosNuevos: [
                    'area_id' => $modelo->id,
                    'codigo' => $modelo->codigo,
                    'nombre' => $modelo->nombre,
                    'area_padre_id' => $areaPadreId,
                    'nivel_jerarquico' => $nivelJerarquico,
                    'tipo_unidad_id' => $tipoUnidadId,
                    'borrador_version' => $borrador->numero_version,
                ]
            );

            $this->limpiarCacheSubarboles($borrador->id);

            return $modelo;
        });
    }

    public function eliminarArea(Area $area, Usuario $actor, ?string $password = null): void
    {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, 'area_eliminada');

        DB::transaction(function () use ($area, $actor, $passwordVerificado): void {
            $borrador = $this->obtenerOCrearBorradorActivo($actor);

            // Verificar que no tenga hijos en el borrador activo
            $tieneHijos = OrganigramaNodo::query()
                ->where('organigrama_version_id', $borrador->id)
                ->where('area_padre_id', $area->id)
                ->exists();

            if ($tieneHijos) {
                throw ValidationException::withMessages([
                    'area' => ['No se puede eliminar el área porque tiene áreas subordinadas en el borrador actual. Reasígnelas primero.'],
                ]);
            }

            OrganigramaNodo::query()
                ->where('organigrama_version_id', $borrador->id)
                ->where('area_id', $area->id)
                ->delete();

            OrganigramaAsignacion::query()
                ->where('organigrama_version_id', $borrador->id)
                ->where('area_id', $area->id)
                ->delete();

            $referenciadaEnInmutables = OrganigramaNodo::query()
                ->where('area_id', $area->id)
                ->whereHas('version', static fn ($q) => $q->where('estado', '!=', OrganigramaVersion::ESTADO_BORRADOR))
                ->exists();

            $antes = $area->only(['id', 'codigo', 'nombre', 'dependencia_id']);

            if (! $referenciadaEnInmutables) {
                $area->delete();
            }

            $this->registrarAuditoria(
                accion: 'area_eliminada',
                actor: $actor,
                version: $borrador,
                entidadTipo: Area::class,
                entidadId: $area->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                observaciones: $referenciadaEnInmutables
                    ? 'Removida del borrador activo (conservada en catálogo por referencia en versiones históricas/definitivas).'
                    : 'Eliminada del borrador y del catálogo de áreas.'
            );

            $this->limpiarCacheSubarboles($borrador->id);
        });
    }

    /**
     * Crea o actualiza una adscripción de usuario a un área y puesto.
     * - Modo Flexible (organigrama_asignaciones_en_vivo = true): aplica en vivo sobre la versión definitiva vigente (o borrador inicial) sin exigir documento de nombramiento.
     * - Modo Estricto (organigrama_asignaciones_en_vivo = false): trabaja sobre borrador y, tras existir versión definitiva, exige documento PDF que avale el cambio (ej. Nombramiento) guardado en S3 con SHA-256.
     *
     * @param  array<string, mixed>  $data
     */
    public function guardarAsignacion(
        array $data,
        Usuario $actor,
        ?OrganigramaAsignacion $asignacion = null,
        ?string $password = null,
        ?UploadedFile $documentoPdf = null
    ): OrganigramaAsignacion {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, $asignacion ? 'asignacion_actualizada' : 'asignacion_creada');
        $enVivo = $this->asignacionesEnVivoHabilitadas();
        $existeDefinitiva = $this->existeVersionDefinitiva();

        // En Modo Estricto (tras existir versión definitiva), es obligatorio adjuntar el documento PDF que avale el cambio (Nombramiento/Oficio)
        if (! $enVivo && $existeDefinitiva) {
            $tienePrevio = $asignacion instanceof OrganigramaAsignacion && ! empty($asignacion->documento_archivo_path);
            if (! $documentoPdf instanceof UploadedFile && ! $tienePrevio) {
                throw ValidationException::withMessages([
                    'documento_pdf' => ['En modo estricto es obligatorio adjuntar el documento PDF que avala el cambio de adscripción (por ejemplo, Nombramiento u Oficio).'],
                ]);
            }
            $docNumero = trim($this->toString($data['documento_numero'] ?? ($asignacion->documento_numero ?? '')));
            if ($docNumero === '') {
                throw ValidationException::withMessages([
                    'documento_numero' => ['En modo estricto debes indicar el número o folio del documento que avala la asignación.'],
                ]);
            }
        }

        // Subir documento de aval / nombramiento a S3 (si se proporcionó)
        $docMeta = [];
        if ($documentoPdf instanceof UploadedFile) {
            $realPath = $documentoPdf->getRealPath();
            $rawBytes = $documentoPdf->get();
            $bytes = is_string($rawBytes) ? $rawBytes : '';
            $docSha256 = is_string($realPath) && file_exists($realPath)
                ? (hash_file('sha256', $realPath) ?: hash('sha256', $bytes))
                : hash('sha256', $bytes);

            $nombreSeguro = sprintf('nombramiento_%s_%s.pdf', now()->format('Ymd_His'), substr($docSha256, 0, 8));
            $rutaDoc = Storage::disk($this->actasDisk())->putFileAs(
                $this->nombramientosDir(),
                $documentoPdf,
                $nombreSeguro,
                ['visibility' => 'private']
            );

            if (! is_string($rutaDoc) || $rutaDoc === '') {
                throw ValidationException::withMessages([
                    'documento_pdf' => ['No se pudo almacenar el documento de aval en el almacenamiento distribuido (S3).'],
                ]);
            }

            $docMeta = [
                'documento_archivo_path' => $rutaDoc,
                'documento_archivo_nombre' => $documentoPdf->getClientOriginalName(),
                'documento_archivo_sha256' => $docSha256,
            ];
        }

        return DB::transaction(function () use ($data, $actor, $asignacion, $passwordVerificado, $enVivo, $docMeta): OrganigramaAsignacion {
            $vigente = $enVivo ? $this->versionVigente() : null;
            $versionObjetivo = $vigente ?? $this->obtenerOCrearBorradorActivo($actor);

            if ($asignacion instanceof OrganigramaAsignacion && $asignacion->organigrama_version_id !== $versionObjetivo->id) {
                $versionAsig = OrganigramaVersion::find($asignacion->organigrama_version_id);
                if ($versionAsig !== null && ($versionAsig->esHistorica() || (! $enVivo && $versionAsig->esDefinitiva()))) {
                    throw new OrganigramaInmutableException(
                        "La asignación pertenece a la versión inmutable {$versionAsig->numero_version}. Edite las asignaciones desde la versión {$versionObjetivo->numero_version}."
                    );
                }
            }

            $esEdicion = $asignacion instanceof OrganigramaAsignacion;
            $antes = $esEdicion ? $asignacion->only(['area_id', 'usuario_id', 'puesto_cargo_id', 'es_titular', 'activo', 'documento_numero']) : null;

            $areaId = $this->toInt($data['area_id'] ?? 0);
            $usuarioId = $this->toInt($data['usuario_id'] ?? 0);
            $esTitular = (bool) ($data['es_titular'] ?? false);
            $activo = array_key_exists('activo', $data) ? (bool) $data['activo'] : true;
            $cerrarTitularidadAnterior = ! empty($data['cerrar_titularidad_anterior']);

            if ($esTitular && $activo) {
                $asignacionIdExcluir = $asignacion?->id;
                // Cerrar la titularidad previa conservando es_titular = true, fecha_fin y activo = false para trazabilidad histórica
                OrganigramaAsignacion::query()
                    ->where('organigrama_version_id', $versionObjetivo->id)
                    ->where('area_id', $areaId)
                    ->when($asignacionIdExcluir !== null, static fn ($q) => $q->where('id', '!=', $asignacionIdExcluir))
                    ->where('es_titular', true)
                    ->where('activo', true)
                    ->update([
                        'activo' => false,
                        'fecha_fin' => now()->toDateString(),
                    ]);

                // Si es traslado definitivo (en lugar de Encargado de despacho), cerrar titularidades previas de este usuario en otras áreas
                if ($cerrarTitularidadAnterior && $usuarioId > 0) {
                    $otrasTitularidades = OrganigramaAsignacion::query()
                        ->where('organigrama_version_id', $versionObjetivo->id)
                        ->where('area_id', '!=', $areaId)
                        ->where('usuario_id', $usuarioId)
                        ->where('es_titular', true)
                        ->where('activo', true)
                        ->get();

                    foreach ($otrasTitularidades as $otra) {
                        $otra->activo = false;
                        $otra->fecha_fin = \Illuminate\Support\Carbon::today();
                        $otra->save();

                        if ($versionObjetivo->esDefinitiva()) {
                            $this->revocarDelegacionesPorCambioDeAsignacion($otra->area_id, $usuarioId, $actor, $versionObjetivo->id);
                        }
                    }
                }
            }

            $docNumero = isset($data['documento_numero']) && $this->toString($data['documento_numero']) !== ''
                ? trim($this->toString($data['documento_numero']))
                : ($asignacion->documento_numero ?? null);

            $payload = array_merge([
                'organigrama_version_id' => $versionObjetivo->id,
                'area_id' => $areaId,
                'usuario_id' => $this->toInt($data['usuario_id'] ?? 0),
                'puesto_cargo_id' => $this->toInt($data['puesto_cargo_id'] ?? 0),
                'es_titular' => $esTitular,
                'fecha_inicio' => $data['fecha_inicio'] ?? now()->toDateString(),
                'fecha_fin' => ! empty($data['fecha_fin']) ? $data['fecha_fin'] : null,
                'activo' => $activo,
                'documento_numero' => $docNumero,
                'documento_fecha' => ! empty($data['documento_fecha']) ? $data['documento_fecha'] : ($asignacion->documento_fecha ?? null),
            ], $docMeta);

            if ($esEdicion) {
                $asignacion->update($payload);
                $modelo = $asignacion->fresh() ?? $asignacion;
            } else {
                $modelo = OrganigramaAsignacion::create($payload);
            }

            $this->registrarAuditoria(
                accion: $esEdicion ? 'asignacion_actualizada' : 'asignacion_creada',
                actor: $actor,
                version: $versionObjetivo,
                entidadTipo: OrganigramaAsignacion::class,
                entidadId: $modelo->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                datosNuevos: $modelo->only([
                    'organigrama_version_id', 'area_id', 'usuario_id', 'puesto_cargo_id',
                    'es_titular', 'activo', 'documento_numero', 'documento_archivo_sha256',
                ]),
                observaciones: $enVivo
                    ? "Cambio de personal aplicado en vivo sobre v{$versionObjetivo->numero_version}."
                    : "Cambio de personal registrado en borrador v{$versionObjetivo->numero_version} con sustento documental."
            );

            $this->limpiarCacheDelegacionesDeUsuario($modelo->usuario_id, $versionObjetivo->id);
            if ($antes !== null) {
                $this->limpiarCacheDelegacionesDeUsuario($antes['usuario_id'], $versionObjetivo->id);
            }
            if ($versionObjetivo->esDefinitiva() && ! $modelo->activo) {
                $this->revocarDelegacionesPorCambioDeAsignacion($modelo->area_id, $modelo->usuario_id, $actor, $versionObjetivo->id);
            }

            return $modelo;
        });
    }

    public function eliminarAsignacion(OrganigramaAsignacion $asignacion, Usuario $actor, ?string $password = null): void
    {
        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, 'asignacion_eliminada');
        $enVivo = $this->asignacionesEnVivoHabilitadas();

        $version = $asignacion->version;
        if ($version instanceof OrganigramaVersion && ($version->esHistorica() || (! $enVivo && $version->esDefinitiva()))) {
            throw new OrganigramaInmutableException(
                "No se puede eliminar una asignación de la versión inmutable {$version->numero_version}."
            );
        }

        DB::transaction(function () use ($asignacion, $actor, $version, $passwordVerificado): void {
            $antes = $asignacion->only(['id', 'area_id', 'usuario_id', 'puesto_cargo_id', 'es_titular', 'fecha_inicio', 'fecha_fin', 'activo']);

            // Cierre no volátil: registra fecha_fin, desactiva y aplica baja lógica (SoftDeletes)
            $asignacion->activo = false;
            if ($asignacion->fecha_fin === null) {
                $asignacion->fecha_fin = \Illuminate\Support\Carbon::today();
            }
            $asignacion->save();
            $asignacion->delete();

            $this->registrarAuditoria(
                accion: 'asignacion_eliminada',
                actor: $actor,
                version: $version,
                entidadTipo: OrganigramaAsignacion::class,
                entidadId: $asignacion->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                datosNuevos: [
                    'activo' => false,
                    'fecha_fin' => $asignacion->fecha_fin->format('Y-m-d'),
                    'baja_logica' => true,
                ]
            );

            $this->limpiarCacheDelegacionesDeUsuario($asignacion->usuario_id, $asignacion->organigrama_version_id);
            if ($version instanceof OrganigramaVersion && $version->esDefinitiva()) {
                $this->revocarDelegacionesPorCambioDeAsignacion($asignacion->area_id, $asignacion->usuario_id, $actor, $version->id);
            }
        });
    }

    /**
     * Intercambia de forma atómica (enroque) las titularidades activas entre dos áreas en una sola transacción,
     * evitando estados intermedios de doble titularidad o áreas vacantes.
     *
     * @return array{asignacion_a: OrganigramaAsignacion, asignacion_b: OrganigramaAsignacion, version: OrganigramaVersion}
     */
    public function intercambiarTitulares(
        int $areaAId,
        int $areaBId,
        Usuario $actor,
        ?string $password = null,
        ?string $documentoNumero = null,
        ?string $documentoFecha = null,
        ?UploadedFile $documentoPdf = null
    ): array {
        if ($areaAId === $areaBId) {
            throw ValidationException::withMessages([
                'area_b_id' => ['Debes seleccionar dos áreas distintas para realizar el intercambio de titulares.'],
            ]);
        }

        $passwordVerificado = $this->exigirPasswordSiAplica($actor, $password, null, 'titulares_intercambiados');
        $enVivo = $this->asignacionesEnVivoHabilitadas();
        $existeDefinitiva = $this->existeVersionDefinitiva();

        if (! $enVivo && $existeDefinitiva) {
            if (! $documentoPdf instanceof UploadedFile) {
                throw ValidationException::withMessages([
                    'documento_pdf' => ['En modo estricto es obligatorio adjuntar el documento PDF que avala el intercambio de titulares.'],
                ]);
            }
            if (trim((string) $documentoNumero) === '') {
                throw ValidationException::withMessages([
                    'documento_numero' => ['En modo estricto debes indicar el número o folio del documento que avala el intercambio.'],
                ]);
            }
        }

        $docMeta = [];
        if ($documentoPdf instanceof UploadedFile) {
            $realPath = $documentoPdf->getRealPath();
            $rawBytes = $documentoPdf->get();
            $bytes = is_string($rawBytes) ? $rawBytes : '';
            $docSha256 = is_string($realPath) && file_exists($realPath)
                ? (hash_file('sha256', $realPath) ?: hash('sha256', $bytes))
                : hash('sha256', $bytes);

            $nombreSeguro = sprintf('intercambio_%s_%s.pdf', now()->format('Ymd_His'), substr($docSha256, 0, 8));
            $rutaDoc = Storage::disk($this->actasDisk())->putFileAs(
                $this->nombramientosDir(),
                $documentoPdf,
                $nombreSeguro,
                ['visibility' => 'private']
            );

            if (! is_string($rutaDoc) || $rutaDoc === '') {
                throw ValidationException::withMessages([
                    'documento_pdf' => ['No se pudo almacenar el documento de aval en el almacenamiento distribuido (S3).'],
                ]);
            }

            $docMeta = [
                'documento_archivo_path' => $rutaDoc,
                'documento_archivo_nombre' => $documentoPdf->getClientOriginalName(),
                'documento_archivo_sha256' => $docSha256,
            ];
        }

        return DB::transaction(function () use (
            $areaAId,
            $areaBId,
            $actor,
            $passwordVerificado,
            $enVivo,
            $documentoNumero,
            $documentoFecha,
            $docMeta
        ): array {
            $vigente = $enVivo ? $this->versionVigente() : null;
            $versionObjetivo = $vigente ?? $this->obtenerOCrearBorradorActivo($actor);

            /** @var OrganigramaAsignacion|null $asigA */
            $asigA = OrganigramaAsignacion::query()
                ->where('organigrama_version_id', $versionObjetivo->id)
                ->where('area_id', $areaAId)
                ->where('es_titular', true)
                ->where('activo', true)
                ->first();

            /** @var OrganigramaAsignacion|null $asigB */
            $asigB = OrganigramaAsignacion::query()
                ->where('organigrama_version_id', $versionObjetivo->id)
                ->where('area_id', $areaBId)
                ->where('es_titular', true)
                ->where('activo', true)
                ->first();

            if (! $asigA instanceof OrganigramaAsignacion) {
                throw ValidationException::withMessages([
                    'area_a_id' => ['El Área A no cuenta con un titular activo en la versión actual.'],
                ]);
            }
            if (! $asigB instanceof OrganigramaAsignacion) {
                throw ValidationException::withMessages([
                    'area_b_id' => ['El Área B no cuenta con un titular activo en la versión actual.'],
                ]);
            }
            if ($asigA->usuario_id === $asigB->usuario_id) {
                throw ValidationException::withMessages([
                    'area_b_id' => ['Ambas áreas ya tienen asignado al mismo titular.'],
                ]);
            }

            $hoyCarbon = \Illuminate\Support\Carbon::today();
            $hoy = $hoyCarbon->toDateString();
            $antes = [
                'area_a' => ['area_id' => $areaAId, 'usuario_id' => $asigA->usuario_id, 'asignacion_id' => $asigA->id],
                'area_b' => ['area_id' => $areaBId, 'usuario_id' => $asigB->usuario_id, 'asignacion_id' => $asigB->id],
            ];

            $asigA->activo = false;
            $asigA->fecha_fin = $hoyCarbon;
            $asigA->save();

            $asigB->activo = false;
            $asigB->fecha_fin = $hoyCarbon;
            $asigB->save();

            $baseDoc = array_merge([
                'documento_numero' => trim((string) $documentoNumero) !== '' ? trim((string) $documentoNumero) : null,
                'documento_fecha' => $documentoFecha ?: $hoy,
            ], $docMeta);

            $nuevaA = OrganigramaAsignacion::create(array_merge([
                'organigrama_version_id' => $versionObjetivo->id,
                'area_id' => $areaAId,
                'usuario_id' => $asigB->usuario_id,
                'puesto_cargo_id' => $asigA->puesto_cargo_id,
                'es_titular' => true,
                'fecha_inicio' => $hoy,
                'fecha_fin' => null,
                'activo' => true,
            ], $baseDoc));

            $nuevaB = OrganigramaAsignacion::create(array_merge([
                'organigrama_version_id' => $versionObjetivo->id,
                'area_id' => $areaBId,
                'usuario_id' => $asigA->usuario_id,
                'puesto_cargo_id' => $asigB->puesto_cargo_id,
                'es_titular' => true,
                'fecha_inicio' => $hoy,
                'fecha_fin' => null,
                'activo' => true,
            ], $baseDoc));

            $this->registrarAuditoria(
                accion: 'titulares_intercambiados',
                actor: $actor,
                version: $versionObjetivo,
                entidadTipo: OrganigramaAsignacion::class,
                entidadId: $nuevaA->id,
                passwordVerificado: $passwordVerificado,
                datosAnteriores: $antes,
                datosNuevos: [
                    'area_a' => ['area_id' => $areaAId, 'usuario_id' => $nuevaA->usuario_id, 'asignacion_id' => $nuevaA->id],
                    'area_b' => ['area_id' => $areaBId, 'usuario_id' => $nuevaB->usuario_id, 'asignacion_id' => $nuevaB->id],
                ],
                observaciones: "Intercambio atómico (enroque) de titulares entre áreas #{$areaAId} y #{$areaBId} en v{$versionObjetivo->numero_version}."
            );

            $this->limpiarCacheDelegacionesDeUsuario($asigA->usuario_id, $versionObjetivo->id);
            $this->limpiarCacheDelegacionesDeUsuario($asigB->usuario_id, $versionObjetivo->id);

            if ($versionObjetivo->esDefinitiva()) {
                $this->revocarDelegacionesPorCambioDeAsignacion($areaAId, $asigA->usuario_id, $actor, $versionObjetivo->id);
                $this->revocarDelegacionesPorCambioDeAsignacion($areaBId, $asigB->usuario_id, $actor, $versionObjetivo->id);
            }

            return [
                'asignacion_a' => $nuevaA,
                'asignacion_b' => $nuevaB,
                'version' => $versionObjetivo,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Verificación de Contraseña y Auditoría
    |--------------------------------------------------------------------------
    */

    public function verificarPassword(
        Usuario $actor,
        ?string $password,
        ?OrganigramaVersion $version = null,
        string $accion = 'verificacion_password'
    ): void {
        if ($password === null || trim($password) === '') {
            $this->registrarAuditoria(
                accion: 'verificacion_password_fallida',
                actor: $actor,
                version: $version,
                entidadTipo: Usuario::class,
                entidadId: $actor->id,
                passwordVerificado: false,
                observaciones: "Intento fallido de verificación de contraseña (contraseña vacía) para acción: {$accion}."
            );

            throw ValidationException::withMessages([
                'password' => ['La contraseña del usuario autenticado es obligatoria y debe ser correcta para realizar esta acción.'],
            ]);
        }

        /** @var CredentialVerifier $verifier */
        $verifier = app(CredentialVerifier::class);
        $result = $verifier->verify($actor, $password, $accion);

        if (! $result['verified']) {
            $via = $result['delegated'] ? 'vía SSO' : 'localmente';
            $errorCode = $result['error'] ?? 'invalid_credentials';

            $this->registrarAuditoria(
                accion: 'verificacion_password_fallida',
                actor: $actor,
                version: $version,
                entidadTipo: Usuario::class,
                entidadId: $actor->id,
                passwordVerificado: false,
                observaciones: "Intento fallido de verificación de contraseña ({$via}, error: {$errorCode}) para acción: {$accion}."
            );

            $mensaje = match ($errorCode) {
                'account_blocked' => 'Tu cuenta se encuentra bloqueada en el servidor SSO Central. Contacta al administrador.',
                'sso_unavailable' => 'No fue posible verificar tus credenciales con el servidor SSO Central. Intenta nuevamente en unos momentos.',
                default => 'La contraseña del usuario autenticado es obligatoria y debe ser correcta para realizar esta acción.',
            };

            throw ValidationException::withMessages([
                'password' => [$mensaje],
            ]);
        }

        if ($result['delegated'] === true) {
            $this->registrarAuditoria(
                accion: 'verificacion_password_sso',
                actor: $actor,
                version: $version,
                entidadTipo: Usuario::class,
                entidadId: $actor->id,
                passwordVerificado: true,
                observaciones: "Verificación de contraseña delegada vía SSO para acción: {$accion}."
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $datosAnteriores
     * @param  array<string, mixed>|null  $datosNuevos
     */
    public function registrarAuditoria(
        string $accion,
        ?Usuario $actor = null,
        ?OrganigramaVersion $version = null,
        ?string $entidadTipo = null,
        ?int $entidadId = null,
        bool $passwordVerificado = false,
        ?array $datosAnteriores = null,
        ?array $datosNuevos = null,
        ?string $observaciones = null
    ): OrganigramaAuditoria {
        $request = request();

        return OrganigramaAuditoria::create([
            'organigrama_version_id' => $version?->id,
            'usuario_id' => $actor?->id,
            'accion' => $accion,
            'entidad_tipo' => $entidadTipo,
            'entidad_id' => $entidadId,
            'password_verificado' => $passwordVerificado,
            'datos_anteriores' => $datosAnteriores,
            'datos_nuevos' => $datosNuevos,
            'observaciones' => $observaciones,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers Privados
    |--------------------------------------------------------------------------
    */

    private function exigirPasswordSiAplica(
        Usuario $actor,
        ?string $password,
        ?OrganigramaVersion $version,
        string $accion
    ): bool {
        if (! $this->existeVersionDefinitiva()) {
            return false;
        }

        $this->verificarPassword($actor, $password, $version, $accion);

        return true;
    }

    private function sincronizarTitularEnBorrador(
        OrganigramaVersion $borrador,
        int $areaId,
        int $usuarioId,
        int $puestoCargoId
    ): void {
        // Cerrar titularidades previas de otros usuarios sin perder el registro histórico de que fueron titulares
        OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $borrador->id)
            ->where('area_id', $areaId)
            ->where('usuario_id', '!=', $usuarioId)
            ->where('es_titular', true)
            ->where('activo', true)
            ->update([
                'activo' => false,
                'fecha_fin' => now()->toDateString(),
            ]);

        $existente = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $borrador->id)
            ->where('area_id', $areaId)
            ->where('usuario_id', $usuarioId)
            ->where('activo', true)
            ->first();

        if ($existente instanceof OrganigramaAsignacion) {
            $existente->update([
                'puesto_cargo_id' => $puestoCargoId,
                'es_titular' => true,
                'activo' => true,
            ]);
        } else {
            OrganigramaAsignacion::create([
                'organigrama_version_id' => $borrador->id,
                'area_id' => $areaId,
                'usuario_id' => $usuarioId,
                'puesto_cargo_id' => $puestoCargoId,
                'es_titular' => true,
                'fecha_inicio' => now()->toDateString(),
                'activo' => true,
            ]);
        }
    }

    private function validarSinCicloJerarquico(OrganigramaVersion $borrador, int $areaId, ?int $nuevoPadreId): void
    {
        if ($nuevoPadreId === null) {
            return;
        }

        if ($nuevoPadreId === $areaId) {
            throw ValidationException::withMessages([
                'area_padre_id' => ['Un área no puede ser padre de sí misma.'],
            ]);
        }

        $nodos = $borrador->nodos()->pluck('area_padre_id', 'area_id');
        $cursor = $nuevoPadreId;
        $visitados = [$areaId];

        while ($cursor !== null) {
            if (in_array($cursor, $visitados, true)) {
                throw ValidationException::withMessages([
                    'area_padre_id' => ['La relación jerárquica seleccionada genera un ciclo inválido.'],
                ]);
            }
            $visitados[] = $cursor;
            $siguiente = $nodos->get($cursor);
            $cursor = is_numeric($siguiente) ? (int) $siguiente : null;
        }
    }

    private function calcularSiguienteNumeroBorrador(): string
    {
        $maxMajor = $this->obtenerMayorVersionDefinitiva();
        $prefijo = $maxMajor . '.';

        $existentes = OrganigramaVersion::query()
            ->where('numero_version', 'like', $prefijo . '%')
            ->pluck('numero_version');

        $maxMinor = 0;
        foreach ($existentes as $num) {
            $partes = explode('.', $this->toString($num));
            if (count($partes) === 2 && is_numeric($partes[1])) {
                $maxMinor = max($maxMinor, (int) $partes[1]);
            }
        }

        return $maxMajor . '.' . ($maxMinor + 1);
    }

    private function calcularSiguienteNumeroDefinitivo(): string
    {
        return ($this->obtenerMayorVersionDefinitiva() + 1) . '.0';
    }

    private function obtenerMayorVersionDefinitiva(): int
    {
        $versiones = OrganigramaVersion::query()
            ->whereIn('estado', [
                OrganigramaVersion::ESTADO_DEFINITIVA,
                OrganigramaVersion::ESTADO_HISTORICA,
            ])
            ->pluck('numero_version');

        $maxMajor = 0;
        foreach ($versiones as $num) {
            $partes = explode('.', $this->toString($num));
            if (is_numeric($partes[0])) {
                $maxMajor = max($maxMajor, (int) $partes[0]);
            }
        }

        return $maxMajor;
    }

    private function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public function formatearNombreUsuario(Usuario $usuario): string
    {
        return trim(implode(' ', array_filter([
            $usuario->nombres,
            $usuario->apellido_paterno,
            $usuario->apellido_materno,
        ])));
    }

    /**
     * Obtiene los Tipos de Unidad desde el sistema de `catalogos` del marco.
     *
     * @return Collection<int, Catalogo>
     */
    public function obtenerTiposUnidad(bool $soloActivos = true): Collection
    {
        $padre = Catalogo::query()->where('catalogo', 'TIPO_UNIDAD')->first();
        if (! $padre instanceof Catalogo) {
            return collect();
        }

        $query = $padre->hijos()->orderBy('orden')->orderBy('etiqueta');
        if ($soloActivos) {
            $query->where('activo', 'true');
        }

        return $query->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Delegaciones Operativas por Área y Subárbol (Mi Organigrama)
    |--------------------------------------------------------------------------
    */

    /**
     * Devuelve el equipo adscrito de un área y los permisos delegables disponibles para el Titular vigente.
     *
     * @return array{
     *     area: array{id: int, codigo: string, nombre: string},
     *     subareas: array<int, array{id: int, codigo: string, nombre: string, nivel_jerarquico: int}>,
     *     permisos_delegables: array<string, array<int, array{slug: string, name: string, description: string}>>,
     *     equipo: array<int, array{
     *         usuario_id: int,
     *         nombre_completo: string,
     *         correo: string,
     *         avatar_url: string,
     *         puesto: string,
     *         delegacion_activa: array{
     *             id: int,
     *             heredar_subarbol: bool,
     *             areas_especificas_ids: array<int, int>,
     *             permisos: array<int, string>,
     *             vigente_desde: string|null,
     *             vigente_hasta: string|null,
     *             observaciones: string|null
     *         }|null
     *     }>
     * }
     *
     * @throws AuthorizationException
     */
    public function obtenerEquipoAdscritoDeArea(Usuario $titular, int $areaId): array
    {
        $version = $this->versionVigente();
        if (! $version instanceof OrganigramaVersion) {
            throw new AuthorizationException('No existe una versión oficial vigente del organigrama.');
        }

        $esTitular = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $areaId)
            ->where('usuario_id', $titular->id)
            ->where('es_titular', true)
            ->where('activo', true)
            ->exists();

        if (! $esTitular) {
            throw new AuthorizationException('Solo el titular vigente de esta área puede gestionar las delegaciones de su equipo.');
        }

        /** @var Area $area */
        $area = Area::findOrFail($areaId);
        $mapa = $this->obtenerMapaDescendientes($version->id);
        $descendientesIds = array_values(array_filter(
            $mapa[$areaId] ?? [$areaId],
            static fn (int $id): bool => $id !== $areaId
        ));

        $subareas = [];
        if ($descendientesIds !== []) {
            $subareas = $version->nodos()
                ->with('area')
                ->whereIn('area_id', $descendientesIds)
                ->orderBy('nivel_jerarquico')
                ->orderBy('orden')
                ->get()
                ->filter(static fn (OrganigramaNodo $n): bool => $n->area instanceof Area)
                ->map(static fn (OrganigramaNodo $n): array => [
                    'id' => $n->area_id,
                    'codigo' => $n->area->codigo ?? '',
                    'nombre' => $n->area->nombre ?? '',
                    'nivel_jerarquico' => $n->nivel_jerarquico,
                ])
                ->values()
                ->all();
        }

        // Permisos delegables que el titular realmente posee (principio de no-escalación)
        $permisosDelegables = [];
        Permission::query()
            ->where('es_delegable', true)
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->each(function (Permission $perm) use ($titular, &$permisosDelegables): void {
                if (! $titular->hasPermission($perm->slug)) {
                    return;
                }
                $modulo = is_string($perm->module) && $perm->module !== '' ? $perm->module : 'General';
                $permisosDelegables[$modulo][] = [
                    'slug' => $perm->slug,
                    'name' => $perm->name,
                    'description' => (string) ($perm->description ?? ''),
                ];
            });

        $asignacionesAdscritas = OrganigramaAsignacion::query()
            ->with(['usuario', 'puestoCargo'])
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $areaId)
            ->where('es_titular', false)
            ->where('activo', true)
            ->where('usuario_id', '!=', $titular->id)
            ->get();

        $delegadosIds = $asignacionesAdscritas->pluck('usuario_id')->unique()->values()->all();

        $delegacionesPorUsuario = collect();
        $avataresPorUsuario = [];
        if ($delegadosIds !== []) {
            $delegacionesPorUsuario = OrganigramaDelegacion::query()
                ->where('area_origen_id', $areaId)
                ->whereIn('usuario_delegado_id', $delegadosIds)
                ->where('activo', true)
                ->orderByDesc('id')
                ->get()
                ->unique('usuario_delegado_id')
                ->keyBy('usuario_delegado_id');

            $idCfgActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
            if ($idCfgActivo !== null) {
                $rows = ConfiguracionUsuario::query()
                    ->whereIn('usuario_id', $delegadosIds)
                    ->where('clave', 'avatar')
                    ->where('cat_status', $idCfgActivo)
                    ->pluck('valor', 'usuario_id')
                    ->all();
                foreach ($rows as $uid => $path) {
                    if (is_string($path) && trim($path) !== '') {
                        $avataresPorUsuario[(int) $uid] = Storage::url($path);
                    }
                }
            }
        }

        $avatarGenericoUrl = asset('assets/media/avatars/blank.png');
        $equipo = [];

        foreach ($asignacionesAdscritas as $asig) {
            if (! $asig->usuario instanceof Usuario) {
                continue;
            }
            $uid = $asig->usuario->id;
            /** @var OrganigramaDelegacion|null $del */
            $del = $delegacionesPorUsuario->get($uid);

            $equipo[] = [
                'usuario_id' => $uid,
                'nombre_completo' => $this->formatearNombreUsuario($asig->usuario),
                'correo' => $asig->usuario->correo,
                'avatar_url' => $avataresPorUsuario[$uid] ?? $avatarGenericoUrl,
                'puesto' => $asig->puestoCargo->nombre ?? 'Personal adscrito',
                'delegacion_activa' => $del instanceof OrganigramaDelegacion ? [
                    'id' => $del->id,
                    'heredar_subarbol' => $del->heredar_subarbol,
                    'areas_especificas_ids' => array_values(array_map('intval', $del->areas_especificas_json ?? [])),
                    'permisos' => array_values(array_map('strval', $del->permisos_json)),
                    'vigente_desde' => $del->vigente_desde?->format('Y-m-d'),
                    'vigente_hasta' => $del->vigente_hasta?->format('Y-m-d'),
                    'observaciones' => $del->observaciones,
                ] : null,
            ];
        }

        return [
            'area' => [
                'id' => $area->id,
                'codigo' => $area->codigo,
                'nombre' => $area->nombre,
            ],
            'subareas' => $subareas,
            'permisos_delegables' => $permisosDelegables,
            'equipo' => $equipo,
        ];
    }

    /**
     * Otorga o actualiza una delegación operativa de un Titular hacia un colaborador adscrito a su área.
     * Aplica las 5 invariantes de seguridad (titularidad vigente, adscripción activa, no-escalación,
     * confinamiento a la rama y auditoría).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function guardarDelegacion(Usuario $titular, array $data): OrganigramaDelegacion
    {
        $version = $this->versionVigente();
        if (! $version instanceof OrganigramaVersion) {
            throw ValidationException::withMessages([
                'area_origen_id' => ['Debe existir una versión oficial vigente del organigrama para delegar accesos.'],
            ]);
        }

        $areaOrigenId = $this->toInt($data['area_origen_id'] ?? 0);
        $delegadoId = $this->toInt($data['usuario_delegado_id'] ?? 0);

        // Invariante 1: Titularidad vigente verificada
        $esTitular = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $areaOrigenId)
            ->where('usuario_id', $titular->id)
            ->where('es_titular', true)
            ->where('activo', true)
            ->exists();

        if (! $esTitular) {
            throw new AuthorizationException('Solo el titular vigente de esta área puede otorgar o modificar delegaciones.');
        }

        // Invariante 2: El delegado no puede ser el mismo titular y debe estar adscrito activo en el área
        if ($delegadoId === $titular->id) {
            throw ValidationException::withMessages([
                'usuario_delegado_id' => ['No puedes otorgarte una delegación a ti mismo.'],
            ]);
        }

        $estaAdscrito = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $areaOrigenId)
            ->where('usuario_id', $delegadoId)
            ->where('activo', true)
            ->exists();

        if (! $estaAdscrito) {
            throw ValidationException::withMessages([
                'usuario_delegado_id' => ['El usuario seleccionado no tiene una adscripción activa en esta área.'],
            ]);
        }

        // Invariante 3: No-escalación de privilegios (solo permisos con es_delegable=true que el titular posea)
        $permisosSolicitados = array_values(array_unique(array_filter(
            array_map(fn (mixed $p): string => trim($this->toString($p)), (array) ($data['permisos'] ?? [])),
            static fn (string $p): bool => $p !== ''
        )));

        if ($permisosSolicitados === []) {
            throw ValidationException::withMessages([
                'permisos' => ['Debes seleccionar al menos un permiso operativo para delegar.'],
            ]);
        }

        $slugsPermitidos = Permission::query()
            ->where('es_delegable', true)
            ->whereIn('slug', $permisosSolicitados)
            ->pluck('slug')
            ->all();

        foreach ($permisosSolicitados as $slug) {
            if (! in_array($slug, $slugsPermitidos, true)) {
                throw ValidationException::withMessages([
                    'permisos' => ["El permiso '{$slug}' no está habilitado como delegable en el sistema."],
                ]);
            }
            if (! $titular->hasPermission($slug)) {
                throw ValidationException::withMessages([
                    'permisos' => ["No puedes delegar el permiso '{$slug}' porque tu usuario no lo posee."],
                ]);
            }
        }

        // Invariante 4: Confinamiento territorial estrictamente dentro de la rama del área origen
        $heredarSubarbol = (bool) ($data['heredar_subarbol'] ?? false);
        $areasEspecificasRaw = array_values(array_unique(array_filter(
            array_map(fn (mixed $id): int => $this->toInt($id), (array) ($data['areas_especificas_ids'] ?? [])),
            static fn (int $id): bool => $id > 0
        )));

        $mapa = $this->obtenerMapaDescendientes($version->id);
        $ramaPermitida = $mapa[$areaOrigenId] ?? [$areaOrigenId];

        foreach ($areasEspecificasRaw as $subId) {
            if (! in_array($subId, $ramaPermitida, true)) {
                throw ValidationException::withMessages([
                    'areas_especificas_ids' => ['Se intentó incluir una unidad que no pertenece a tu rama jerárquica.'],
                ]);
            }
        }

        $areasEspecificasJson = ($heredarSubarbol && $areasEspecificasRaw !== [])
            ? $areasEspecificasRaw
            : null;

        return DB::transaction(function () use (
            $areaOrigenId,
            $titular,
            $delegadoId,
            $heredarSubarbol,
            $areasEspecificasJson,
            $permisosSolicitados,
            $data,
            $version
        ): OrganigramaDelegacion {
            /** @var OrganigramaDelegacion|null $existente */
            $existente = OrganigramaDelegacion::query()
                ->where('area_origen_id', $areaOrigenId)
                ->where('usuario_delegado_id', $delegadoId)
                ->where('activo', true)
                ->first();

            $antes = $existente?->only([
                'id', 'heredar_subarbol', 'areas_especificas_json', 'permisos_json', 'vigente_desde', 'vigente_hasta', 'activo',
            ]);

            $payload = [
                'area_origen_id' => $areaOrigenId,
                'usuario_otorgante_id' => $titular->id,
                'usuario_delegado_id' => $delegadoId,
                'heredar_subarbol' => $heredarSubarbol,
                'areas_especificas_json' => $areasEspecificasJson,
                'permisos_json' => $permisosSolicitados,
                'vigente_desde' => ! empty($data['vigente_desde']) ? $data['vigente_desde'] : null,
                'vigente_hasta' => ! empty($data['vigente_hasta']) ? $data['vigente_hasta'] : null,
                'activo' => true,
                'observaciones' => isset($data['observaciones']) && $this->toString($data['observaciones']) !== ''
                    ? trim($this->toString($data['observaciones']))
                    : null,
            ];

            if ($existente instanceof OrganigramaDelegacion) {
                $existente->update($payload);
                $modelo = $existente->fresh() ?? $existente;
                $accion = 'delegacion_actualizada';
            } else {
                $modelo = OrganigramaDelegacion::create($payload);
                $accion = 'delegacion_otorgada';
            }

            $this->registrarAuditoria(
                accion: $accion,
                actor: $titular,
                version: $version,
                entidadTipo: OrganigramaDelegacion::class,
                entidadId: $modelo->id,
                passwordVerificado: false,
                datosAnteriores: $antes,
                datosNuevos: $modelo->only([
                    'id', 'area_origen_id', 'usuario_otorgante_id', 'usuario_delegado_id',
                    'heredar_subarbol', 'areas_especificas_json', 'permisos_json', 'vigente_desde', 'vigente_hasta',
                ]),
                observaciones: $modelo->observaciones ?? 'Delegación de facultades configurada desde Mi organigrama.'
            );

            $this->limpiarCacheDelegacionesDeUsuario($delegadoId, $version->id);

            return $modelo;
        });
    }

    /**
     * Revoca una delegación operativa de forma inmediata (baja lógica + auditoría).
     *
     * @throws AuthorizationException
     */
    public function revocarDelegacion(Usuario $titular, OrganigramaDelegacion $delegacion, ?string $motivo = null): void
    {
        $version = $this->versionVigente();
        $esTitular = $version instanceof OrganigramaVersion && OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('area_id', $delegacion->area_origen_id)
            ->where('usuario_id', $titular->id)
            ->where('es_titular', true)
            ->where('activo', true)
            ->exists();

        if (! $esTitular && ! $titular->hasPermission('organigrama.areas.manage')) {
            throw new AuthorizationException('No tienes permiso para revocar esta delegación.');
        }

        DB::transaction(function () use ($titular, $delegacion, $motivo, $version): void {
            $antes = $delegacion->only([
                'id', 'area_origen_id', 'usuario_otorgante_id', 'usuario_delegado_id',
                'heredar_subarbol', 'areas_especificas_json', 'permisos_json', 'activo',
            ]);

            $delegacion->activo = false;
            $delegacion->revocado_por = $titular->id;
            $delegacion->revocado_en = \Illuminate\Support\Carbon::now();
            $delegacion->save();
            $delegacion->delete();

            $this->registrarAuditoria(
                accion: 'delegacion_revocada',
                actor: $titular,
                version: $version instanceof OrganigramaVersion ? $version : null,
                entidadTipo: OrganigramaDelegacion::class,
                entidadId: $delegacion->id,
                passwordVerificado: false,
                datosAnteriores: $antes,
                datosNuevos: null,
                observaciones: $motivo !== null && trim($motivo) !== '' ? trim($motivo) : 'Delegación revocada manualmente.'
            );

            $this->limpiarCacheDelegacionesDeUsuario($delegacion->usuario_delegado_id, $version?->id);
        });
    }

    /**
     * Devuelve las delegaciones activas y efectivas de un usuario sobre la versión oficial vigente,
     * validando en tiempo real que tanto el titular otorgante como el delegado sigan vigentes
     * y recortando por intersección contra el árbol actual.
     *
     * @return array<int, array{area_origen_id: int, areas_ids: array<int, int>, permisos: array<int, string>}>
     */
    public function obtenerDelegacionesEfectivasDeUsuario(int $usuarioId, ?int $versionId = null): array
    {
        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : $this->versionVigente();

        if (! $version instanceof OrganigramaVersion) {
            return [];
        }

        $cacheKey = "org_delegaciones_v{$version->id}_u{$usuarioId}";

        /** @var array<int, array{area_origen_id: int, areas_ids: array<int, int>, permisos: array<int, string>}> */
        return Cache::remember($cacheKey, now()->addMinutes(15), function () use ($usuarioId, $version): array {
            $delegaciones = OrganigramaDelegacion::query()
                ->vigentes()
                ->where('usuario_delegado_id', $usuarioId)
                ->get();

            if ($delegaciones->isEmpty()) {
                return [];
            }

            $mapa = $this->obtenerMapaDescendientes($version->id);
            $resultado = [];

            foreach ($delegaciones as $del) {
                $areaOrigenId = $del->area_origen_id;

                // Invariante 5a: El otorgante debe seguir siendo titular activo del área origen en esta versión
                $otorganteVigente = OrganigramaAsignacion::query()
                    ->where('organigrama_version_id', $version->id)
                    ->where('area_id', $areaOrigenId)
                    ->where('usuario_id', $del->usuario_otorgante_id)
                    ->where('es_titular', true)
                    ->where('activo', true)
                    ->exists();

                if (! $otorganteVigente) {
                    continue;
                }

                // Invariante 5b: El delegado debe seguir adscrito activo en el área origen en esta versión
                $delegadoVigente = OrganigramaAsignacion::query()
                    ->where('organigrama_version_id', $version->id)
                    ->where('area_id', $areaOrigenId)
                    ->where('usuario_id', $usuarioId)
                    ->where('activo', true)
                    ->exists();

                if (! $delegadoVigente) {
                    continue;
                }

                $ramaActual = $mapa[$areaOrigenId] ?? [$areaOrigenId];
                $areasIds = [$areaOrigenId];

                if ($del->heredar_subarbol) {
                    $especificas = $del->areas_especificas_json;
                    if (is_array($especificas) && $especificas !== []) {
                        $especificasInt = array_map('intval', $especificas);
                        $areasIds = array_values(array_unique(array_merge(
                            [$areaOrigenId],
                            array_intersect($especificasInt, $ramaActual)
                        )));
                    } else {
                        $areasIds = $ramaActual;
                    }
                }

                $permisos = array_values(array_filter(
                    array_map(fn (mixed $p): string => $this->toString($p), $del->permisos_json),
                    static fn (string $p): bool => $p !== ''
                ));

                if ($permisos === []) {
                    continue;
                }

                $resultado[] = [
                    'area_origen_id' => $areaOrigenId,
                    'areas_ids' => $areasIds,
                    'permisos' => $permisos,
                ];
            }

            return $resultado;
        });
    }

    public function limpiarCacheDelegacionesDeUsuario(int $usuarioId, ?int $versionId = null): void
    {
        if ($versionId !== null) {
            Cache::forget("org_delegaciones_v{$versionId}_u{$usuarioId}");

            return;
        }

        $vigente = $this->versionVigente();
        if ($vigente instanceof OrganigramaVersion) {
            Cache::forget("org_delegaciones_v{$vigente->id}_u{$usuarioId}");
        }
    }

    private function revocarDelegacionesPorCambioDeAsignacion(int $areaId, int $usuarioId, Usuario $actor, int $versionId): void
    {
        $delegaciones = OrganigramaDelegacion::query()
            ->where('area_origen_id', $areaId)
            ->where('activo', true)
            ->where(static function ($q) use ($usuarioId): void {
                $q->where('usuario_delegado_id', $usuarioId)
                    ->orWhere('usuario_otorgante_id', $usuarioId);
            })
            ->get();

        foreach ($delegaciones as $del) {
            $del->activo = false;
            $del->revocado_por = $actor->id;
            $del->revocado_en = \Illuminate\Support\Carbon::now();
            $del->save();
            $del->delete();

            $this->limpiarCacheDelegacionesDeUsuario($del->usuario_delegado_id, $versionId);

            $this->registrarAuditoria(
                accion: 'delegacion_revocada_por_cambio_asignacion',
                actor: $actor,
                version: OrganigramaVersion::find($versionId),
                entidadTipo: OrganigramaDelegacion::class,
                entidadId: $del->id,
                passwordVerificado: false,
                datosAnteriores: ['area_origen_id' => $areaId, 'usuario_delegado_id' => $del->usuario_delegado_id],
                datosNuevos: null,
                observaciones: 'Delegación revocada automáticamente por cierre o cambio de adscripción.'
            );
        }
    }
}
