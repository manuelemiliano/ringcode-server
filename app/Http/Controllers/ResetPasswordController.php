<?php

namespace App\Http\Controllers;

use App\Models\Catalogo;
use App\Models\LostPassword;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ResetPasswordController extends Controller
{
    // 1. Mostrar el formulario al hacer clic en el correo
    public function showResetForm($token)
    {
        return view('auth.reset-password', ['token' => $token, 'pageTitle' => 'Reestablecer contraseña']);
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
        if (! $registroToken) {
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

        // Validamos la instancia para Larastan Nivel 2
        if ($usuario instanceof \App\Models\Usuario) {
            // Ahora Larastan sabe que $usuario tiene la propiedad 'password'
            $usuario->password = Hash::make($request->password);
            
            // Actualizamos la fecha de cambio (buena práctica para tu seguridad)
            $usuario->password_changed_at = now();
            
            $usuario->save();
        } else {
            // Caso de error: El token existe pero el usuario fue eliminado
            return back()->withErrors(['email' => 'No se pudo encontrar el usuario asociado a este token.']);
        }        


        // E. Invalidar el Token (Cambiar estatus a USADO)
        $estatusUsado = Catalogo::where('catalogo', 'LP_USADO')->first()->id;

        $registroToken->cat_status = $estatusUsado;
        $registroToken->save();

        // F. Redirigir al Login
        return redirect()->route('login')->with('status', '¡Contraseña restablecida! Ahora puedes iniciar sesión.');
    }
}
