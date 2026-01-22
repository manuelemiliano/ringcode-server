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
     * * @return View
     */
    public function edit(): View
    {
        return view('profile.edit', ['pageTitle' => 'Perfil de usuario']);
    }

    /**
     * Actualizar configuración básica y avatar.
     * * @param Request $request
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
                //Storage::disk('public')->delete($oldAvatar); // Almacenamiento Local
                Storage::delete($oldAvatar);
                $user->setConfig('avatar', null);
            }
        }

        if ($request->hasFile('photo')) {
            /** @var string|null $oldAvatar */
            $oldAvatar = $user->getConfig('avatar');
            if ($oldAvatar && Storage::exists($oldAvatar)) { // Storage::disk('public')->exists($oldAvatar)
                //Storage::disk('public')->delete($oldAvatar); // Almacenamiento Local
                Storage::delete($oldAvatar);
            }

            $file = $request->file('photo');
            if ($file instanceof UploadedFile) {
                $path = $file->storePublicly('avatars'); // $path = $file->store('avatars', 'public');
                if ($path !== false) {
                    $user->setConfig('avatar', $path);
                }
            }
        }   

        return back()->with('status', 'Información básica actualizada.');
    }

    /**
     * Datos adicionales (EAV).
     * * @param Request $request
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

        $user->setConfig('celular', (string) $request->input('celular'));
        $user->setConfig('correo_alternativo', (string) $request->input('correo_alternativo'));
        $user->setConfig('fecha_nacimiento', (string) $request->input('fecha_nacimiento'));

        return back()->with('status', 'Datos adicionales guardados.');
    }

    /**
     * Actualizar correo electrónico.
     * * @param Request $request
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

        if ($request->correo !== $user->correo) {
            $user->correo = (string) $request->correo;
            $user->email_verified_at = null;
            $user->save();
        }

        return back()->with('status', 'Correo actualizado. Por favor verifícalo nuevamente.');
    }

    /**
     * Actualizar contraseña.
     * * @param Request $request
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

        if (! PasswordSecurity::checkHistory($user, (string) $request->password)) {
            $limit = \App\Models\ConfiguracionSistema::getValor('security_history_limit');
            return back()->withErrors(['password' => "No puedes usar ninguna de tus últimas $limit contraseñas."]);
        }

        PasswordSecurity::storeHistory($user, $user->password);

        $user->update([
            'password' => Hash::make((string) $request->password),
            'password_changed_at' => now(),
        ]);

        return back()->with('success', 'Contraseña actualizada y políticas de seguridad aplicadas.');
    }

    /**
     * Preferencias de usuario.
     * * @param Request $request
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
        $user->setConfig('paginacion', (string) $request->input('paginacion'));
        $user->setConfig('zona_horaria', (string) $request->input('zona_horaria'));

        return back()->with('status', 'Preferencias guardadas.');
    }
}