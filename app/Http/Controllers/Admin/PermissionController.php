<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PermissionController extends Controller
{
    public function index()
    {
        return view('admin.permissions.index', ['pageTitle' => 'Permisos']);
    }

    /**
     * API DataTables
     */
    public function data(Request $request)
    {
        $query = Permission::query();

        // 1. Búsqueda
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%");
            });
        }

        // 2. Ordenamiento
        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortOrder);

        // 3. Paginación
        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));
        $permissions = $query->paginate($perPage);

        // 4. Transformación
        $data = $permissions->getCollection()->transform(function ($perm) {
            return [
                'id' => $perm->id,
                'name' => $perm->name,
                'slug' => $perm->slug,
                'module' => $perm->module,
                'description' => $perm->description ?? '-',
                'auditable' => $perm->auditable,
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

    public function create()
    {
        // Obtenemos módulos existentes para sugerir en el datalist
        $modules = Permission::select('module')->distinct()->pluck('module');

        return view('admin.permissions.form', ['permission' => new Permission, 'modules' => $modules], ['pageTitle' => 'Nuevo permiso']);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|max:255',
            'slug' => ['required', 'unique:permissions,slug', 'max:255', 'regex:/^[a-zA-Z0-9\.\-_]+$/'],
            'module' => 'required|max:255',
            'description' => 'nullable|max:255',
        ]);

        // Checkbox de auditable
        $data = $request->all();
        $data['auditable'] = $request->has('auditable');

        Permission::create($data);

        return redirect()->route('admin.permissions.index')->with('success', 'Permiso creado correctamente.');
    }

    public function edit(Permission $permission)
    {
        $modules = Permission::select('module')->distinct()->pluck('module');
        $pageTitle = 'Editar permiso';

        return view('admin.permissions.form', compact('permission', 'modules', 'pageTitle'));
    }

    public function update(Request $request, Permission $permission)
    {
        $request->validate([
            'name' => 'required|max:255',
            'slug' => ['required', 'max:255', 'alpha_dash', Rule::unique('permissions')->ignore($permission->id)],
            'module' => 'required|max:255',
        ]);

        $data = $request->all();
        $data['auditable'] = $request->has('auditable'); // Checkbox handling

        $permission->update($data);

        return redirect()->route('admin.permissions.index')->with('success', 'Permiso actualizado.');
    }

    public function destroy(Permission $permission)
    {
        // Validación opcional: No borrar si está asignado a roles
        // if ($permission->roles()->count() > 0) ...

        $permission->delete();

        return back()->with('success', 'Permiso eliminado.');
    }
}
