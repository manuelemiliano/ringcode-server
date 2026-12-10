<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditPolicy;
use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class PermissionController extends Controller
{
    /**
     * @return View
     */
    public function index(): View
    {
        return view('admin.permissions.index', ['pageTitle' => 'Permisos']);
    }

    /**
     * API DataTables
     * * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = Permission::query();

        // 1. Búsqueda (FIX NIVEL 9)
        // input() devuelve mixed. Validamos que sea string antes de usarlo.
        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            $query->where(function ($q) use ($search) {
                // Ahora $search es string garantizado, seguro para interpolar
                /** @var \Illuminate\Database\Eloquent\Builder<Permission> $q */
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%");
            });
        }

        // 2. Ordenamiento (FIX NIVEL 9)
        // Validamos explícitamente que sea string para evitar el cast (string) mixed
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortField = is_string($rawSortField) ? $rawSortField : 'created_at';
        
        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');
        $sortOrder = is_string($rawSortOrder) ? $rawSortOrder : 'desc';

        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortField, $direction);

        // 3. Paginación (FIX NIVEL 9)
        // Validamos is_numeric antes de castear a int
        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? (int) $rawSize : 10;
        
        $permissions = $query->paginate($perPage);

        // 4. Transformación
        $data = $permissions->getCollection()->transform(function ($perm) {
            /** @var Permission $perm */
            return [
                'id' => $perm->id,
                'name' => $perm->name,
                'slug' => $perm->slug,
                'module' => $perm->module,
                'description' => $perm->description ?? '-',
                'auditable' => $perm->auditable,
                'es_delegable' => (bool) $perm->es_delegable,
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $permissions->total(),
            'page' => $permissions->currentPage(),
            'pageSize' => $permissions->perPage(),
            'totalPages' => $permissions->lastPage(),
        ]);
    }

    /**
     * @return View
     */
    public function create(): View
    {
        // Obtenemos módulos existentes para sugerir en el datalist
        $modules = Permission::select('module')->distinct()->pluck('module');

        return view('admin.permissions.form', [
            'permission' => new Permission(), 
            'modules' => $modules,
            'pageTitle' => 'Nuevo permiso'
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|max:255',
            'slug' => ['required', 'unique:permissions,slug', 'max:255', 'regex:/^[a-z0-9.]+$/i'],
            'module' => 'required|max:255',
            'description' => 'nullable|max:255',
        ]);

        $data = $request->all();
        $data['auditable'] = $request->has('auditable');
        $data['es_delegable'] = ($request->user()?->can('permissions.delegar') ?? false)
            && $request->has('es_delegable');

        Permission::create($data);

        return redirect()->route('admin.permissions.index')->with('success', 'Permiso creado correctamente.');
    }

    /**
     * @param Permission $permission
     * @return View
     */
    public function edit(Permission $permission): View
    {
        $modules = Permission::select('module')->distinct()->pluck('module');
        $pageTitle = 'Editar permiso';
        $auditPolicy = AuditPolicy::query()->forPermission($permission->slug)->first();

        return view('admin.permissions.form', compact('permission', 'modules', 'pageTitle', 'auditPolicy'));
    }

    /**
     * @param Request $request
     * @param Permission $permission
     * @return RedirectResponse
     */
    public function update(Request $request, Permission $permission): RedirectResponse
    {
        $request->validate([
            'name' => 'required|max:255',
            'slug' => ['required','max:255','regex:/^[a-z0-9.]+$/i', Rule::unique('permissions')->ignore($permission->id)],
            'module' => 'required|max:255',
        ]);

        $data = $request->all();
        $data['auditable'] = $request->has('auditable');
        if ($request->user()?->can('permissions.delegar')) {
            $data['es_delegable'] = $request->has('es_delegable');
        } else {
            unset($data['es_delegable']);
        }

        $permission->update($data);

        return redirect()->route('admin.permissions.index')->with('success', 'Permiso actualizado.');
    }

    /**
     * @param Permission $permission
     * @return RedirectResponse
     */
    public function destroy(Permission $permission): RedirectResponse
    {
        $permission->delete();

        return back()->with('success', 'Permiso eliminado.');
    }
}