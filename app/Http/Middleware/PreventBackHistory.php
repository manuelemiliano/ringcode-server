<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventBackHistory
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Obtenemos la respuesta que Laravel iba a enviar
        $response = $next($request);

        // 2. Le pegamos las etiquetas para aniquilar el caché del navegador
        $response->headers->set('Cache-Control', 'nocache, no-store, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Sun, 02 Jan 1990 00:00:00 GMT');

        // 3. Entregamos la respuesta modificada
        return $response;
    }
}
