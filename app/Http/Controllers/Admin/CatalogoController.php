<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class CatalogoController extends Controller
{
    public function index()
    {
        // Si venimos filtrando por un padre, obtenemos sus datos para mostrar el título
        $parentId = request('parent_id');
        $parent = $parentId ? Catalogo::find($parentId) : null;
        $pageTitle = 'Catalogos';

        return view('admin.catalogos.index', compact('parent','pageTitle'));
    }

    /**
     * API DataTables
     */
    public function data(Request $request, $parent_id = null)
    {
        $parentId = $request->input('parent_id');
        
        // Filtramos: Si hay parent_id, traemos hijos. Si no, traemos raíces (agrupadores).
        $query = Catalogo::where('catalogo_id', $parent_id);

        // 1. Búsqueda
        $search = $request->input('search') ?? $request->input('query');
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('etiqueta', 'like', "%{$search}%")
                  ->orWhere('catalogo', 'like', "%{$search}%")
                  ->orWhere('valor', 'like', "%{$search}%");
            });
        }

        // 2. Ordenamiento
        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'orden');
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'asc');
        
        if ($sortField === 'null') $sortField = 'orden';
        $query->orderBy($sortField, $sortOrder);

        // 3. Paginación
        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));
        $catalogos = $query->paginate($perPage);

        // 4. Transformación
        $data = $catalogos->getCollection()->transform(function ($cat) {
            return [
                'id' => $cat->id,
                'etiqueta' => $cat->etiqueta,
                'catalogo' => $cat->catalogo, // Slug interno
                'valor' => $cat->valor ?? '-',
                'orden' => $cat->orden,
                'activo' => $cat->activo === 'true', // Booleano para switch/badge
                'hijos_count' => $cat->hijos()->count(), // Para saber si es carpeta o archivo
                'actions' => 'view'
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $catalogos->total(),
            'page' => $catalogos->currentPage(),
            'pageSize' => $catalogos->perPage(),
            'totalPages' => $catalogos->lastPage()
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'etiqueta' => 'required|max:255',
            'catalogo' => 'required|alpha_dash|max:255|unique:catalogos,catalogo', // Slug único global
            'orden' => 'required|integer',
            'valor' => 'nullable|max:255',
            'parent_id' => 'nullable|exists:catalogos,id'
        ]);

        $data = $request->all();
        $data['catalogo_id'] = $request->parent_id; // Mapeo correcto
        $data['activo'] = $request->has('activo') ? 'true' : 'false';

        Catalogo::create($data);
        
        $this->limpiarCache($request->parent_id);

        return back()->with('success', 'Registro creado correctamente.');
    }

    public function update(Request $request, Catalogo $catalogo)
    {
        $request->validate([
            'etiqueta' => 'required|max:255',
            'catalogo' => ['required', 'alpha_dash', Rule::unique('catalogos')->ignore($catalogo->id)],
            'orden' => 'required|integer',
            'valor' => 'nullable|max:255'
        ]);

        $data = $request->all();
        $data['activo'] = $request->has('activo') ? 'true' : 'false';

        $catalogo->update($data);
        
        $this->limpiarCache($catalogo->catalogo_id);

        return back()->with('success', 'Registro actualizado.');
    }

    public function destroy(Catalogo $catalogo)
    {
        // Validación: No borrar si tiene hijos
        if ($catalogo->hijos()->count() > 0) {
            return back()->with('error', 'No puedes eliminar un agrupador que contiene opciones. Elimina el contenido primero.');
        }

        $parentId = $catalogo->catalogo_id;
        $catalogo->delete();
        
        $this->limpiarCache($parentId);

        return back()->with('success', 'Registro eliminado.');
    }

    public function clearCache()
    {
        Cache::flush(); // Limpia toda la caché o puedes ser específico
        return back()->with('success', 'Caché de catálogos purgada.');
    }

    /**
     * Helper para invalidar la caché específica de un grupo
     */
    private function limpiarCache($parentId)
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