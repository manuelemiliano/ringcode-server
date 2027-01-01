<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Organigrama;

use App\Exceptions\OrganigramaInmutableException;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaAuditoria;
use App\Models\OrganigramaDelegacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Usuario;
use App\Services\Organigrama\MermaidOrganigramaImportService;
use App\Services\Organigrama\OrganigramaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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
        /** @var Usuario $actor */
        $actor = $request->user();
        $canViewGeneral = $actor->can('organigrama.view');
        $canViewMiEstructura = $actor->can('organigrama.mi_estructura.view');
        abort_unless($canViewGeneral || $canViewMiEstructura, 403);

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

        $ssoOrganigramaSync = $this->organigramaService->esGestionadoPorSso();

        if (! $versionActual instanceof OrganigramaVersion && ! $ssoOrganigramaSync) {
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

        $areasAsignadas = $this->organigramaService->obtenerAreasDeUsuario($actor->id);
        $areasVisiblesIds = $this->organigramaService->obtenerAreasVisiblesParaUsuario($actor);
        $defaultScope = $canViewGeneral ? 'completo' : 'mi_estructura';

        return view('admin.organigrama.index', [
            'pageTitle' => 'Estructura',
            'versiones' => $versiones,
            'versionActual' => $versionActual,
            'borradorActivo' => $borradorActivo,
            'versionVigente' => $versionVigente,
            'requierePassword' => $this->organigramaService->requierePasswordParaModificar(),
            'asignacionesEnVivo' => $this->organigramaService->asignacionesEnVivoHabilitadas(),
            'ssoOrganigramaSync' => $ssoOrganigramaSync,
            'dependencias' => $dependencias,
            'tiposUnidad' => $tiposUnidad,
            'puestos' => $puestos,
            'usuarios' => $usuarios,
            'areasDisponibles' => $areasDisponibles,
            'ultimasAuditorias' => $ultimasAuditorias,
            'areasAsignadas' => $areasAsignadas,
            'totalAreasVisibles' => count($areasVisiblesIds),
            'defaultScope' => $defaultScope,
            'canViewGeneral' => $canViewGeneral,
            'canViewMiEstructura' => $canViewMiEstructura,
        ]);
    }

    public function treeData(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $canViewGeneral = $actor->can('organigrama.view');
        $canViewMiEstructura = $actor->can('organigrama.mi_estructura.view');
        abort_unless($canViewGeneral || $canViewMiEstructura, 403);

        $alcance = $request->string('alcance')->toString() === 'mi_estructura'
            ? 'mi_estructura'
            : 'completo';

        if (! $canViewGeneral) {
            $alcance = 'mi_estructura';
        }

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
                'alcance' => $alcance,
                'areas_propias_ids' => [],
                'total_unidades' => 0,
                'requiere_password' => $this->organigramaService->requierePasswordParaModificar(),
            ]);
        }

        $nodos = $this->organigramaService->obtenerNodosPlanosParaDiagrama($version, $dependenciaId);
        $areasVisibles = $this->organigramaService->obtenerAreasVisiblesParaUsuario($actor, $version->id);

        $titularidadesPropias = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('usuario_id', $actor->id)
            ->where('es_titular', true)
            ->where('activo', true)
            ->pluck('area_id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->all();

        $enriquecerNodos = static function (array $items) use ($titularidadesPropias): array {
            return array_map(static function (array $nodo) use ($titularidadesPropias): array {
                $areaId = is_int($nodo['area_id'] ?? null) ? $nodo['area_id'] : 0;
                $totalAsig = is_int($nodo['total_asignaciones'] ?? null) ? $nodo['total_asignaciones'] : 0;
                $tieneTitular = ! empty($nodo['titular']);
                $nodo['es_mi_titularidad'] = in_array($areaId, $titularidadesPropias, true);
                $nodo['total_adscritos'] = max(0, $totalAsig - ($tieneTitular ? 1 : 0));

                return $nodo;
            }, $items);
        };

        if ($alcance === 'mi_estructura') {
            if ($areasVisibles === []) {
                $nodos = [];
            } else {
                $nodos = array_values(array_map(
                    static function (array $nodo) use ($areasVisibles): array {
                        $padreId = is_int($nodo['area_padre_id'] ?? null) ? $nodo['area_padre_id'] : null;
                        if ($padreId !== null && ! in_array($padreId, $areasVisibles, true)) {
                            $nodo['area_padre_id'] = null;
                            $nodo['parentId'] = null;
                        }

                        return $nodo;
                    },
                    array_filter(
                        $nodos,
                        static fn (array $nodo): bool => is_int($nodo['area_id'] ?? null) && in_array($nodo['area_id'], $areasVisibles, true)
                    )
                ));
            }
        }

        $nodos = $enriquecerNodos($nodos);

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
                'acta_url' => ($version->acta_archivo_path || ((bool) $version->sso_managed && ! empty($version->uuid) && (! empty($version->acta_archivo_sha256) || ! empty($version->acta_archivo_nombre))))
                    ? route('admin.organigrama.acta', $version)
                    : null,
            ],
            'nodos' => $nodos,
            'alcance' => $alcance,
            'areas_propias_ids' => $areasVisibles,
            'total_unidades' => count($nodos),
            'requiere_password' => $this->organigramaService->requierePasswordParaModificar(),
            'asignaciones_en_vivo' => $this->organigramaService->asignacionesEnVivoHabilitadas(),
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
        $passwordStr = is_string($password) ? $password : null;

        // En Modo Flexible, si solo cambió el titular desde la tarjeta sin alterar la estructura de la unidad,
        // aplicamos el cambio en vivo sobre la versión definitiva vigente sin generar borrador ni exigir Acta PDF.
        if (
            $area instanceof Area
            && ! ($borradorObjetivo instanceof OrganigramaVersion)
            && $this->organigramaService->asignacionesEnVivoHabilitadas()
        ) {
            $vigente = $this->organigramaService->versionVigente();
            $nodoVigente = $vigente instanceof OrganigramaVersion
                ? OrganigramaNodo::query()
                    ->where('organigrama_version_id', $vigente->id)
                    ->where('area_id', $area->id)
                    ->first()
                : null;

            if ($vigente instanceof OrganigramaVersion && $nodoVigente instanceof OrganigramaNodo) {
                $nuevoPadre = isset($validated['area_padre_id']) && $validated['area_padre_id'] !== ''
                    ? (int) $validated['area_padre_id']
                    : null;
                $sinCambiosEstructurales =
                    (int) $validated['dependencia_id'] === $area->dependencia_id
                    && $nuevoPadre === $nodoVigente->area_padre_id
                    && (int) $validated['tipo_unidad_id'] === $nodoVigente->tipo_unidad_id
                    && (int) $validated['nivel_jerarquico'] === $nodoVigente->nivel_jerarquico
                    && trim((string) $validated['codigo']) === $area->codigo
                    && (trim((string) ($validated['siglas'] ?? '')) ?: null) === ($area->siglas ?: null)
                    && trim((string) $validated['nombre']) === $area->nombre;

                if ($sinCambiosEstructurales) {
                    $titularUsuarioId = isset($validated['titular_usuario_id']) && $validated['titular_usuario_id'] !== ''
                        ? (int) $validated['titular_usuario_id']
                        : null;
                    $titularPuestoId = isset($validated['titular_puesto_cargo_id']) && $validated['titular_puesto_cargo_id'] !== ''
                        ? (int) $validated['titular_puesto_cargo_id']
                        : null;

                    if ($titularUsuarioId !== null && $titularPuestoId !== null) {
                        $this->organigramaService->guardarAsignacion([
                            'area_id' => $area->id,
                            'usuario_id' => $titularUsuarioId,
                            'puesto_cargo_id' => $titularPuestoId,
                            'es_titular' => true,
                            'activo' => true,
                        ], $actor, null, $passwordStr);

                        return response()->json([
                            'message' => "Titular actualizado en vivo sobre v{$vigente->numero_version} (Modo Flexible).",
                            'area' => $area,
                            'en_vivo' => true,
                            'version_id' => $vigente->id,
                        ]);
                    }

                    if ($titularUsuarioId === null) {
                        $titularActual = OrganigramaAsignacion::query()
                            ->where('organigrama_version_id', $vigente->id)
                            ->where('area_id', $area->id)
                            ->where('es_titular', true)
                            ->where('activo', true)
                            ->first();

                        if ($titularActual instanceof OrganigramaAsignacion) {
                            $this->organigramaService->eliminarAsignacion($titularActual, $actor, $passwordStr);

                            return response()->json([
                                'message' => "Titularidad cerrada en vivo sobre v{$vigente->numero_version} (Modo Flexible).",
                                'area' => $area,
                                'en_vivo' => true,
                                'version_id' => $vigente->id,
                            ]);
                        }
                    }
                }
            }
        }

        try {
            $guardada = $this->organigramaService->guardarArea(
                data: $validated,
                actor: $actor,
                area: $area,
                password: $passwordStr,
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

    public function descargarActa(OrganigramaVersion $version): StreamedResponse|Response
    {
        $disk = $this->organigramaService->actasDisk();
        $nombre = $version->acta_archivo_nombre ?: "acta_organigrama_v{$version->numero_version}.pdf";

        if ($version->acta_archivo_path && Storage::disk($disk)->exists($version->acta_archivo_path)) {
            return Storage::disk($disk)->download(
                $version->acta_archivo_path,
                $nombre,
                [
                    'X-Acta-SHA256' => (string) $version->acta_archivo_sha256,
                ]
            );
        }

        $rawBaseUrl = config('sso.base_url');
        $baseUrl = is_string($rawBaseUrl) ? rtrim(trim($rawBaseUrl), '/') : '';

        if ((bool) $version->sso_managed === true && ! empty($version->uuid) && $baseUrl !== '') {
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
                    ->get($baseUrl . '/sso/server/organigrama/actas/' . $version->uuid);
            } catch (\Throwable) {
                abort(404, 'No se pudo obtener el acta desde el SSO Central.');
            }

            if ($ssoResponse->status() !== 200) {
                abort(404, 'No se pudo obtener el acta desde el SSO Central.');
            }

            $body = $ssoResponse->body();
            $actualSha256 = hash('sha256', $body);
            $headerSha256 = trim($ssoResponse->header('X-Content-SHA256'));

            if ($headerSha256 !== '' && ! hash_equals(strtolower($headerSha256), $actualSha256)) {
                abort(502, 'Error de integridad SHA-256 al descargar el acta desde el SSO.');
            }

            if ($version->acta_archivo_sha256 !== null && trim($version->acta_archivo_sha256) !== '') {
                if (! hash_equals(strtolower(trim($version->acta_archivo_sha256)), $actualSha256)) {
                    abort(502, 'Error de integridad SHA-256 al descargar el acta desde el SSO.');
                }
            }

            return response($body, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . str_replace(['"', "\r", "\n"], '', $nombre) . '"',
                'X-Acta-SHA256' => $actualSha256,
            ]);
        }

        abort(404, 'El archivo del Acta no se encuentra disponible.');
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

        $titularidadesPropias = OrganigramaAsignacion::query()
            ->where('organigrama_version_id', $version->id)
            ->where('usuario_id', $actor->id)
            ->where('es_titular', true)
            ->where('activo', true)
            ->pluck('area_id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->all();

        $enriquecerNodos = static function (array $nodos) use ($titularidadesPropias): array {
            return array_map(static function (array $nodo) use ($titularidadesPropias): array {
                $areaId = is_int($nodo['area_id'] ?? null) ? $nodo['area_id'] : 0;
                $totalAsig = is_int($nodo['total_asignaciones'] ?? null) ? $nodo['total_asignaciones'] : 0;
                $tieneTitular = ! empty($nodo['titular']);
                $esMiTitularidad = in_array($areaId, $titularidadesPropias, true);
                $nodo['es_mi_titularidad'] = $esMiTitularidad;
                $nodo['total_adscritos'] = max(0, $totalAsig - ($tieneTitular ? 1 : 0));

                return $nodo;
            }, $nodos);
        };

        if ($alcance === 'completo') {
            return response()->json([
                'version' => $versionPayload,
                'nodos' => $enriquecerNodos($todosNodos),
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
            'nodos' => $enriquecerNodos($nodosFiltrados),
            'alcance' => 'mi_estructura',
            'total_unidades' => count($nodosFiltrados),
            'areas_propias_ids' => $areasVisibles,
            'requiere_password' => false,
        ]);
    }

    /**
     * Devuelve el equipo adscrito de un área y los permisos delegables disponibles para su Titular vigente.
     */
    public function miEquipo(Request $request, Area $area): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        try {
            $datos = $this->organigramaService->obtenerEquipoAdscritoDeArea($actor, $area->id);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json($datos);
    }

    /**
     * Otorga o actualiza una delegación operativa de un Titular hacia un colaborador adscrito a su área.
     */
    public function guardarDelegacion(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'area_origen_id' => ['required', 'integer', 'exists:areas,id'],
            'usuario_delegado_id' => ['required', 'integer', 'exists:usuarios,id'],
            'heredar_subarbol' => ['required', 'boolean'],
            'areas_especificas_ids' => ['nullable', 'array'],
            'areas_especificas_ids.*' => ['integer', 'exists:areas,id'],
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', 'max:120'],
            'vigente_desde' => ['nullable', 'date'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ], [
            'permisos.required' => 'Debes seleccionar al menos un permiso operativo para delegar.',
            'permisos.min' => 'Debes seleccionar al menos un permiso operativo para delegar.',
            'vigente_hasta.after_or_equal' => 'La fecha de término debe ser igual o posterior a la fecha de inicio.',
        ]);

        try {
            $delegacion = $this->organigramaService->guardarDelegacion($actor, $validated);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json([
            'message' => 'Accesos delegados guardados correctamente.',
            'delegacion' => $delegacion,
        ]);
    }

    /**
     * Revoca manualmente una delegación operativa vigente.
     */
    public function revocarDelegacion(Request $request, OrganigramaDelegacion $delegacion): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $motivo = $request->input('motivo');

        try {
            $this->organigramaService->revocarDelegacion(
                $actor,
                $delegacion,
                is_string($motivo) ? $motivo : null
            );
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json([
            'message' => 'Delegación revocada correctamente.',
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
