<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganigramaIsLocallyEditable
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('sso.mode') === 'remote' && config('sso.organigrama_sync') === true) {
            if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'message' => 'El organigrama está gestionado por el SSO Central y se encuentra en modo solo lectura.',
                    'error' => 'organigrama_sso_managed',
                ], 423);
            }

            return redirect()
                ->route('admin.organigrama.index')
                ->with('warning', 'El organigrama está sincronizado desde el SSO Central y solo puede modificarse en el servidor SSO.');
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
