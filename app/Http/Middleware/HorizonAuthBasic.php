<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HorizonAuthBasic
{
    public function handle(Request $request, Closure $next): Response
    {
        // Definimos el usuario y contraseña deseados
        $authenticationHasPassed = false;

        // Obtenemos las credenciales del .env (o usamos unos por defecto)
        $username = env('HORIZON_USERNAME', 'admin');
        $password = env('HORIZON_PASSWORD', 'secreto');

        // Verificamos si los datos ingresados coinciden
        if ($request->getUser() === $username && $request->getPassword() === $password) {
            $authenticationHasPassed = true;
        }

        if ($authenticationHasPassed === false) {
            // Si fallan, mandamos la cabecera para que el navegador pida contraseña
            return response('Credenciales invalidas.', 401, ['WWW-Authenticate' => 'Basic']);
        }

        return $next($request);
    }
}