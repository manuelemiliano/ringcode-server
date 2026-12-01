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
use Illuminate\Support\Facades\Log;
use App\Jobs\Sso\RegistrarSuspensionEnSso;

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

        // CORRECCIÓN NIVEL 9: Search seguro
        $rawSearch = $request->input('search') ?? $request->input('query');
        // Validamos que sea string antes de usarlo
        $search = is_string($rawSearch) ? $rawSearch : null;

        if ($search) {
            $query->where(function ($q) use ($search) {
                /** @var \Illuminate\Database\Eloquent\Builder<Usuario> $q */
                $q->where('nombres', 'like', "%{$search}%")
                    ->orWhere('apellido_paterno', 'like', "%{$search}%")
                    ->orWhere('correo', 'like', "%{$search}%")
                    ->orWhere('usuario', 'like', "%{$search}%");
            });
        }

        // Sorting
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

        $dbField = match ($sortField) {
            'name' => 'nombres',
            'status' => 'cat_status',
            default => 'created_at'
        };

        $direction = strtolower($sortOrder) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($dbField, $direction);

        // CORRECCIÓN NIVEL 9: Paginación segura
        $valSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($valSize) ? (int) $valSize : 10;

        $users = $query->paginate($perPage);

        $data = $users->getCollection()->transform(function ($user) {
            /** @var Usuario $user */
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
                'created_at' => $fechaCreacion,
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
        
        // CORRECCIÓN NIVEL 9: Password string seguro
        $rawPass = $request->input('password');
        $password = is_string($rawPass) ? $rawPass : '';
        $data['password'] = Hash::make($password);

        $data['must_change_password'] = $request->has('must_change_password');

        $user = Usuario::create($data);

        // CORRECCIÓN NIVEL 9: Roles array seguro para sync()
        if ($request->has('roles')) {
            $rawRoles = $request->input('roles');
            $roles = is_array($rawRoles) ? $rawRoles : [];
            $user->roles()->sync($roles);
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
        $request->validate([
            'nombres' => 'required|max:255',
            'apellido_paterno' => 'required|max:255',
            'usuario' => ['required', Rule::unique('usuarios')->ignore($user->id)],
            'correo' => ['required', 'email', Rule::unique('usuarios')->ignore($user->id)],
            'cat_status' => 'required|exists:catalogos,id',
            'roles' => 'array',
            'must_change_password' => 'sometimes|boolean',
        ]);

        $data = $request->except(['password', 'roles']);
        $data['must_change_password'] = $request->has('must_change_password');

        if ($request->filled('password')) {
            $request->validate([
                'password' => \App\Services\PasswordSecurity::getValidationRules(false)
            ]);
            
            // CORRECCIÓN NIVEL 9: Password string seguro
            $rawPass = $request->input('password');
            $password = is_string($rawPass) ? $rawPass : '';
            $data['password'] = Hash::make($password);
        }

        $user->update($data);
        
        // Validar si el nuevo estatus es SUSPENDIDO (busca el ID dinámicamente, ej. 8)
        $codigosExpulsion = ['USR_SUSPENDIDO', 'USR_BLOQUEO_TEMP'];
        $idsExpulsion = Catalogo::whereIn('catalogo', $codigosExpulsion)->pluck('id')->toArray();

        if (in_array($user->cat_status, $idsExpulsion)) {

            // A. Cerrar sesiones en BD local (sin cambios)
            DB::table('login')->where('usuario_id', $user->id)->update(['open' => false]);

            // B. Kill-switch WebSocket LOCAL — solo este aplicativo (sin cambios)
            try {
                UserSessionTerminated::dispatch($user->id);
            } catch (\Throwable $e) {
                Log::warning('No se pudo emitir UserSessionTerminated por Reverb al actualizar estatus.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // C. Actualizar Dashboard (sin cambios)
            ActiveSessionsChanged::dispatch('kill', "Estatus Crítico Asignado: {$user->usuario}");

            // D. Registrar en SSO — solo para actualizar su registro interno ──
            //
            // JERARQUÍA (regla de negocio):
            //   Este cliente solo tiene autoridad sobre su propio ámbito.
            //   → El SSO actualiza sso_user_applications para ESTE app únicamente.
            //   → El SSO NO propaga la suspensión a otros aplicativos.
            //   → Si el SSO decide suspender globalmente, lo hará por iniciativa
            //     propia desde su panel de administración.
            //
            //   Los cambios en un aplicativo NO impactan al resto de los aplicativos.
            if (config('sso.mode') === 'remote') {
                RegistrarSuspensionEnSso::dispatch($user->id, $user->usuario);
            }
        }

        // CORRECCIÓN NIVEL 9: Roles array seguro
        $rawRoles = $request->input('roles', []);
        $roles = is_array($rawRoles) ? $rawRoles : [];
        $user->roles()->sync($roles);

        if ($user->id !== auth()->id()) {
            UserConfigUpdated::dispatch($user->id, 'Tus permisos o configuración han cambiado. Actualizando...');
        }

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
    
        DB::table('login')->where('usuario_id', $user->id)->update(['open' => false]);
        try {
            UserSessionTerminated::dispatch($user->id);
        } catch (\Throwable $e) {
            Log::warning('No se pudo emitir UserSessionTerminated por Reverb al resetear 2FA.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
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