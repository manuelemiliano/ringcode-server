<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogo;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use App\Services\PasswordSecurity;
use App\Events\UserConfigUpdated;
use App\Events\UserSessionTerminated;
use App\Events\ActiveSessionsChanged;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    /**
     * @return View
     */
    public function index(): View
    {
        return view('admin.users.index', ['pageTitle' => 'Usuarios']);
    }

    /**
     * API DataTables
     * * @param Request $request
     * @return JsonResponse
     */
    public function data(Request $request): JsonResponse
    {
        $query = Usuario::with(['roles', 'estatus']);

        $search = $request->input('search') ?? $request->input('query');

        if ($search) {
            $query->where(function ($q) use ($search) {
                /** @var \Illuminate\Database\Eloquent\Builder<Usuario> $q */
                $q->where('nombres', 'like', "%{$search}%")
                    ->orWhere('apellido_paterno', 'like', "%{$search}%")
                    ->orWhere('correo', 'like', "%{$search}%")
                    ->orWhere('usuario', 'like', "%{$search}%");
            });
        }

        $sortField = $request->input('sortField') ?? $request->input('sort.field', 'created_at');
        /** @var string $sortOrder */
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order', 'desc');

        if (empty($sortOrder)) {
            $sortOrder = 'desc';
        }

        if ($sortField === 'null') {
            $sortField = 'created_at';
        }

        $dbField = match ($sortField) {
            'name' => 'nombres',
            'status' => 'cat_status',
            default => 'created_at'
        };

        $query->orderBy($dbField, $sortOrder);

        $perPage = (int) ($request->input('size') ?? $request->input('pageSize', 10));

        $users = $query->paginate($perPage);

        $data = $users->getCollection()->transform(function ($user) {
            /** @var Usuario $user */
            // Nivel 8: Aseguramos que created_at no sea nulo antes de formatear
            $fechaCreacion = $user->created_at instanceof \Carbon\Carbon 
                ? $user->created_at->format('d/m/Y') 
                : 'N/A';
            return [
                'id' => $user->id,
                'avatar' => $user->getConfig('avatar'),
                'name' => $user->nombres.' '.$user->apellido_paterno,
                'email' => $user->correo,
                'username' => $user->usuario,
                'roles' => $user->roles->map(fn ($r) => ['name' => $r->name, 'id' => $r->id]),
                'status' => $user->estatus->etiqueta ?? 'Sin Estatus',
                'status_code' => $user->estatus?->valor,
                'created_at' => $fechaCreacion, // Usamos la variable segura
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

    /**
     * @return View
     */
    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new Usuario,
            'roles' => Role::all(),
            'statuses' => Catalogo::getOpciones('SYS_ESTATUS_USUARIO'),
            'pageTitle' => 'Nuevo usuario',
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'nombres' => 'required|max:255',
            'apellido_paterno' => 'required|max:255',
            'usuario' => 'required|unique:usuarios,usuario|max:50',
            'correo' => 'required|email|unique:usuarios,correo',
            'password' => PasswordSecurity::getValidationRules(false),
            'cat_status' => 'required|exists:catalogos,id',
            'roles' => 'array',
            'must_change_password' => 'sometimes|boolean',
        ]);

        $data = $request->except(['password', 'roles']);
        $data['password'] = Hash::make((string) $request->password);

        // Guardar la bandera (Si viene en el request es true, si no, false)
        $data['must_change_password'] = $request->has('must_change_password');

        $user = Usuario::create($data);

        if ($request->has('roles')) {
            $user->roles()->sync($request->roles);
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuario creado correctamente.');
    }

    /**
     * @param Usuario $user
     * @return View
     */
    public function edit(Usuario $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => Role::all(),
            'statuses' => Catalogo::getOpciones('SYS_ESTATUS_USUARIO'),
            'userRoles' => $user->roles->pluck('id')->toArray(),
            'pageTitle' => 'Editar usuario',
        ]);
    }

    /**
     * @param Request $request
     * @param Usuario $user
     * @return RedirectResponse
     */
    public function update(Request $request, Usuario $user)
    {
        // 1. Validamos TODO MENOS la contraseña
        $request->validate([
            'nombres' => 'required|max:255',
            'apellido_paterno' => 'required|max:255',
            'usuario' => ['required', Rule::unique('usuarios')->ignore($user->id)],
            'correo' => ['required', 'email', Rule::unique('usuarios')->ignore($user->id)],
            'cat_status' => 'required|exists:catalogos,id',
            'roles' => 'array',
            'must_change_password' => 'sometimes|boolean',
        ]);

        // Preparamos los datos básicos
        $data = $request->except(['password', 'roles']);

        // Actualizar la bandera (checkbox)
        $data['must_change_password'] = $request->has('must_change_password');

        // 2. Validar Password SOLO SI el campo tiene contenido
        if ($request->filled('password')) {
            $request->validate([
                // Aquí sí usamos las reglas estrictas porque decidió cambiarla
                'password' => \App\Services\PasswordSecurity::getValidationRules(false)
            ]);
            
            $data['password'] = Hash::make($request->password);
        }

        // 3. Actualizar Usuario
        $user->update($data);
        
        // Sincronizar roles
        $user->roles()->sync($request->input('roles', []));

        // --- NUEVO: AVISAR AL USUARIO EN TIEMPO REAL ---
        // Solo disparamos si el usuario modificado NO soy yo mismo (para evitar recarga innecesaria)
        if ($user->id !== auth()->id()) {
            UserConfigUpdated::dispatch($user->id, 'Tus permisos o configuración han cambiado. Actualizando...');
        }
        // -----------------------------------------------

        return redirect()->route('admin.users.index')->with('success', 'Usuario actualizado correctamente.');
    }

    /**
     * @param Usuario $user
     * @return RedirectResponse
     */
    public function reset2FA(Usuario $user): RedirectResponse
    {
        $user->update([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null
        ]);
    
        // 2. Cerrar sesiones en Base de Datos (SQL)
        DB::table('login')->where('usuario_id', $user->id)->update(['open' => false]);

        // 3. KILL SWITCH (WebSockets - Reverb)
        // Esto sacará al usuario inmediatamente de cualquier navegador
        UserSessionTerminated::dispatch($user->id);

        // 4. Avisar al Dashboard de Sesiones (Opcional, para mantener consistencia)
        ActiveSessionsChanged::dispatch('kill', "2FA Reseteado: {$user->usuario} (Expulsado)");
    
        return back()->with('success', 'Autenticación 2FA reseteada para este usuario.');
    }

    /**
     * @param Usuario $user
     * @return RedirectResponse
     */
    public function destroy(Usuario $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        $user->delete();

        return back()->with('success', 'Usuario enviado a la papelera.');
    }
}