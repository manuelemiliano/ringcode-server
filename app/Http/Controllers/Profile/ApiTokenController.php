<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse; // 1. Importación necesaria para el retorno

class ApiTokenController extends Controller
{
    /**
     * Generar un nuevo Token
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token_name' => 'required|string|max:50',
        ]);

        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        // CORRECCIÓN NIVEL 9:
        // input() devuelve mixed. Validamos que sea string antes de usarlo.
        $rawName = $request->input('token_name');
        $tokenName = is_string($rawName) ? $rawName : 'Token Desconocido';

        // Ahora pasamos un string 100% certificado
        $token = $user->createToken($tokenName, ['*']);

        // Retornamos el texto plano SOLO UNA VEZ
        return back()->with('flash_token', $token->plainTextToken)
                     ->with('success', 'Token de API generado. Cópialo ahora, no podrás verlo de nuevo.');
    }

    /**
     * Eliminar (Revocar) un token
     * @param string|int $tokenId
     * @return RedirectResponse
     */
    public function destroy(string|int $tokenId): RedirectResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        // Buscamos el token dentro de los del usuario para asegurar propiedad
        // Al tipar $user arriba, Larastan sabe que tiene la relación tokens()
        $user->tokens()->where('id', $tokenId)->delete();

        return back()->with('success', 'Token de API revocado correctamente.');
    }
}