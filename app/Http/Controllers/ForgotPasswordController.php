<?php

namespace App\Http\Controllers;

use App\Mail\ResetPasswordMail;
use App\Models\Catalogo;
use App\Models\LostPassword;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    /**
     * Mostrar el formulario de solicitud de enlace.
     *
     * @return View
     */
    public function showLinkRequestForm(): View
    {
        return view('auth.forgot-password', ['pageTitle' => 'Recuperacion de contraseña']);
    }

    /**
     * Procesar la solicitud y enviar el correo de recuperación.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        // A. Validar que sea un email
        $request->validate(['email' => 'required|email']);

        // B. Buscar al usuario
        /** @var Usuario|null $usuario */
        $usuario = Usuario::where('correo', $request->email)->first();

        // Si no existe, volvemos atrás
        if (! $usuario) {
            return back()->withErrors(['email' => 'No encontramos un usuario con ese correo electrónico.']);
        }

        // C. Buscar el ID del estatus "PENDIENTE" en el Catálogo
        $catPendiente = Catalogo::where('catalogo', 'LP_PENDIENTE')->first();

        if (! $catPendiente) {
            return back()->withErrors(['email' => 'Error interno: Estatus de recuperación no configurado.']);
        }

        // D. Generar Token Único
        $token = Str::random(64);

        // E. Guardar en la tabla lost_password
        LostPassword::create([
            'usuario_id' => $usuario->id,
            'token' => $token,
            'cat_status' => $catPendiente->id,
        ]);

        // F. Enviar el Correo
        try {
            Mail::to($usuario->correo)->send(new ResetPasswordMail($token, $usuario->nombres));
        } catch (\Exception $e) {
            return back()->withErrors(['email' => 'Error al enviar el correo. Intente más tarde.']);
        }

        // G. Retornar con éxito
        return back()->with('status', '¡Te hemos enviado un enlace de recuperación a tu correo!');
    }
}