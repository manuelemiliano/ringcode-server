<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ConfirmPasswordController extends Controller
{
    /**
     * Mostrar la vista de confirmación.
     */
    public function show()
    {
        return view('auth.confirm-password');
    }

    /**
     * Validar la contraseña.
     */
    public function store(Request $request)
    {
        if (! Hash::check($request->password, $request->user()->password)) {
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