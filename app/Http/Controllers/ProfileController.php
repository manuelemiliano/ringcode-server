<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\PasswordSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Http\UploadedFile;

class ProfileController extends Controller
{
    /**
     * Mostrar la vista del perfil.
     * @return View
     */
    public function edit(): View
    {
        return view('profile.edit', ['pageTitle' => 'Perfil de usuario']);
    }

    /**
     * Actualizar configuración básica y avatar.
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateBasic(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = auth()->user();

        $request->validate([
            'nombres' => 'required|string|max:255',
            'apellido_paterno' => 'required|string|max:255',
            'apellido_materno' => 'nullable|string|max:255',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $user->update($request->only(['nombres', 'apellido_paterno', 'apellido_materno']));

        if ($request->input('avatar_remove') == '1') {
            /** @var string|null $oldAvatar */
            $oldAvatar = $user->getConfig('avatar');
            if ($oldAvatar) {
                Storage::delete($oldAvatar);
                $user->setConfig('avatar', null);
            }
        }

        if ($request->hasFile('photo')) {
            /** @var string|null $oldAvatar */
            $oldAvatar = $user->getConfig('avatar');
            if ($oldAvatar && Storage::exists($oldAvatar)) {
                Storage::delete($oldAvatar);
            }

            $file = $request->file('photo');
            if ($file instanceof UploadedFile) {
                $path = $file->storePublicly('avatars');
                if ($path !== false) {
                    $user->setConfig('avatar', $path);
                }
            }
        }   

        return back()->with('status', 'Información básica actualizada.');
    }

    /**
     * Datos adicionales (EAV).
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateAdditional(Request $request): RedirectResponse
    {
        $request->validate([
            'celular' => 'nullable|string|max:20',
            'correo_alternativo' => 'nullable|email|max:255',
            'fecha_nacimiento' => 'nullable|date',
        ]);

        /** @var Usuario $user */
        $user = auth()->user();

        // CORRECCIÓN NIVEL 9: inputs mixed -> string seguro
        $celular = $request->input('celular');
        $correoAlt = $request->input('correo_alternativo');
        $fechaNac = $request->input('fecha_nacimiento');

        $user->setConfig('celular', is_string($celular) ? $celular : '');
        $user->setConfig('correo_alternativo', is_string($correoAlt) ? $correoAlt : '');
        $user->setConfig('fecha_nacimiento', is_string($fechaNac) ? $fechaNac : '');

        return back()->with('status', 'Datos adicionales guardados.');
    }

    /**
     * Actualizar correo electrónico.
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateEmail(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = auth()->user();

        $request->validate([
            'correo' => ['required', 'email', Rule::unique('usuarios')->ignore($user->id)],
            'password_confirmation_email' => 'required|current_password',
        ]);

        // CORRECCIÓN NIVEL 9: Propiedad mágica mixed -> string
        $inputCorreo = $request->input('correo');
        $newEmail = is_string($inputCorreo) ? $inputCorreo : '';

        if ($newEmail !== $user->correo) {
            $user->correo = $newEmail;
            $user->email_verified_at = null;
            $user->save();
        }

        return back()->with('status', 'Correo actualizado. Por favor verifícalo nuevamente.');
    }

    /**
     * Actualizar contraseña.
     * @param Request $request
     * @return RedirectResponse
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => PasswordSecurity::getValidationRules(),
        ]);

        /** @var Usuario $user */
        $user = auth()->user();

        // CORRECCIÓN NIVEL 9: Obtener password de forma segura
        $rawPass = $request->input('password');
        $password = is_string($rawPass) ? $rawPass : '';

        if (! PasswordSecurity::checkHistory($user, $password)) {
            // CORRECCIÓN NIVEL 9: $limit mixed -> int para interpolación
            $valLimit = \App\Models\ConfiguracionSistema::getValor('security_history_limit');
            $limit = is_numeric($valLimit) ? (int) $valLimit : 3;

            return back()->withErrors(['password' => "No puedes usar ninguna de tus últimas $limit contraseñas."]);
        }

        PasswordSecurity::storeHistory($user, $user->password);

        $user->update([
            'password' => Hash::make($password),
            'password_changed_at' => now(),
        ]);

        return back()->with('success', 'Contraseña actualizada y políticas de seguridad aplicadas.');
    }

    /**
     * Preferencias de usuario.
     * @param Request $request
     * @return RedirectResponse
     */
    public function updatePreferences(Request $request): RedirectResponse
    {
        $request->validate([
            'paginacion' => 'required|integer|min:5|max:100',
            'zona_horaria' => 'required|string',
        ]);

        /** @var Usuario $user */
        $user = auth()->user();
        
        // CORRECCIÓN NIVEL 9: Inputs seguros
        $paginacion = $request->input('paginacion');
        $zonaHoraria = $request->input('zona_horaria');

        // is_scalar permite int o string (útil para paginación que puede venir como número)
        $user->setConfig('paginacion', is_scalar($paginacion) ? (string) $paginacion : '10');
        $user->setConfig('zona_horaria', is_string($zonaHoraria) ? $zonaHoraria : 'UTC');

        return back()->with('status', 'Preferencias guardadas.');
    }
}