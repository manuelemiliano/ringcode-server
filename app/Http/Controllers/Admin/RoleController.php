<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    /**
     * Muestra la vista principal (Contenedor HTML)
     */
    public function index()
    {
        return view('admin.roles.index', ['pageTitle' => 'Listado de roles']);
    }

    /**
     * Formulario de Creación
     */
    public function create()
    {
        // Obtenemos todos los permisos y los agrupamos por su columna 'module'
        // Esto crea una estructura: ['Usuarios' => [p1, p2], 'Auditoría' => [p3]]
        $permissionGroups = Permission::all()->groupBy('module');

        return view('admin.roles.form', [
            'role' => new Role, // Rol vacío para reutilizar el formulario
            'permissionGroups' => $permissionGroups,
            'permissions' => [], // Array vacío de IDs seleccionados
            'pageTitle' => 'Nuevo rol',
        ]);
    }

    /**
     * Guardar nuevo Rol
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|unique:roles,name|max:255',
            'description' => 'nullable|string|max:255',
            'permissions' => 'array', // Array de IDs de permisos
        ]);

        // 1. Crear Rol
        $role = Role::create($request->only('name', 'description'));

        // 2. Sincronizar Permisos
        if ($request->has('permissions')) {
            $role->permissions()->sync($request->permissions);
        }

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol creado correctamente.');
    }

    /**
     * Formulario de Edición
     */
    public function edit(Role $role)
    {
        // Protección: No dejar editar al Super Admin
        if ($role->name === 'Super Admin') {
            return back()->with('error', 'El rol de Super Admin no puede ser modificado.');
        }

        $permissionGroups = Permission::all()->groupBy('module');

        // Obtenemos los IDs de los permisos que ya tiene este rol
        $permissions = $role->permissions->pluck('id')->toArray();
        $pageTitle = 'Editar rol';

        return view('admin.roles.form', compact('role', 'permissionGroups', 'permissions', 'pageTitle'));
    }

    /**
     * Actualizar Rol
     */
    public function update(Request $request, Role $role)
    {
        if ($role->name === 'Super Admin') {
            return back()->with('error', 'El rol de Super Admin no puede ser modificado.');
        }

        $request->validate([
            'name' => ['required', 'max:255', Rule::unique('roles')->ignore($role->id)],
            'description' => 'nullable|string|max:255',
            'permissions' => 'array',
        ]);

        $role->update($request->only('name', 'description'));

        // Sincronizar (Borra los viejos y pone los nuevos)
        $role->permissions()->sync($request->input('permissions', []));

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol actualizado correctamente.');
    }

    /**
     * Eliminar Rol
     */
    public function destroy(Role $role)
    {
        if ($role->name === 'Super Admin') {
            return back()->with('error', 'No puedes eliminar el rol principal.');
        }

        if ($role->usuarios()->count() > 0) {
            return back()->with('error', 'No puedes eliminar un rol que tiene usuarios asignados.');
        }

        $role->delete();

        return back()->with('success', 'Rol eliminado correctamente.');
    }

    /**
     * API para KTDataTable
     */
    public function data(Request $request)
    {
        $query = Role::withCount('usuarios');

        // 1. Búsqueda (Soporte para 'search' o 'query')
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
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

        $sortMap = [
            'name' => 'name',
            'users' => 'usuarios_count',
            'date' => 'created_at',
        ];

        $dbField = $sortMap[$sortField] ?? 'created_at';
        $query->orderBy($dbField, $sortOrder);

        // 3. Paginación
        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));
        $roles = $query->paginate($perPage);

        // 4. Transformación
        $data = $roles->getCollection()->transform(function ($role) {
            return [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description ?? 'Sin descripción',
                'users_count' => $role->usuarios_count,
                'date' => $role->created_at->format('d/m/Y'),
                'is_admin' => $role->name === 'Super Admin',
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $roles->total(),
            'page' => $roles->currentPage(),
            'pageSize' => $roles->perPage(),
            'totalPages' => $roles->lastPage(),
        ]);
    }
}
