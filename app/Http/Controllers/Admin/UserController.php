<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', ['pageTitle' => 'Usuarios']);
    }

    /**
     * API DataTables
     */
    public function data(Request $request)
    {
        $query = Usuario::with(['roles', 'estatus']);

        // ---------------------------------------------------------
        // 1. CORRECCIÓN DE BÚSQUEDA
        // ---------------------------------------------------------
        // Tu URL manda 'search', así que leemos ese campo.
        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nombres', 'like', "%{$search}%")
                    ->orWhere('apellido_paterno', 'like', "%{$search}%")
                    ->orWhere('correo', 'like', "%{$search}%")
                    ->orWhere('usuario', 'like', "%{$search}%");
            });
        }

        // ---------------------------------------------------------
        // 2. CORRECCIÓN DE ORDENAMIENTO
        // ---------------------------------------------------------
        // Tu URL manda 'sortField' y 'sortOrder'
        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

        // Validar que sortOrder no venga vacío (tu URL traía sortOrder=&...)
        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }
        // Validar que sortField no sea string "null"
        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $dbField = match ($sortField) {
            'name' => 'nombres',
            'status' => 'cat_status',
            default => 'created_at'
        };

        $query->orderBy($dbField, $sortOrder);

        // ---------------------------------------------------------
        // 3. CORRECCIÓN DE PAGINACIÓN
        // ---------------------------------------------------------
        // Tu URL manda 'size', el controlador esperaba 'pageSize'
        $perPage = $request->input('size') ?? $request->input('pageSize', 10);

        // Importante: Convertir a entero por seguridad
        $perPage = (int) $perPage;

        $users = $query->paginate($perPage);

        // 4. Transformación (Igual que antes)
        $data = $users->getCollection()->transform(function ($user) {
            return [
                'id' => $user->id,
                'avatar' => $user->getConfig('avatar'),
                'name' => $user->nombres.' '.$user->apellido_paterno,
                'email' => $user->correo,
                'username' => $user->usuario,
                'roles' => $user->roles->map(fn ($r) => ['name' => $r->name, 'id' => $r->id]),
                'status' => $user->estatus?->etiqueta ?? 'Sin Estatus',
                'status_code' => $user->estatus?->valor,
                'created_at' => $user->created_at->format('d/m/Y'),
                'is_me' => $user->id === auth()->id(),
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $users->total(),
            'page' => $users->currentPage(),
            'pageSize' => $users->perPage(),
            'totalPages' => $users->lastPage(),
        ]);
    }

    public function create()
    {
        return view('admin.users.form', [
            'user' => new Usuario,
            'roles' => Role::all(), // Para el select
            'statuses' => Catalogo::getOpciones('SYS_ESTATUS_USUARIO'), // Usamos tu Helper
            'pageTitle' => 'Nuevo usuario',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombres' => 'required|max:255',
            'apellido_paterno' => 'required|max:255',
            'usuario' => 'required|unique:usuarios,usuario|max:50',
            'correo' => 'required|email|unique:usuarios,correo',
            'password' => 'required|min:8',
            'cat_status' => 'required|exists:catalogos,id',
            'roles' => 'array',
        ]);

        $data = $request->except(['password', 'roles']);
        $data['password'] = Hash::make($request->password);

        $user = Usuario::create($data);

        // Asignar Roles
        if ($request->has('roles')) {
            $user->roles()->sync($request->roles);
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuario creado correctamente.');
    }

    public function edit(Usuario $user)
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => Role::all(),
            'statuses' => Catalogo::getOpciones('SYS_ESTATUS_USUARIO'),
            'userRoles' => $user->roles->pluck('id')->toArray(), // IDs para pre-llenar el select
            'pageTitle' => 'Editar usuario',
        ]);
    }

    public function update(Request $request, Usuario $user)
    {
        $request->validate([
            'nombres' => 'required|max:255',
            'apellido_paterno' => 'required|max:255',
            'usuario' => ['required', Rule::unique('usuarios')->ignore($user->id)],
            'correo' => ['required', 'email', Rule::unique('usuarios')->ignore($user->id)],
            'password' => 'nullable|min:8', // Opcional en edición
            'cat_status' => 'required|exists:catalogos,id',
            'roles' => 'array',
        ]);

        $data = $request->except(['password', 'roles']);

        // Solo actualizamos password si escribieron algo
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        // Sincronizar roles
        $user->roles()->sync($request->input('roles', []));

        return redirect()->route('admin.users.index')->with('success', 'Usuario actualizado.');
    }

    public function destroy(Usuario $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        $user->delete(); // Soft delete

        return back()->with('success', 'Usuario enviado a la papelera.');
    }
}
