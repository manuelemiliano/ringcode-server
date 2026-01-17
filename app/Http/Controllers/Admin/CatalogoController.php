<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class CatalogoController extends Controller
{
    /**
     * Muestra la vista principal de catálogos.
     * * @return View
     */
    public function index(): View
    {
        $parentId = request('parent_id');
        $parent = $parentId ? Catalogo::find($parentId) : null;
        $pageTitle = 'Catalogos';

        return view('admin.catalogos.index', compact('parent', 'pageTitle'));
    }

    /**
     * API DataTables.
     * * @param Request $request
     * @param int|string|null $parent_id
     * @return JsonResponse
     */
    public function data(Request $request, $parent_id = null): JsonResponse
    {
        $parentId = $request->input('parent_id') ?? $parent_id;

        $query = Catalogo::where('catalogo_id', $parentId);

        $search = $request->input('search') ?? $request->input('query');
        if ($search) {
            $query->where(function ($q) use ($search) {
                /** @var \Illuminate\Database\Eloquent\Builder<Catalogo> $q */
                $q->where('etiqueta', 'like', "%{$search}%")
                    ->orWhere('catalogo', 'like', "%{$search}%")
                    ->orWhere('valor', 'like', "%{$search}%");
            });
        }

        $sortField = (string) ($request->input('sortField') ?? $request->input('sort.field', 'orden'));
        /** @var string $sortOrder */
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'asc');

        if ($sortField === 'null') {
            $sortField = 'orden';
        }
        $query->orderBy($sortField, $sortOrder);

        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));
        $catalogos = $query->paginate($perPage);

        $data = $catalogos->getCollection()->transform(function ($cat) {
            /** @var Catalogo $cat */
            return [
                'id' => $cat->id,
                'etiqueta' => $cat->etiqueta,
                'catalogo' => $cat->catalogo,
                'valor' => $cat->valor ?? '-',
                'orden' => $cat->orden,
                'activo' => $cat->activo === 'true',
                'hijos_count' => $cat->hijos()->count(),
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $catalogos->total(),
            'page' => $catalogos->currentPage(),
            'pageSize' => $catalogos->perPage(),
            'totalPages' => $catalogos->lastPage(),
        ]);
    }

    /**
     * Almacena un nuevo registro de catálogo.
     * * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'etiqueta' => 'required|max:255',
            'catalogo' => 'required|alpha_dash|max:255|unique:catalogos,catalogo',
            'orden' => 'required|integer',
            'valor' => 'nullable|max:255',
            'parent_id' => 'nullable|exists:catalogos,id',
        ]);

        $data = $request->all();
        $data['catalogo_id'] = $request->parent_id;
        $data['activo'] = $request->has('activo') ? 'true' : 'false';

        Catalogo::create($data);

        $this->limpiarCache($request->parent_id);

        return back()->with('success', 'Registro creado correctamente.');
    }

    /**
     * Actualiza un registro existente.
     * * @param Request $request
     * @param Catalogo $catalogo
     * @return RedirectResponse
     */
    public function update(Request $request, Catalogo $catalogo): RedirectResponse
    {
        $request->validate([
            'etiqueta' => 'required|max:255',
            'catalogo' => ['required', 'alpha_dash', Rule::unique('catalogos')->ignore($catalogo->id)],
            'orden' => 'required|integer',
            'valor' => 'nullable|max:255',
        ]);

        $data = $request->all();
        $data['activo'] = $request->has('activo') ? 'true' : 'false';

        $catalogo->update($data);

        $this->limpiarCache($catalogo->catalogo_id);

        return back()->with('success', 'Registro actualizado.');
    }

    /**
     * Elimina un registro del catálogo.
     * * @param Catalogo $catalogo
     * @return RedirectResponse
     */
    public function destroy(Catalogo $catalogo): RedirectResponse
    {
        if ($catalogo->hijos()->count() > 0) {
            return back()->with('error', 'No puedes eliminar un agrupador que contiene opciones. Elimina el contenido primero.');
        }

        $parentId = $catalogo->catalogo_id;
        $catalogo->delete();

        $this->limpiarCache($parentId);

        return back()->with('success', 'Registro eliminado.');
    }

    /**
     * Purgar caché general.
     * * @return RedirectResponse
     */
    public function clearCache(): RedirectResponse
    {
        Cache::flush();

        return back()->with('success', 'Caché de catálogos purgada.');
    }

    /**
     * Helper para invalidar la caché específica de un grupo.
     *
     * @param int|string|null $parentId
     * @return void
     */
    private function limpiarCache($parentId): void
    {
        if ($parentId) {
            // Buscamos al padre para obtener su slug y limpiar la llave correcta
            $padre = Catalogo::find($parentId);
            if ($padre) {
                Cache::forget("cat_children_{$padre->id}");
                Cache::forget("cat_slug_{$padre->catalogo}");
            }
        }
    }
}