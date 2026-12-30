<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrato para manejadores personalizados de la ruta principal pública (`public.index`).
 *
 * Permite a packages de terceros o a la aplicación host implementar lógica arbitraria
 * para responder a `GET /` sin modificar `routes/framework.php`.
 */
interface PublicHomeHandler
{
    public function handle(Request $request): Response|View|string;
}
