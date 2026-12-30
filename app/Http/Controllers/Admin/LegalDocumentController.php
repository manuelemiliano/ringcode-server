<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class LegalDocumentController extends Controller
{
    /**
     * @return View
     */
    public function index(): View
    {
        return view('admin.legal.index', ['pageTitle' => 'Documentos legales']);
    }

    /**
     * Genera una nueva versión (Borrador) basada en la última publicada.
     * * @param Documento $legal
     * @return RedirectResponse
     */
    public function createVersion(Documento $legal): RedirectResponse
    {
        $ultima = $legal->ultimaVersion;
        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($ultima && $ultima->cat_status == $idBorrador) {
            return redirect()->route('admin.legal.edit', $legal->id)
                ->with('warning', 'Ya existe un borrador pendiente (v'.$ultima->version.'). Redirigiendo a edición.');
        }

        $nuevaVersionNumero = number_format((float) ($ultima->version ?? 0.9) + 0.1, 1);

        DocumentoVersion::create([
            'documento_id' => $legal->id,
            'version' => $nuevaVersionNumero,
            'contenido' => $ultima->contenido ?? '',
            'cat_status' => $idBorrador,
            'fecha_publicacion' => null,
        ]);

        return redirect()->route('admin.legal.edit', $legal->id)
            ->with('success', "Nueva versión v$nuevaVersionNumero creada. Ya puedes editarla.");
    }

    /**
     * @param Request $request
     * @param Documento $legal
     * @return RedirectResponse
     */
    public function update(Request $request, Documento $legal): RedirectResponse
    {
        $request->validate([
            'nombre' => 'required|max:255',
            'cat_tipo_documento' => 'required|exists:catalogos,id',
            'roles' => 'required|array|min:1',
            'contenido' => 'required|string',
        ]);

        DB::transaction(function () use ($request, $legal) {
            $legal->update([
                'nombre' => $request->nombre,
                'cat_tipo_documento' => $request->cat_tipo_documento,
                'obligatorio' => $request->has('obligatorio'),
            ]);

            // CORRECCIÓN NIVEL 9: Sync espera array, input devuelve mixed.
            $rawRoles = $request->input('roles');
            $roles = is_array($rawRoles) ? $rawRoles : [];
            $legal->roles()->sync($roles);

            if ($legal->ultimaVersion) {
                $legal->ultimaVersion->update([
                    'contenido' => $request->contenido,
                ]);
            }
        });

        return redirect()->route('admin.legal.index')->with('success', 'Borrador actualizado correctamente.');
    }

    /**
     * @param Documento $legal
     * @return View|RedirectResponse
     */
    public function edit(Documento $legal): View|RedirectResponse
    {
        $ultimaVersion = $legal->ultimaVersion;

        if (! $ultimaVersion) {
            return back()->with('error', 'Error de integridad: El documento no tiene versiones.');
        }

        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($ultimaVersion->cat_status != $idBorrador) {
            return back()->with('warning', 'El documento ya está publicado. Para modificarlo, debes crear una nueva versión.');
        }

        return view('admin.legal.form', [
            'documento' => $legal,
            'version' => $ultimaVersion,
            'roles' => Role::all(),
            'tipos' => Catalogo::getOpciones('SYS_TIPO_DOC'),
            'selectedRoles' => $legal->roles->pluck('id')->toArray(),
            'pageTitle' => 'Editar documento',
        ]);
    }

    /**
     * @param Documento $legal
     * @return RedirectResponse
     */
    public function publish(Documento $legal): RedirectResponse
    {
        $versionBorrador = $legal->ultimaVersion;

        if (! $versionBorrador) {
            return back()->with('error', 'No se encontró ninguna versión para este documento.');
        }

        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($versionBorrador->cat_status != $idBorrador) {
            return back()->with('error', 'La última versión no es un borrador o ya fue publicada.');
        }

        DB::transaction(function () use ($legal, $versionBorrador) {
            $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');
            $idObsoleto = Catalogo::where('catalogo', 'DOC_OBSOLETO')->value('id');

            $versionAnterior = $legal->versionActual;

            if ($versionAnterior) {
                $versionAnterior->update(['cat_status' => $idObsoleto]);
            }

            $versionBorrador->update([
                'cat_status' => $idPublicado,
                'fecha_publicacion' => now(),
            ]);
        });

        return redirect()->route('admin.legal.index')
            ->with('success', 'Documento publicado correctamente. Ahora es visible para los usuarios.');
    }

    /**
     * API DataTables.
     * * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = Documento::with(['tipo', 'roles', 'versionActual', 'ultimaVersion.estatus']);

        // 1. Búsqueda (FIX NIVEL 9)
        // input() devuelve mixed. Validamos que sea string antes de usarlo.
        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            $query->where(function ($q) use ($search) {
                /** @var \Illuminate\Database\Eloquent\Builder<Documento> $q */
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        // 2. Ordenamiento (FIX NIVEL 9)
        // Validamos explícitamente que sea string para evitar cast ciego (string) mixed
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortField = is_string($rawSortField) ? $rawSortField : 'created_at';
        
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');
        $sortOrder = is_string($rawSortOrder) ? $rawSortOrder : 'desc';

        if ($sortField === 'null' || $sortField === '') {
            $sortField = 'created_at';
        }

        if ($sortOrder === 'null' || $sortOrder === '') {
            $sortOrder = 'desc';
        }

        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortField, $direction);

        // 3. Paginación (FIX NIVEL 9)
        // KTDataTable envía 'size'; soportamos 'pageSize' como respaldo y acotamos el rango
        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? max(1, min((int) $rawSize, 100)) : 10;

        $docs = $query->paginate($perPage);

        $data = $docs->getCollection()->transform(function ($doc) {
            /** @var Documento $doc */
            $publicada = $doc->versionActual;
            $ultima = $doc->ultimaVersion;

            return [
                'id' => $doc->id,
                'nombre' => $doc->nombre,
                'slug' => $doc->slug,
                'tipo' => $doc->tipo->etiqueta ?? 'N/A',
                'v_publica' => $publicada ? $publicada->version : null,
                'v_ultima' => $ultima ? $ultima->version : null,
                'status_ultimo' => $ultima ? $ultima->estatus->catalogo : null,
                'roles_count' => $doc->roles->count(),
                'roles_names' => $doc->roles->pluck('name')->implode(', '),
                'obligatorio' => $doc->obligatorio,
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $docs->total(),
            'page' => $docs->currentPage(),
            'pageSize' => $docs->perPage(),
            'totalPages' => $docs->lastPage(),
        ]);
    }

    /**
     * @return View
     */
    public function create(): View
    {
        return view('admin.legal.form', [
            'documento' => new Documento(),
            'version' => new DocumentoVersion(),
            'roles' => Role::all(),
            'tipos' => Catalogo::getOpciones('SYS_TIPO_DOC'),
            'selectedRoles' => [],
            'pageTitle' => 'Nuevo documento legal',
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'nombre' => 'required|max:255',
            'slug' => 'required|unique:documentos,slug|alpha_dash',
            'cat_tipo_documento' => 'required|exists:catalogos,id',
            'roles' => 'required|array|min:1',
            'contenido' => 'required|string',
        ]);

        DB::transaction(function () use ($request) {
            $doc = Documento::create([
                'nombre' => $request->nombre,
                'slug' => $request->slug,
                'cat_tipo_documento' => $request->cat_tipo_documento,
                'obligatorio' => $request->has('obligatorio'),
            ]);

            // CORRECCIÓN NIVEL 9: Sync espera array, input devuelve mixed.
            $rawRoles = $request->input('roles');
            $roles = is_array($rawRoles) ? $rawRoles : [];
            $doc->roles()->sync($roles);

            $estatusBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->first();
            if ($estatusBorrador) {
                DocumentoVersion::create([
                    'documento_id' => $doc->id,
                    'version' => '1.0',
                    'contenido' => $request->contenido,
                    'cat_status' => $estatusBorrador->id,
                    'fecha_publicacion' => null,
                ]);
            }
        });

        return redirect()->route('admin.legal.index')->with('success', 'Documento creado. La versión 1.0 está en Borrador.');
    }

    /**
     * Muestra el documento renderizado (Markdown -> HTML).
     * * @param Documento $legal
     * @return View
     */
    public function show(Documento $legal): View
    {
        $ultimaVersion = $legal->versiones()->latest()->first();

        $Parsedown = new \Parsedown();
        /** @var string $contenido */
        $contenido = $ultimaVersion ? $ultimaVersion->contenido : '';
        $htmlContent = $Parsedown->text($contenido);
        $pageTitle = 'Documento borrador';

        return view('admin.legal.show', compact('legal', 'ultimaVersion', 'htmlContent', 'pageTitle'));
    }
}