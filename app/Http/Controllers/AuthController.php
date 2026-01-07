<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // Mostrar la vista de login
    public function showLogin()
    {
        return view('pages.signin.index');
    }

    // Procesar el login
    public function login(Request $request)
    {
        // 1. Validar los datos
        $request->validate([
            'login' => 'required', // Puede ser usuario o correo
            'password' => 'required',
        ]);

        // 2. Determinar si es correo o nombre de usuario
        $loginType = filter_var($request->input('login'), FILTER_VALIDATE_EMAIL) ? 'correo' : 'usuario';

        // 3. Credenciales
        $credentials = [
            $loginType => $request->input('login'),
            'password' => $request->input('password')
        ];

        // 4. "Remember me" (Recordarme)
        $remember = $request->has('remember');

        // 5. Intentar autenticar
        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            // Redirección exitosa solicitada
            return redirect()->intended('administracion');
        }

        // 6. Si falla, regresar con error
        return back()->withErrors([
            'login' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('login');
    }

    // Cerrar sesión
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/signin');
    }
}