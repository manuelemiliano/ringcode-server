<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use App\Models\LostPassword;
use App\Models\Catalogo;

class ResetPasswordController extends Controller
{
    // 1. Mostrar el formulario al hacer clic en el correo
    public function showResetForm($token)
    {
        return view('auth.reset-password', ['token' => $token,'pageTitle' => 'Reestablecer contraseña']);
    }

    // 2. Procesar el cambio de contraseña
    public function reset(Request $request)
    {
        // A. Validar inputs
        $request->validate([
            'token' => 'required',
            'password' => 'required|min:8|confirmed', // confirmed busca un campo password_confirmation
        ]);

        // B. Buscar el token en la BD
        $registroToken = LostPassword::where('token', $request->token)->first();

        // C. Validaciones de Seguridad del Token
        
        // 1. ¿Existe el token?
        if (!$registroToken) {
            return back()->withErrors(['email' => 'El enlace de recuperación no es válido.']);
        }

        // 2. ¿Está PENDIENTE? (Buscamos el ID de LP_PENDIENTE)
        $estatusPendiente = Catalogo::where('catalogo', 'LP_PENDIENTE')->first()->id;
        
        if ($registroToken->cat_status != $estatusPendiente) {
            return back()->withErrors(['email' => 'Este enlace ya fue utilizado anteriormente.']);
        }

        // 3. ¿Ha expirado? (Ejemplo: 60 minutos de validez)
        $tiempoLimite = Carbon::parse($registroToken->created_at)->addMinutes(60);
        
        if (now()->greaterThan($tiempoLimite)) {
            // Opcional: se puede expirar aqui
            return back()->withErrors(['email' => 'El enlace ha expirado. Solicita uno nuevo.']);
        }

        // D. Todo correcto: Actualizar Contraseña del Usuario
        $usuario = $registroToken->usuario; // Usamos la relación del modelo
        $usuario->password = Hash::make($request->password);
        $usuario->save();

        // E. Invalidar el Token (Cambiar estatus a USADO)
        $estatusUsado = Catalogo::where('catalogo', 'LP_USADO')->first()->id;
        
        $registroToken->cat_status = $estatusUsado;
        $registroToken->save();

        // F. Redirigir al Login
        return redirect()->route('login')->with('status', '¡Contraseña restablecida! Ahora puedes iniciar sesión.');
    }
}