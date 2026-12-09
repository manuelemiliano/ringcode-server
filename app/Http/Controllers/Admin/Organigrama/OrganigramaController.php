<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Organigrama;

use App\Exceptions\OrganigramaInmutableException;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Dependencia;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Usuario;
use App\Services\Organigrama\MermaidOrganigramaImportService;
use App\Services\Organigrama\OrganigramaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganigramaController extends Controller
{
    public function __construct(
        private readonly OrganigramaService $organigramaService,
        private readonly MermaidOrganigramaImportService $mermaidImportService
    ) {
    }

    public function index(Request $request): View
    {
        $versiones = OrganigramaVersion::query()
            ->with('emisor')
            ->orderByRaw("CASE estado WHEN 'borrador' THEN 0 WHEN 'definitiva' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->get();

        $versionSeleccionadaId = $request->integer('version_id') ?: null;
        $versionActual = null;

        if ($versionSeleccionadaId !== null) {
            $versionActual = $versiones->firstWhere('id', $versionSeleccionadaId);
        }

        if (! $versionActual instanceof OrganigramaVersion) {
            $versionActual = $versiones->firstWhere('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
                ?? $versiones->firstWhere('estado', OrganigramaVersion::ESTADO_BORRADOR);
        }

        if (! $versionActual instanceof OrganigramaVersion) {
            /** @var Usuario|null $actor */
            $actor = $request->user();
            $versionActual = $this->organigramaService->obtenerOCrearBorradorActivo($actor);
            $versiones = OrganigramaVersion::query()->with('emisor')->orderByDesc('id')->get();
        }

        $borradorActivo = $versiones->firstWhere('estado', OrganigramaVersion::ESTADO_BORRADOR);
        $versionVigente = $versiones->firstWhere('estado', OrganigramaVersion::ESTADO_DEFINITIVA);

        $dependencias = Dependencia::query()->where('activo', true)->orderBy('nombre')->get();
        $tiposUnidad = $this->organigramaService->obtenerTiposUnidad(true);
        $puestos = PuestoCargo::query()->where('activo', true)->orderBy('nivel_sugerido')->orderBy('nombre')->get();
        $usuarios = Usuario::query()->orderBy('nombres')->orderBy('apellido_paterno')->get(['id', 'usuario', 'nombres', 'apellido_paterno', 'apellido_materno', 'correo']);
        $areasDisponibles = Area::query()->where('activo', true)->orderBy('nivel_jerarquico')->orderBy('nombre')->get();

        $ultimasAuditorias = OrganigramaAuditoria::query()
            ->with(['usuario', 'version'])
            ->latest('created_at')
            ->limit(15)
            ->get();

        return view('admin.organigrama.index', [
            'pageTitle' => 'Organigrama',
            'versiones' => $versiones,
            'versionActual' => $versionActual,
            'borradorActivo' => $borradorActivo,
            'versionVigente' => $versionVigente,
            'requierePassword' => $this->organigramaService->requierePasswordParaModificar(),
            'dependencias' => $dependencias,
            'tiposUnidad' => $tiposUnidad,
            'puestos' => $puestos,
            'usuarios' => $usuarios,
            'areasDisponibles' => $areasDisponibles,
            'ultimasAuditorias' => $ultimasAuditorias,
        ]);
    }

    public function treeData(Request $request): JsonResponse
    {
        $versionId = $request->integer('version_id') ?: null;
        $dependenciaId = $request->integer('dependencia_id') ?: null;

        $version = $versionId !== null
            ? OrganigramaVersion::with('emisor')->find($versionId)
            : ($this->organigramaService->versionVigente()
                ?? OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->latest('id')->first());

        if (! $version instanceof OrganigramaVersion) {
            return response()->json([
                'version' => null,
                'nodos' => [],
                'requiere_password' => $this->organigramaService->requierePasswordParaModificar(),
            ]);
        }

        $nodos = $this->organigramaService->obtenerNodosPlanosParaDiagrama($version, $dependenciaId);

        return response()->json([
            'version' => [
                'id' => $version->id,
                'numero_version' => $version->numero_version,
                'estado' => $version->estado,
                'es_vigente' => $version->es_vigente,
                'es_inmutable' => $version->esInmutable(),
                'acta_numero' => $version->acta_numero,
                'acta_fecha' => $version->acta_fecha?->format('Y-m-d'),
                'acta_archivo_nombre' => $version->acta_archivo_nombre,
                'acta_archivo_sha256' => $version->acta_archivo_sha256,
                'hash_sha256' => $version->hash_sha256,
                'emitida_en' => $version->emitida_en?->format('Y-m-d H:i'),
                'acta_url' => $version->acta_archivo_path
                    ? route('admin.organigrama.acta', $version)
                    : null,
            ],
            'nodos' => $nodos,
            'requiere_password' => $this->organigramaService->requierePasswordParaModificar(),
        ]);
    }

    public function crearBorrador(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        if ($this->organigramaService->requierePasswordParaModificar()) {
            $this->organigramaService->verificarPassword(
                $actor,
                $request->string('password')->toString(),
                null,
                'version_borrador_creada'
            );
        }

        $baseVersionId = $request->integer('base_version_id') ?: null;
        $versionBase = $baseVersionId !== null ? OrganigramaVersion::find($baseVersionId) : null;

        $borrador = $this->organigramaService->obtenerOCrearBorradorActivo($actor, $versionBase);

        return response()->json([
            'message' => "Borrador {$borrador->numero_version} cargado y listo para edición.",
            'version' => $borrador,
        ]);
    }

    public function guardarNodo(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $areaId = $request->integer('area_id') ?: null;
        $area = $areaId !== null ? Area::findOrFail($areaId) : null;
        $versionId = $request->integer('version_id') ?: null;
        $borradorObjetivo = $versionId !== null
            ? OrganigramaVersion::where('id', $versionId)->where('estado', OrganigramaVersion::ESTADO_BORRADOR)->first()
            : null;

        $validated = $request->validate([
            'dependencia_id' => ['required', 'integer', 'exists:dependencias,id'],
            'area_padre_id' => ['nullable', 'integer', 'exists:areas,id'],
            'tipo_unidad_id' => ['required', 'integer', 'exists:catalogos,id'],
            'nivel_jerarquico' => ['required', 'integer', 'min:1', 'max:20'],
            'codigo' => [
                'required',
                'string',
                'max:60',
                Rule::unique('areas', 'codigo')->ignore($area?->id),
            ],
            'siglas' => ['nullable', 'string', 'max:50'],
            'nombre' => ['required', 'string', 'max:255'],
            'orden' => ['nullable', 'integer', 'min:0'],
            'titular_usuario_id' => ['nullable', 'integer', 'exists:usuarios,id'],
            'titular_puesto_cargo_id' => ['nullable', 'integer', 'exists:puestos_cargos,id'],
            'password' => ['nullable', 'string'],
        ]);

        $password = $request->input('password');

        try {
            $guardada = $this->organigramaService->guardarArea(
                data: $validated,
                actor: $actor,
                area: $area,
                password: is_string($password) ? $password : null,
                borradorObjetivo: $borradorObjetivo
            );
        } catch (OrganigramaInmutableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $borrador = $borradorObjetivo ?? $this->organigramaService->obtenerOCrearBorradorActivo($actor);

        return response()->json([
            'message' => $area ? 'Unidad actualizada correctamente en el borrador.' : 'Unidad creada correctamente en el borrador.',
            'area' => $guardada,
            'borrador_id' => $borrador->id,
            'borrador_version' => $borrador->numero_version,
        ]);
    }

    public function eliminarNodo(Request $request, Area $area): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $password = $request->input('password');

        try {
            $this->organigramaService->eliminarArea(
                area: $area,
                actor: $actor,
                password: is_string($password) ? $password : null
            );
        } catch (OrganigramaInmutableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => 'Unidad eliminada del borrador correctamente.',
        ]);
    }

    public function emitir(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'version_id' => ['required', 'integer', 'exists:organigrama_versiones,id'],
            'acta_numero' => ['required', 'string', 'max:120'],
            'acta_fecha' => ['required', 'date'],
            'acta_pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'password' => ['required', 'string'],
        ], [
            'acta_pdf.required' => 'Es obligatorio adjuntar el Acta en formato PDF.',
            'acta_pdf.mimes' => 'El Acta debe ser un archivo PDF válido.',
            'password.required' => 'Debes confirmar tu contraseña para emitir la versión definitiva.',
        ]);

        /** @var OrganigramaVersion $borrador */
        $borrador = OrganigramaVersion::findOrFail((int) $validated['version_id']);
        /** @var UploadedFile $actaPdf */
        $actaPdf = $request->file('acta_pdf');

        try {
            $definitiva = $this->organigramaService->emitirVersionDefinitiva(
                borrador: $borrador,
                datosActa: [
                    'acta_numero' => $validated['acta_numero'],
                    'acta_fecha' => $validated['acta_fecha'],
                    'observaciones' => $validated['observaciones'] ?? null,
                ],
                actaPdf: $actaPdf,
                actor: $actor,
                password: (string) $validated['password']
            );
        } catch (OrganigramaInmutableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => "Versión definitiva {$definitiva->numero_version} emitida oficialmente.",
            'version' => $definitiva,
        ]);
    }

    public function descargarActa(OrganigramaVersion $version): StreamedResponse
    {
        $disk = $this->organigramaService->actasDisk();

        if (! $version->acta_archivo_path || ! Storage::disk($disk)->exists($version->acta_archivo_path)) {
            abort(404, 'El archivo del Acta no se encuentra disponible.');
        }

        $nombre = $version->acta_archivo_nombre ?: "acta_organigrama_v{$version->numero_version}.pdf";

        return Storage::disk($disk)->download(
            $version->acta_archivo_path,
            $nombre,
            [
                'X-Acta-SHA256' => (string) $version->acta_archivo_sha256,
            ]
        );
    }

    public function exportarMd(Request $request): Response
    {
        $versionId = $request->integer('version_id') ?: null;
        $dependenciaId = $request->integer('dependencia_id') ?: null;

        $version = $versionId !== null
            ? OrganigramaVersion::find($versionId)
            : ($this->organigramaService->versionVigente()
                ?? OrganigramaVersion::where('estado', OrganigramaVersion::ESTADO_BORRADOR)->latest('id')->first());

        if (! $version instanceof OrganigramaVersion) {
            abort(404, 'No hay ninguna versión de organigrama disponible para exportar.');
        }

        $markdown = $this->mermaidImportService->exportarMermaidMarkdown($version, $dependenciaId);
        $filename = 'organigrama_v' . str_replace('.', '_', $version->numero_version) . '.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Vista ilustrativa de solo lectura con alternancia entre la estructura encapsulada del usuario
     * y el organigrama oficial completo (información organizacional pública).
     */
    public function miEstructura(Request $request): View
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $versionVigente = $this->organigramaService->versionVigente();
        $areasAsignadas = $this->organigramaService->obtenerAreasDeUsuario($actor->id);
        $areasVisiblesIds = $this->organigramaService->obtenerAreasVisiblesParaUsuario($actor);
        $totalAreasOrganigrama = $versionVigente instanceof OrganigramaVersion
            ? $versionVigente->nodos()->count()
            : 0;

        return view('admin.organigrama.mi-estructura', [
            'pageTitle' => 'Mi Organigrama',
            'versionVigente' => $versionVigente,
            'areasAsignadas' => $areasAsignadas,
            'totalAreasVisibles' => count($areasVisiblesIds),
            'totalAreasOrganigrama' => $totalAreasOrganigrama,
        ]);
    }

    /**
     * Devuelve la facción encapsulada del usuario (por defecto) o el organigrama oficial completo
     * en modo solo lectura cuando `alcance=completo`.
     */
    public function miTreeData(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $version = $this->organigramaService->versionVigente();
        $alcance = $request->string('alcance')->toString() === 'completo'
            ? 'completo'
            : 'mi_estructura';

        if (! $version instanceof OrganigramaVersion) {
            return response()->json([
                'version' => null,
                'nodos' => [],
                'alcance' => $alcance,
                'requiere_password' => false,
            ]);
        }

        $versionPayload = [
            'id' => $version->id,
            'numero_version' => $version->numero_version,
            'estado' => $version->estado,
            'es_vigente' => true,
            'es_inmutable' => true,
        ];

        $areasVisibles = $this->organigramaService->obtenerAreasVisiblesParaUsuario($actor, $version->id);
        $todosNodos = $this->organigramaService->obtenerNodosPlanosParaDiagrama($version);

        if ($alcance === 'completo') {
            return response()->json([
                'version' => $versionPayload,
                'nodos' => $todosNodos,
                'alcance' => 'completo',
                'total_unidades' => count($todosNodos),
                'areas_propias_ids' => $areasVisibles,
                'requiere_password' => false,
            ]);
        }

        if ($areasVisibles === []) {
            return response()->json([
                'version' => $versionPayload,
                'nodos' => [],
                'alcance' => 'mi_estructura',
                'total_unidades' => 0,
                'areas_propias_ids' => [],
                'requiere_password' => false,
            ]);
        }

        $nodosFiltrados = array_values(array_map(
            static function (array $nodo) use ($areasVisibles): array {
                $padreId = is_int($nodo['area_padre_id'] ?? null) ? $nodo['area_padre_id'] : null;
                if ($padreId !== null && ! in_array($padreId, $areasVisibles, true)) {
                    $nodo['area_padre_id'] = null;
                    $nodo['parentId'] = null;
                }

                return $nodo;
            },
            array_filter(
                $todosNodos,
                static fn (array $nodo): bool => is_int($nodo['area_id'] ?? null) && in_array($nodo['area_id'], $areasVisibles, true)
            )
        ));

        return response()->json([
            'version' => $versionPayload,
            'nodos' => $nodosFiltrados,
            'alcance' => 'mi_estructura',
            'total_unidades' => count($nodosFiltrados),
            'areas_propias_ids' => $areasVisibles,
            'requiere_password' => false,
        ]);
    }

    /**
     * Exporta a Markdown/Mermaid la facción del usuario (por defecto) o el organigrama oficial completo.
     */
    public function exportarMiMd(Request $request): Response
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $version = $this->organigramaService->versionVigente();
        $alcance = $request->string('alcance')->toString() === 'completo'
            ? 'completo'
            : 'mi_estructura';

        if (! $version instanceof OrganigramaVersion) {
            abort(404, 'No existe una versión oficial vigente del organigrama.');
        }

        if ($alcance === 'completo') {
            $markdown = $this->mermaidImportService->exportarMermaidMarkdown($version);
            $filename = 'organigrama_completo_v' . str_replace('.', '_', $version->numero_version) . '.md';

            return response($markdown, 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $areasVisibles = $this->organigramaService->obtenerAreasVisiblesParaUsuario($actor, $version->id);
        if ($areasVisibles === []) {
            abort(403, 'No tienes áreas asignadas en la versión vigente del organigrama.');
        }

        $markdown = $this->mermaidImportService->exportarMermaidMarkdown($version, null, $areasVisibles);
        $filename = 'mi_organigrama_v' . str_replace('.', '_', $version->numero_version) . '.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function auditoria(): JsonResponse
    {
        $registros = OrganigramaAuditoria::query()
            ->with(['usuario', 'version'])
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn (OrganigramaAuditoria $a): array => [
                'id' => $a->id,
                'accion' => $a->accion,
                'version' => $a->version?->numero_version,
                'usuario' => $a->usuario instanceof Usuario
                    ? $this->organigramaService->formatearNombreUsuario($a->usuario)
                    : 'Sistema',
                'password_verificado' => $a->password_verificado,
                'observaciones' => $a->observaciones,
                'ip_address' => $a->ip_address,
                'created_at' => $a->created_at->format('Y-m-d H:i:s'),
            ]);

        return response()->json(['data' => $registros]);
    }
}
