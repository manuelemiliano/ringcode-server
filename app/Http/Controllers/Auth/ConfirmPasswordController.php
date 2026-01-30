<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View; // Importación necesaria
use Illuminate\Http\RedirectResponse; // Importación necesaria

class ConfirmPasswordController extends Controller
{
    /**
     * Mostrar la vista de confirmación.
     * @return View
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Validar la contraseña.
     * @param Request $request
     * @return RedirectResponse
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // 1. Tipamos el usuario para acceder a su propiedad 'password' sin errores
        /** @var \App\Models\Usuario $user */
        $user = $request->user();

        // CORRECCIÓN NIVEL 9: Casting seguro
        // Obtenemos el input (mixed) y validamos que sea string antes de usarlo.
        $rawPassword = $request->input('password');
        
        // Si es string, lo usamos. Si no (null o array), usamos cadena vacía para que Hash falle seguramente.
        $password = is_string($rawPassword) ? $rawPassword : '';

        // 2. Hash::check ahora recibe un string garantizado
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => __('La contraseña es incorrecta.'),
            ]);
        }

        // Marca la sesión como "confirmada" por unas horas
        $request->session()->passwordConfirmed();

        // Redirige a donde el usuario quería ir originalmente (ej. Descargar JSON)
        return redirect()->intended();
    }
}