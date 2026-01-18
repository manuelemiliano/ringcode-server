<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class ForcePasswordChangeController extends Controller
{
    /**
     * Muestra el formulario de cambio de contraseña forzoso.
     * * @return View
     */
    public function show(): View // Línea 13
    {
        return view('auth.force-password-change');
    }

    /**
     * Procesa la actualización de la contraseña.
     * * @param Request $request
     * @return RedirectResponse
     */
    public function update(Request $request): RedirectResponse // Línea 29
    {
        // ... lógica de validación y actualización ...
        
        return redirect()->route('dashboard')
            ->with('success', 'Contraseña actualizada correctamente.');
    }
}