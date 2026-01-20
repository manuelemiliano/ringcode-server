<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApiTokenController extends Controller
{
    /**
     * Generar un nuevo Token
     */
    public function store(Request $request)
    {
        $request->validate([
            'token_name' => 'required|string|max:50',
        ]);

        $user = Auth::user();
        
        // Crear el token (Permisos: * es total, pero podrías granularlos)
        $token = $user->createToken($request->token_name, ['*']);

        // Retornamos el texto plano SOLO UNA VEZ (Laravel lo hashea después)
        return back()->with('flash_token', $token->plainTextToken)
                     ->with('success', 'Token de API generado. Cópialo ahora, no podrás verlo de nuevo.');
    }

    /**
     * Eliminar (Revocar) un token
     */
    public function destroy($tokenId)
    {
        $user = Auth::user();
        
        // Buscamos el token dentro de los del usuario para asegurar propiedad
        $user->tokens()->where('id', $tokenId)->delete();

        return back()->with('success', 'Token de API revocado correctamente.');
    }
}