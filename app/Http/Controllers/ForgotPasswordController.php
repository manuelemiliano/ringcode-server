<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use App\Models\Usuario;
use App\Models\Catalogo;
use App\Models\LostPassword;
use App\Mail\ResetPasswordMail;

class ForgotPasswordController extends Controller
{
    // 1. Mostrar el formulario
    public function showLinkRequestForm()
    {
        return view('auth.forgot-password', ['pageTitle' => 'Recuperacion de contraseña']);
    }

    // 2. Procesar la solicitud
    public function sendResetLinkEmail(Request $request)
    {
        // A. Validar que sea un email
        $request->validate(['email' => 'required|email']);

        // B. Buscar al usuario
        $usuario = Usuario::where('correo', $request->email)->first();

        // Si no existe, volvemos atrás (por seguridad a veces no se dice si existe o no, 
        // pero para UX diremos que no encontramos el correo)
        if (!$usuario) {
            return back()->withErrors(['email' => 'No encontramos un usuario con ese correo electrónico.']);
        }

        // C. Buscar el ID del estatus "PENDIENTE" en el Catálogo
        // Usamos el código interno 'LP_PENDIENTE' que definimos en el Seeder
        $catPendiente = Catalogo::where('catalogo', 'LP_PENDIENTE')->first();

        if (!$catPendiente) {
            return back()->withErrors(['email' => 'Error interno: Estatus de recuperación no configurado.']);
        }

        // D. Generar Token Único
        $token = Str::random(64);

        // E. Guardar en la tabla lost_password (Tu estructura optimizada)
        LostPassword::create([
            'usuario_id' => $usuario->id,      // Relación por ID
            'token'      => $token,            // El código secreto
            'cat_status' => $catPendiente->id, // Relación con Catalogos
            // created_at se guarda solo y servirá para validar expiración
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