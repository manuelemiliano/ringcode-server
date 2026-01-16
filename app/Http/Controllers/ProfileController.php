<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\Usuario;
use App\Services\PasswordSecurity;

class ProfileController extends Controller
{
    // 1. Mostrar la Vista
    public function edit()
    {
        return view('profile.edit', ['pageTitle' => 'Perfil de usuario']);
    }

    // 2. Basic Settings (Core + Avatar)
    public function updateBasic(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'nombres' => 'required|string|max:255',
            'apellido_paterno' => 'required|string|max:255',
            'apellido_materno' => 'nullable|string|max:255',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:2048', // Max 2MB
        ]);

        // Actualizar Tabla Usuarios
        $user->update($request->only(['nombres', 'apellido_paterno', 'apellido_materno']));

        // Metronic envía "1" en avatar_remove cuando se pulsa la X
        if ($request->input('avatar_remove') == '1') {
            $oldAvatar = $user->getConfig('avatar');
            if ($oldAvatar) {
                // Borrar archivo físico
                Storage::disk('public')->delete($oldAvatar);
                // Borrar referencia en BD (Guardamos null o string vacío)
                $user->setConfig('avatar', null);
            }
        }

        // Verificar si se subió uno NUEVO (Sobrescribe lo anterior)
        if ($request->hasFile('photo')) {
            // Borrar anterior si existe (y si no se borró ya en el paso 1)
            $oldAvatar = $user->getConfig('avatar');
            if ($oldAvatar && Storage::disk('public')->exists($oldAvatar)) {
                Storage::disk('public')->delete($oldAvatar);
            }

            // Guardar nuevo
            $path = $request->file('photo')->store('avatars', 'public');
            $user->setConfig('avatar', $path);
        }

        return back()->with('status', 'Información básica actualizada.');
    }

    // 3. Datos Adicionales (Todo es EAV)
    public function updateAdditional(Request $request)
    {
        $request->validate([
            'celular' => 'nullable|string|max:20',
            'correo_alternativo' => 'nullable|email|max:255',
            'fecha_nacimiento' => 'nullable|date',
        ]);

        $user = auth()->user();

        // Usamos el helper setConfig para cada campo
        $user->setConfig('celular', $request->input('celular'));
        $user->setConfig('correo_alternativo', $request->input('correo_alternativo'));
        $user->setConfig('fecha_nacimiento', $request->input('fecha_nacimiento'));

        return back()->with('status', 'Datos adicionales guardados.');
    }

    // 4. Email (Reglas de Negocio Estrictas)
    public function updateEmail(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'correo' => ['required', 'email', Rule::unique('usuarios')->ignore($user->id)],
            'password_confirmation_email' => 'required|current_password', // Pide pass para confirmar cambio importante
        ]);

        if ($request->correo !== $user->correo) {
            $user->correo = $request->correo;
            $user->email_verified_at = null; // Regla: Invalidar verificación anterior
            $user->save();
            
            // Aquí podrías disparar el evento de verificación: $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Correo actualizado. Por favor verifícalo nuevamente.');
    }

    // 5. Contraseña
    public function updatePassword(Request $request)
    {
        // 1. Validaciones Dinámicas
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => PasswordSecurity::getValidationRules(), // <--- REGLAS DINÁMICAS
        ]);

        $user = auth()->user();

        // 2. Validación de Historial
        if (!PasswordSecurity::checkHistory($user, $request->password)) {
            $limit = \App\Models\ConfiguracionSistema::getValor('security_history_limit');
            return back()->withErrors(['password' => "No puedes usar ninguna de tus últimas $limit contraseñas."]);
        }

        // 3. Guardar en Historial ANTES de actualizar
        PasswordSecurity::storeHistory($user, $user->password);

        // 4. Actualizar
        $user->update([
            'password' => Hash::make($request->password),
            'password_changed_at' => now() // <--- Importante para la caducidad
        ]);

        return back()->with('success', 'Contraseña actualizada y políticas de seguridad aplicadas.');
    }

    // 6. Preferencias (EAV)
    public function updatePreferences(Request $request)
    {
        $request->validate([
            'paginacion' => 'required|integer|min:5|max:100',
            'zona_horaria' => 'required|string', // Validar contra lista de timezones si es posible
        ]);

        $user = auth()->user();
        $user->setConfig('paginacion', $request->input('paginacion'));
        $user->setConfig('zona_horaria', $request->input('zona_horaria'));

        return back()->with('status', 'Preferencias guardadas.');
    }
}