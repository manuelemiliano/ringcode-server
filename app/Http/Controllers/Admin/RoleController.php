<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use App\Jobs\Sso\NotificarCambioRolAlSso;

class RoleController extends Controller
{
    /**
     * Muestra la vista principal.
     * @return View
     */
    public function index(): View
    {
        return view('admin.roles.index', ['pageTitle' => 'Listado de roles']);
    }

    /**
     * Formulario de Creación.
     * @return View
     */
    public function create(): View
    {
        $permissionGroups = Permission::all()->groupBy('module');

        return view('admin.roles.form', [
            'role' => new Role(),
            'permissionGroups' => $permissionGroups,
            'permissions' => [],
            'pageTitle' => 'Nuevo rol',
        ]);
    }

    /**
     * Guardar nuevo Rol.
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|unique:roles,name|max:255',
            'description' => 'nullable|string|max:255',
            'permissions' => 'array',
        ]);

        $role = Role::create($request->only('name', 'description'));

        if ($request->has('permissions')) {
            // CORRECCIÓN NIVEL 9: Sync espera array, input devuelve mixed.
            $rawPerms = $request->input('permissions');
            $perms = is_array($rawPerms) ? $rawPerms : [];
            $role->permissions()->sync($perms);

            if (config('sso.mode') === 'remote') {
                NotificarCambioRolAlSso::dispatch('client.role.created', [
                    'rol'      => $role->name,
                    'role_id'  => $role->id,
                ]);
            }   
        }

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol creado correctamente.');
    }

    /**
     * Formulario de Edición.
     * @param Role $role
     * @return View|RedirectResponse
     */
    public function edit(Role $role): View|RedirectResponse
    {
        if ($role->name === 'Super Admin') {
            return back()->with('error', 'El rol de Super Admin no puede ser modificado.');
        }

        $permissionGroups = Permission::all()->groupBy('module');
        $permissions = $role->permissions->pluck('id')->toArray();
        $pageTitle = 'Editar rol';

        return view('admin.roles.form', compact('role', 'permissionGroups', 'permissions', 'pageTitle'));
    }

    /**
     * Actualizar Rol.
     * @param Request $request
     * @param Role $role
     * @return RedirectResponse
     */
    public function update(Request $request, Role $role): RedirectResponse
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
        
        // CORRECCIÓN NIVEL 9: Input array seguro
        $rawPerms = $request->input('permissions', []);
        $perms = is_array($rawPerms) ? $rawPerms : [];
        $role->permissions()->sync($perms);

        if (config('sso.mode') === 'remote') {
            NotificarCambioRolAlSso::dispatch('client.role.updated', [
                'rol'          => $role->name,
                'rol_anterior' => $role->getOriginal('name'), // nombre antes del update
                'role_id'      => $role->id,
            ]);
        }

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol actualizado correctamente.');
    }

    /**
     * Eliminar Rol.
     * @param Role $role
     * @return RedirectResponse
     */
    public function destroy(Role $role): RedirectResponse
    {
        if ($role->name === 'Super Admin') {
            return back()->with('error', 'No puedes eliminar el rol principal.');
        }

        if ($role->usuarios()->count() > 0) {
            return back()->with('error', 'No puedes eliminar un rol que tiene usuarios asignados.');
        }

        $role->delete();

        if (config('sso.mode') === 'remote') {
            NotificarCambioRolAlSso::dispatch('client.role.deleted', [
                'rol'     => $role->name,
                'role_id' => $role->id,
            ]);
        }

        return back()->with('success', 'Rol eliminado correctamente.');
    }

    /**
     * API para KTDataTable.
     * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = Role::withCount('usuarios');

        // CORRECCIÓN NIVEL 9: Search string seguro
        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            $query->where(function ($q) use ($search) {
                /** @var \Illuminate\Database\Eloquent\Builder<Role> $q */
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sorting
        $rawSortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        // Validamos que sea string, si no, usamos default
        $sortField = is_string($rawSortField) ? $rawSortField : 'created_at';

        $rawSortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');
        $sortOrder = is_string($rawSortOrder) ? $rawSortOrder : 'desc';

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

        // CORRECCIÓN NIVEL 9: Array access seguro
        // $sortField ya es string validado arriba, así que PHPStan lo acepta como clave válida.
        $dbField = $sortMap[$sortField] ?? 'created_at';
        
        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($dbField, $direction);

        // CORRECCIÓN NIVEL 9: Paginación int segura
        $valSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($valSize) ? (int) $valSize : 10;

        $roles = $query->paginate($perPage);

        $data = $roles->getCollection()->transform(function ($role) {
            /** @var Role $role */
            $fecha = $role->created_at instanceof \Carbon\Carbon 
                ? $role->created_at->format('d/m/Y') 
                : 'N/A';
            return [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description ?? 'Sin descripción',
                'users_count' => $role->usuarios_count,
                'date' => $fecha,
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