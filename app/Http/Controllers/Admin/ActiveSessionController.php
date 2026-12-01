<?php

namespace App\Http\Controllers\Admin;

use App\Events\ActiveSessionsChanged;
use App\Events\UserSessionTerminated;
use App\Http\Controllers\Controller;
use App\Models\Login as LoginModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\View\View; // Importar para el retorno
use Illuminate\Http\RedirectResponse; // Importar para el retorno

class ActiveSessionController extends Controller
{
    /**
     * Nivel 6: Especificamos que el retorno es una Vista.
     */
    public function index(Request $request): View
    {
        $query = LoginModel::where('open', true)
            ->with('usuario.roles');

        // Larastan deduce que si entra aquí, $search es un string no vacío
        $search = $request->input('search');

        if (is_string($search) && $search !== '') {
            // Ya no necesitamos el @var string porque is_string() lo garantiza
            $query->where(function ($q) use ($search) {
                $q->where('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('usuario', function ($subQ) use ($search) {
                        $subQ->where('nombres', 'like', "%{$search}%")
                            ->orWhere('apellido_paterno', 'like', "%{$search}%")
                            ->orWhere('correo', 'like', "%{$search}%")
                            ->orWhere('usuario', 'like', "%{$search}%");
                    });
            });
        }

        $sesiones = $query->orderBy('last_activity', 'desc')->get();
        $pageTitle = 'Sesiones activas';

        return view('admin.sessions.index', compact('sesiones', 'pageTitle'));
    }

    /**
     * Nivel 6: Especificamos tipo de parámetro (int|string) y tipo de retorno.
     */
    public function destroy(int|string $id): RedirectResponse
    {
        $sesionModel = LoginModel::findOrFail($id);
        $usuario = $sesionModel->usuario;

        // Limpieza en Redis
        Redis::del('laravel-cache-:'.$sesionModel->session_id);
        Redis::del('laravel-cache-'.$sesionModel->session_id);
        Redis::del((string)$sesionModel->session_id);

        if ($usuario instanceof \App\Models\Usuario) {
            $usuario->remember_token = Str::random(60);
            $usuario->save();

            $sesionModel->update(['open' => false]);

            try {
                UserSessionTerminated::dispatch($usuario->id);
            } catch (\Throwable $e) {
                Log::warning('No se pudo emitir UserSessionTerminated por Reverb al cerrar sesión activa.', [
                    'user_id' => $usuario->id,
                    'error' => $e->getMessage(),
                ]);
            }
            
            ActiveSessionsChanged::dispatch('kill', "Expulsado: {$usuario->usuario}");
        } else {
            $sesionModel->update(['open' => false]);
            ActiveSessionsChanged::dispatch('kill', "Sesión huérfana cerrada");
        }

        return back()->with('status', 'Sesión cerrada correctamente.');
    }
}