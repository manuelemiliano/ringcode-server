<?php

namespace App\Http\Controllers;

use App\Models\Catalogo;
use App\Models\LostPassword;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    /**
     * Mostrar el formulario al hacer clic en el correo.
     * * @param string $token
     * @return View
     */
    public function showResetForm(string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'pageTitle' => 'Reestablecer contraseña']);
    }

    /**
     * Procesar el cambio de contraseña.
     * * @param Request $request
     * @return RedirectResponse
     */
    public function reset(Request $request): RedirectResponse
    {
        // A. Validar inputs
        $request->validate([
            'token' => 'required',
            'password' => 'required|min:8|confirmed',
        ]);

        // B. Buscar el token en la BD
        // Nota: Accedemos a 'token' vía input() para ser consistentes, aunque Eloquent suele perdonar el mixed.
        $tokenInput = $request->input('token'); 
        $registroToken = LostPassword::where('token', $tokenInput)->first();

        // C. Validaciones de Seguridad del Token
        if (! $registroToken) {
            return back()->withErrors(['email' => 'El enlace de recuperación no es válido.']);
        }

        // 2. ¿Está PENDIENTE?
        $catPendiente = Catalogo::where('catalogo', 'LP_PENDIENTE')->first();
        if (! $catPendiente || $registroToken->cat_status != $catPendiente->id) {
            return back()->withErrors(['email' => 'Este enlace ya fue utilizado anteriormente o no es válido.']);
        }

        // 3. ¿Ha expirado?
        $tiempoLimite = Carbon::parse($registroToken->created_at)->addMinutes(60);
        if (now()->greaterThan($tiempoLimite)) {
            return back()->withErrors(['email' => 'El enlace ha expirado. Solicita uno nuevo.']);
        }

        // D. Actualizar Contraseña del Usuario
        /** @var Usuario|null $usuario */
        $usuario = $registroToken->usuario;

        if ($usuario) {
            // CORRECCIÓN NIVEL 9:
            // Obtenemos el input crudo
            $rawPassword = $request->input('password');
            
            // Garantizamos que sea string antes de pasarlo a Hash::make
            // Si llegara un array (ataque), se convierte en '' y el hash se hace sobre eso (aunque la validación previa ya lo habría detenido).
            $safePassword = is_string($rawPassword) ? $rawPassword : '';

            $usuario->password = Hash::make($safePassword);
            $usuario->password_changed_at = now();
            $usuario->save();
        } else {
            return back()->withErrors(['email' => 'No se pudo encontrar el usuario asociado a este token.']);
        }        

        // E. Invalidar el Token
        $catUsado = Catalogo::where('catalogo', 'LP_USADO')->first();
        if ($catUsado) {
            $registroToken->cat_status = $catUsado->id;
            $registroToken->save();
        }

        return redirect()->route('login')->with('status', '¡Contraseña restablecida! Ahora puedes iniciar sesión.');
    }
}