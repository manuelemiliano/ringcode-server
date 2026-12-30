<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Organigrama;

use App\Exceptions\OrganigramaInmutableException;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Catalogo;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Usuario;
use App\Services\Organigrama\OrganigramaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganigramaAreasController extends Controller
{
    public function __construct(
        private readonly OrganigramaService $organigramaService
    ) {
    }

    public function dependenciasIndex(): View
    {
        $versionVigente = $this->organigramaService->versionVigente();

        return view('admin.organigrama.dependencias', [
            'pageTitle' => 'Dependencias',
            'versionVigente' => $versionVigente,
            'requierePassword' => $this->organigramaService->requierePasswordParaModificar(),
            'ssoOrganigramaSync' => $this->organigramaService->esGestionadoPorSso(),
        ]);
    }

    public function index(Request $request): View
    {
        $dependencias = Dependencia::query()->orderBy('nombre')->get();
        $areas = Area::query()
            ->with(['dependencia', 'areaPadre', 'tipoUnidad'])
            ->orderBy('dependencia_id')
            ->orderBy('nivel_jerarquico')
            ->orderBy('nombre')
            ->get();

        $versionVigente = $this->organigramaService->versionVigente();
        $tiposUnidad = $this->organigramaService->obtenerTiposUnidad(true);
        $grupoTipoUnidadId = Catalogo::query()->where('catalogo', 'TIPO_UNIDAD')->value('id');

        return view('admin.organigrama.areas', [
            'pageTitle' => 'Áreas',
            'dependencias' => $dependencias,
            'areas' => $areas,
            'versionVigente' => $versionVigente,
            'requierePassword' => $this->organigramaService->requierePasswordParaModificar(),
            'ssoOrganigramaSync' => $this->organigramaService->esGestionadoPorSso(),
            'tiposUnidad' => $tiposUnidad,
            'grupoTipoUnidadId' => is_numeric($grupoTipoUnidadId) ? (int) $grupoTipoUnidadId : null,
        ]);
    }

    public function puestosIndex(): View
    {
        return view('admin.organigrama.puestos', [
            'pageTitle' => 'Puestos y Cargos',
            'versionVigente' => $this->organigramaService->versionVigente(),
            'ssoOrganigramaSync' => $this->organigramaService->esGestionadoPorSso(),
        ]);
    }

    public function asignacionesIndex(): View
    {
        $areas = Area::query()->orderBy('nivel_jerarquico')->orderBy('nombre')->get();
        $borradorActivo = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_BORRADOR)
            ->latest('id')
            ->first();
        $versionVigente = $this->organigramaService->versionVigente();
        $asignacionesEnVivo = $this->organigramaService->asignacionesEnVivoHabilitadas();
        $requierePassword = $this->organigramaService->requierePasswordParaModificar();

        $versionReferencia = ($asignacionesEnVivo && $versionVigente instanceof OrganigramaVersion)
            ? $versionVigente
            : ($borradorActivo ?? $versionVigente);

        $puestos = PuestoCargo::query()->where('activo', true)->orderBy('nivel_sugerido')->orderBy('nombre')->get();
        $usuarios = Usuario::query()->orderBy('nombres')->orderBy('apellido_paterno')->get(['id', 'usuario', 'nombres', 'apellido_paterno', 'apellido_materno', 'correo']);

        $titularesActivosPorUsuario = [];
        $areasConTitular = [];

        if ($versionReferencia instanceof OrganigramaVersion) {
            $asigsTitulares = OrganigramaAsignacion::query()
                ->with(['area', 'usuario', 'puestoCargo'])
                ->where('organigrama_version_id', $versionReferencia->id)
                ->where('es_titular', true)
                ->where('activo', true)
                ->get();

            foreach ($asigsTitulares as $asig) {
                if (! $asig->area instanceof Area || ! $asig->usuario instanceof Usuario) {
                    continue;
                }
                $nombreTitular = $this->organigramaService->formatearNombreUsuario($asig->usuario);
                $titularesActivosPorUsuario[$asig->usuario_id][] = [
                    'area_id' => $asig->area_id,
                    'area_nombre' => "{$asig->area->codigo} - {$asig->area->nombre}",
                ];
                $areasConTitular[] = [
                    'area_id' => $asig->area_id,
                    'area_label' => "{$asig->area->codigo} - {$asig->area->nombre}",
                    'titular_nombre' => $nombreTitular,
                    'puesto_nombre' => $asig->puestoCargo->nombre ?? '',
                ];
            }

            usort($areasConTitular, static fn (array $a, array $b): int => strcmp($a['area_label'], $b['area_label']));
        }

        return view('admin.organigrama.asignaciones', [
            'pageTitle' => 'Asignaciones de Usuarios',
            'areas' => $areas,
            'versionVigente' => $versionVigente,
            'versionReferencia' => $versionReferencia,
            'requierePassword' => $requierePassword,
            'asignacionesEnVivo' => $asignacionesEnVivo,
            'ssoOrganigramaSync' => $this->organigramaService->esGestionadoPorSso(),
            'requiereNombramiento' => ! $asignacionesEnVivo && $requierePassword,
            'puestos' => $puestos,
            'usuarios' => $usuarios,
            'titularesActivosPorUsuario' => $titularesActivosPorUsuario,
            'areasConTitular' => $areasConTitular,
        ]);
    }

    public function dataDependencias(Request $request): JsonResponse
    {
        $query = Dependencia::query()->withCount('areas');

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('codigo', 'like', "%{$search}%")
                    ->orWhere('siglas', 'like', "%{$search}%")
                    ->orWhere('nombre', 'like', "%{$search}%");
            });
        }

        $allowedSorts = ['codigo', 'siglas', 'nombre', 'areas_count', 'activo'];
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'nombre');
        $sortField = is_string($rawSortField) && in_array($rawSortField, $allowedSorts, true) ? $rawSortField : 'nombre';
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'asc');
        $direction = is_string($rawSortOrder) && strtolower($rawSortOrder) === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sortField, $direction);

        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) && (int) $rawSize > 0 ? (int) $rawSize : 10;

        $paginator = $query->paginate($perPage);

        $data = $paginator->getCollection()->map(static function (Dependencia $dep): array {
            $areasCount = $dep->getAttribute('areas_count');

            return [
                'id' => $dep->id,
                'codigo' => $dep->codigo,
                'siglas' => $dep->siglas ?? '',
                'nombre' => $dep->nombre,
                'areas_count' => is_numeric($areasCount) ? (int) $areasCount : 0,
                'activo' => $dep->activo,
                'actions' => '',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'totalCount' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'pageSize' => $paginator->perPage(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }

    public function dataAreas(Request $request): JsonResponse
    {
        $query = Area::query()->with(['dependencia', 'areaPadre', 'tipoUnidad']);

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('codigo', 'like', "%{$search}%")
                    ->orWhere('siglas', 'like', "%{$search}%")
                    ->orWhere('nombre', 'like', "%{$search}%")
                    ->orWhereHas('dependencia', static fn ($dq) => $dq->where('nombre', 'like', "%{$search}%"));
            });
        }

        $allowedSorts = ['codigo', 'nombre', 'nivel_jerarquico', 'activo'];
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'nivel_jerarquico');
        $sortField = is_string($rawSortField) && in_array($rawSortField, $allowedSorts, true) ? $rawSortField : 'nivel_jerarquico';
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'asc');
        $direction = is_string($rawSortOrder) && strtolower($rawSortOrder) === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sortField, $direction)->orderBy('nombre');

        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) && (int) $rawSize > 0 ? (int) $rawSize : 10;

        $paginator = $query->paginate($perPage);

        $data = $paginator->getCollection()->map(static function (Area $ar): array {
            return [
                'id' => $ar->id,
                'codigo' => $ar->codigo,
                'siglas' => $ar->siglas ?? '',
                'nombre' => $ar->nombre,
                'dependencia_id' => $ar->dependencia_id,
                'dependencia_nombre' => $ar->dependencia->nombre ?? '—',
                'area_padre_id' => $ar->area_padre_id,
                'area_padre_nombre' => $ar->areaPadre->nombre ?? '— (Raíz)',
                'tipo_unidad_id' => $ar->tipo_unidad_id,
                'tipo_unidad_etiqueta' => $ar->tipoUnidad->etiqueta ?? '—',
                'es_staff' => $ar->esStaff(),
                'nivel_jerarquico' => $ar->nivel_jerarquico,
                'activo' => $ar->activo,
                'actions' => '',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'totalCount' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'pageSize' => $paginator->perPage(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }

    public function dataPuestos(Request $request): JsonResponse
    {
        $query = PuestoCargo::query();

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('codigo', 'like', "%{$search}%")
                    ->orWhere('nombre', 'like', "%{$search}%")
                    ->orWhere('descripcion', 'like', "%{$search}%");
            });
        }

        $allowedSorts = ['codigo', 'nombre', 'nivel_sugerido', 'activo'];
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'nivel_sugerido');
        $sortField = is_string($rawSortField) && in_array($rawSortField, $allowedSorts, true) ? $rawSortField : 'nivel_sugerido';
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'asc');
        $direction = is_string($rawSortOrder) && strtolower($rawSortOrder) === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sortField, $direction)->orderBy('nombre');

        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) && (int) $rawSize > 0 ? (int) $rawSize : 10;

        $paginator = $query->paginate($perPage);

        $data = $paginator->getCollection()->map(static function (PuestoCargo $puesto): array {
            return [
                'id' => $puesto->id,
                'codigo' => $puesto->codigo,
                'nombre' => $puesto->nombre,
                'nivel_sugerido' => $puesto->nivel_sugerido,
                'descripcion' => $puesto->descripcion ?? '',
                'activo' => $puesto->activo,
                'actions' => '',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'totalCount' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'pageSize' => $paginator->perPage(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }

    public function storePuesto(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', 'unique:puestos_cargos,codigo'],
            'nombre' => ['required', 'string', 'max:255'],
            'nivel_sugerido' => ['required', 'integer', 'min:1', 'max:20'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'activo' => ['nullable', 'boolean'],
        ]);

        PuestoCargo::create([
            'codigo' => strtoupper(trim($validated['codigo'])),
            'nombre' => trim($validated['nombre']),
            'nivel_sugerido' => (int) $validated['nivel_sugerido'],
            'descripcion' => $validated['descripcion'] ?? null,
            'activo' => array_key_exists('activo', $validated) ? (bool) $validated['activo'] : true,
        ]);

        return redirect()->route('admin.organigrama.puestos.index')
            ->with('success', 'Puesto o cargo creado correctamente.');
    }

    public function updatePuesto(Request $request, PuestoCargo $puesto): RedirectResponse
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', Rule::unique('puestos_cargos', 'codigo')->ignore($puesto->id)],
            'nombre' => ['required', 'string', 'max:255'],
            'nivel_sugerido' => ['required', 'integer', 'min:1', 'max:20'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $puesto->update([
            'codigo' => strtoupper(trim($validated['codigo'])),
            'nombre' => trim($validated['nombre']),
            'nivel_sugerido' => (int) $validated['nivel_sugerido'],
            'descripcion' => $validated['descripcion'] ?? null,
            'activo' => array_key_exists('activo', $validated) ? (bool) $validated['activo'] : false,
        ]);

        return redirect()->route('admin.organigrama.puestos.index')
            ->with('success', 'Puesto o cargo actualizado correctamente.');
    }

    public function destroyPuesto(PuestoCargo $puesto): RedirectResponse
    {
        if ($puesto->asignaciones()->withTrashed()->exists()) {
            return redirect()->route('admin.organigrama.puestos.index')
                ->with('error', 'No se puede eliminar el puesto porque tiene historial de usuarios adscritos.');
        }

        $puesto->delete();

        return redirect()->route('admin.organigrama.puestos.index')
            ->with('success', 'Puesto o cargo eliminado correctamente.');
    }

    public function dataAsignaciones(Request $request): JsonResponse
    {
        $incluirHistorial = $request->boolean('historial');
        $asignacionesEnVivo = $this->organigramaService->asignacionesEnVivoHabilitadas();
        $borradorActivo = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_BORRADOR)
            ->latest('id')
            ->first();
        $versionVigente = $this->organigramaService->versionVigente();

        $versionReferencia = ($asignacionesEnVivo && $versionVigente instanceof OrganigramaVersion)
            ? $versionVigente
            : ($borradorActivo ?? $versionVigente);

        if (! $versionReferencia instanceof OrganigramaVersion && ! $incluirHistorial) {
            return response()->json([
                'data' => [],
                'totalCount' => 0,
                'page' => 1,
                'pageSize' => 10,
                'totalPages' => 1,
            ]);
        }

        $query = $incluirHistorial
            ? OrganigramaAsignacion::withTrashed()->with(['area.dependencia', 'usuario', 'puestoCargo', 'version'])
            : OrganigramaAsignacion::query()
                ->with(['area.dependencia', 'usuario', 'puestoCargo', 'version'])
                ->where('organigrama_version_id', $versionReferencia->id)
                ->where('activo', true);

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->whereHas('area', static fn ($aq) => $aq->where('nombre', 'like', "%{$search}%")->orWhere('codigo', 'like', "%{$search}%"))
                    ->orWhereHas('usuario', static fn ($uq) => $uq->where('nombres', 'like', "%{$search}%")->orWhere('apellido_paterno', 'like', "%{$search}%")->orWhere('correo', 'like', "%{$search}%"))
                    ->orWhereHas('puestoCargo', static fn ($pq) => $pq->where('nombre', 'like', "%{$search}%"));
            });
        }

        $allowedSorts = ['es_titular', 'fecha_inicio', 'activo'];
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'es_titular');
        $sortField = is_string($rawSortField) && in_array($rawSortField, $allowedSorts, true) ? $rawSortField : 'es_titular';
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');
        $direction = is_string($rawSortOrder) && strtolower($rawSortOrder) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortField, $direction)->orderByDesc('fecha_inicio')->orderBy('area_id');

        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) && (int) $rawSize > 0 ? (int) $rawSize : 10;

        $paginator = $query->paginate($perPage);

        $ssoOrganigramaSync = $this->organigramaService->esGestionadoPorSso();

        $data = $paginator->getCollection()->map(function (OrganigramaAsignacion $asig) use ($asignacionesEnVivo, $ssoOrganigramaSync): array {
            $usuarioNombre = $asig->usuario instanceof Usuario
                ? $this->organigramaService->formatearNombreUsuario($asig->usuario)
                : '—';
            $versionEditable = $asig->version !== null
                && ($asig->version->esBorrador() || ($asignacionesEnVivo && $asig->version->esDefinitiva()));
            $esEditable = ! $ssoOrganigramaSync && $asig->deleted_at === null && $asig->activo && $versionEditable;

            return [
                'id' => $asig->id,
                'version_numero' => $asig->version->numero_version ?? '—',
                'area_id' => $asig->area_id,
                'area_nombre' => $asig->area->nombre ?? '—',
                'usuario_id' => $asig->usuario_id,
                'usuario_nombre' => $usuarioNombre,
                'usuario_correo' => $asig->usuario->correo ?? '',
                'puesto_cargo_id' => $asig->puesto_cargo_id,
                'puesto_nombre' => $asig->puestoCargo->nombre ?? '—',
                'es_titular' => $asig->es_titular,
                'fecha_inicio' => $asig->fecha_inicio?->format('Y-m-d') ?? '',
                'fecha_fin' => $asig->fecha_fin?->format('Y-m-d') ?? '',
                'activo' => $asig->activo && $asig->deleted_at === null,
                'eliminado' => $asig->deleted_at !== null,
                'documento_numero' => $asig->documento_numero ?? '',
                'documento_fecha' => $asig->documento_fecha?->format('Y-m-d') ?? '',
                'documento_url' => ($asig->documento_archivo_path || ((bool) $asig->sso_managed && ! empty($asig->uuid) && (! empty($asig->documento_archivo_sha256) || ! empty($asig->documento_archivo_nombre))))
                    ? route('admin.organigrama.areas.asignaciones.documento', ['asignacionId' => $asig->id])
                    : null,
                'editable' => $esEditable,
                'actions' => '',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'totalCount' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'pageSize' => $paginator->perPage(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }

    public function storeDependencia(Request $request): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', 'unique:dependencias,codigo'],
            'siglas' => ['nullable', 'string', 'max:50'],
            'nombre' => ['required', 'string', 'max:255'],
            'activo' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $this->organigramaService->guardarDependencia($validated, $actor, null, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.dependencias.index')
            ->with('success', 'Dependencia creada correctamente.');
    }

    public function updateDependencia(Request $request, Dependencia $dependencia): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', Rule::unique('dependencias', 'codigo')->ignore($dependencia->id)],
            'siglas' => ['nullable', 'string', 'max:50'],
            'nombre' => ['required', 'string', 'max:255'],
            'activo' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $this->organigramaService->guardarDependencia($validated, $actor, $dependencia, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.dependencias.index')
            ->with('success', 'Dependencia actualizada correctamente.');
    }

    public function destroyDependencia(Request $request, Dependencia $dependencia): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $password = $request->input('password');
        $this->organigramaService->eliminarDependencia($dependencia, $actor, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.dependencias.index')
            ->with('success', 'Dependencia eliminada correctamente.');
    }

    public function storeArea(Request $request): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'dependencia_id' => ['required', 'integer', 'exists:dependencias,id'],
            'area_padre_id' => ['nullable', 'integer', 'exists:areas,id'],
            'tipo_unidad_id' => ['required', 'integer', 'exists:catalogos,id'],
            'nivel_jerarquico' => ['required', 'integer', 'min:1', 'max:20'],
            'codigo' => ['required', 'string', 'max:60', 'unique:areas,codigo'],
            'siglas' => ['nullable', 'string', 'max:50'],
            'nombre' => ['required', 'string', 'max:255'],
            'activo' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $this->organigramaService->guardarArea($validated, $actor, null, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.areas.index')
            ->with('success', 'Área registrada y sincronizada con el borrador del organigrama.');
    }

    public function updateArea(Request $request, Area $area): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'dependencia_id' => ['required', 'integer', 'exists:dependencias,id'],
            'area_padre_id' => ['nullable', 'integer', 'exists:areas,id'],
            'tipo_unidad_id' => ['required', 'integer', 'exists:catalogos,id'],
            'nivel_jerarquico' => ['required', 'integer', 'min:1', 'max:20'],
            'codigo' => ['required', 'string', 'max:60', Rule::unique('areas', 'codigo')->ignore($area->id)],
            'siglas' => ['nullable', 'string', 'max:50'],
            'nombre' => ['required', 'string', 'max:255'],
            'activo' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $this->organigramaService->guardarArea($validated, $actor, $area, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.areas.index')
            ->with('success', 'Área actualizada en el borrador del organigrama.');
    }

    public function destroyArea(Request $request, Area $area): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $password = $request->input('password');
        $this->organigramaService->eliminarArea($area, $actor, is_string($password) ? $password : null);

        return redirect()->route('admin.organigrama.areas.index')
            ->with('success', 'Área eliminada del borrador correctamente.');
    }

    public function storeAsignacion(Request $request): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'usuario_id' => ['required', 'integer', 'exists:usuarios,id'],
            'puesto_cargo_id' => ['required', 'integer', 'exists:puestos_cargos,id'],
            'es_titular' => ['nullable', 'boolean'],
            'cerrar_titularidad_anterior' => ['nullable', 'boolean'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'activo' => ['nullable', 'boolean'],
            'documento_numero' => ['nullable', 'string', 'max:120'],
            'documento_fecha' => ['nullable', 'date'],
            'documento_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $docFile = $request->file('documento_pdf');
        $documentoPdf = $docFile instanceof UploadedFile ? $docFile : null;

        $this->organigramaService->guardarAsignacion(
            $validated,
            $actor,
            null,
            is_string($password) ? $password : null,
            $documentoPdf
        );

        return redirect()->route('admin.organigrama.asignaciones.index')
            ->with('success', 'Adscripción de usuario guardada correctamente.');
    }

    public function updateAsignacion(Request $request, OrganigramaAsignacion $asignacion): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'usuario_id' => ['required', 'integer', 'exists:usuarios,id'],
            'puesto_cargo_id' => ['required', 'integer', 'exists:puestos_cargos,id'],
            'es_titular' => ['nullable', 'boolean'],
            'cerrar_titularidad_anterior' => ['nullable', 'boolean'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'activo' => ['nullable', 'boolean'],
            'documento_numero' => ['nullable', 'string', 'max:120'],
            'documento_fecha' => ['nullable', 'date'],
            'documento_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');
        $docFile = $request->file('documento_pdf');
        $documentoPdf = $docFile instanceof UploadedFile ? $docFile : null;

        try {
            $this->organigramaService->guardarAsignacion(
                $validated,
                $actor,
                $asignacion,
                is_string($password) ? $password : null,
                $documentoPdf
            );
        } catch (OrganigramaInmutableException $e) {
            return redirect()->route('admin.organigrama.asignaciones.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.organigrama.asignaciones.index')
            ->with('success', 'Adscripción actualizada correctamente.');
    }

    public function intercambiarTitulares(Request $request): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'area_a_id' => ['required', 'integer', 'exists:areas,id'],
            'area_b_id' => ['required', 'integer', 'exists:areas,id', 'different:area_a_id'],
            'documento_numero' => ['nullable', 'string', 'max:120'],
            'documento_fecha' => ['nullable', 'date'],
            'documento_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'password' => ['nullable', 'string'],
        ], [
            'area_b_id.different' => 'Debes seleccionar dos áreas distintas para intercambiar sus titulares.',
        ]);

        $password = $request->input('password');
        $docFile = $request->file('documento_pdf');
        $documentoPdf = $docFile instanceof UploadedFile ? $docFile : null;
        $docNumero = isset($validated['documento_numero']) && is_string($validated['documento_numero'])
            ? $validated['documento_numero']
            : null;
        $docFecha = isset($validated['documento_fecha']) && is_string($validated['documento_fecha'])
            ? $validated['documento_fecha']
            : null;

        $this->organigramaService->intercambiarTitulares(
            (int) $validated['area_a_id'],
            (int) $validated['area_b_id'],
            $actor,
            is_string($password) ? $password : null,
            $docNumero,
            $docFecha,
            $documentoPdf
        );

        return redirect()->route('admin.organigrama.asignaciones.index')
            ->with('success', 'Intercambio atómico de titulares aplicado correctamente.');
    }

    public function descargarDocumentoAsignacion(int $asignacionId): StreamedResponse|Response
    {
        /** @var OrganigramaAsignacion $asignacion */
        $asignacion = OrganigramaAsignacion::withTrashed()->findOrFail($asignacionId);
        $disk = $this->organigramaService->actasDisk();
        $nombre = $asignacion->documento_archivo_nombre ?: "nombramiento_{$asignacion->id}.pdf";

        if ($asignacion->documento_archivo_path && Storage::disk($disk)->exists($asignacion->documento_archivo_path)) {
            return Storage::disk($disk)->download(
                $asignacion->documento_archivo_path,
                $nombre,
                [
                    'X-Documento-SHA256' => (string) $asignacion->documento_archivo_sha256,
                ]
            );
        }

        $rawBaseUrl = config('sso.base_url');
        $baseUrl = is_string($rawBaseUrl) ? rtrim(trim($rawBaseUrl), '/') : '';

        if ((bool) $asignacion->sso_managed === true && ! empty($asignacion->uuid) && $baseUrl !== '') {
            $rawAppKey = config('sso.app_key');
            $appKey = is_string($rawAppKey) ? $rawAppKey : '';
            $rawApiSecret = config('sso.api_secret');
            $apiSecret = is_string($rawApiSecret) ? $rawApiSecret : '';

            try {
                $ssoResponse = Http::timeout(20)
                    ->withHeaders([
                        'X-SSO-App-Key' => $appKey,
                        'X-SSO-Api-Secret' => $apiSecret,
                    ])
                    ->get($baseUrl . '/sso/server/organigrama/nombramientos/' . $asignacion->uuid);
            } catch (\Throwable) {
                abort(404, 'No se pudo obtener el documento de nombramiento desde el SSO Central.');
            }

            if ($ssoResponse->status() !== 200) {
                abort(404, 'No se pudo obtener el documento de nombramiento desde el SSO Central.');
            }

            $body = $ssoResponse->body();
            $actualSha256 = hash('sha256', $body);
            $headerSha256 = trim($ssoResponse->header('X-Content-SHA256'));

            if ($headerSha256 !== '' && ! hash_equals(strtolower($headerSha256), $actualSha256)) {
                abort(502, 'Error de integridad SHA-256 al descargar el documento desde el SSO.');
            }

            if ($asignacion->documento_archivo_sha256 !== null && trim($asignacion->documento_archivo_sha256) !== '') {
                if (! hash_equals(strtolower(trim($asignacion->documento_archivo_sha256)), $actualSha256)) {
                    abort(502, 'Error de integridad SHA-256 al descargar el documento desde el SSO.');
                }
            }

            return response($body, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . str_replace(['"', "\r", "\n"], '', $nombre) . '"',
                'X-Documento-SHA256' => $actualSha256,
            ]);
        }

        abort(404, 'El documento de aval no se encuentra disponible.');
    }

    public function actualizarModoAsignaciones(Request $request): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $enVivo = $request->boolean('asignaciones_en_vivo');
        $password = $request->input('password');

        $this->organigramaService->actualizarModoAsignaciones(
            $enVivo,
            $actor,
            is_string($password) ? $password : null
        );

        return redirect()->route('admin.organigrama.asignaciones.index')
            ->with('success', $enVivo
                ? 'Modo Flexible activado: los cambios de personal se aplicarán en vivo sobre la estructura vigente.'
                : 'Modo Estricto activado: cada cambio de personal exigirá documento PDF de aval (Nombramiento).');
    }

    public function destroyAsignacion(Request $request, OrganigramaAsignacion $asignacion): RedirectResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $password = $request->input('password');

        try {
            $this->organigramaService->eliminarAsignacion($asignacion, $actor, is_string($password) ? $password : null);
        } catch (OrganigramaInmutableException $e) {
            return redirect()->route('admin.organigrama.asignaciones.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.organigrama.asignaciones.index')
            ->with('success', 'Adscripción eliminada correctamente.');
    }
}
