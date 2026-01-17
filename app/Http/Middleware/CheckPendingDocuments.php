<?php

namespace App\Http\Middleware;

use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPendingDocuments
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $user */
        $user = Auth::user();

        // 1. Si no hay usuario, pasa (lo atrapa el auth middleware)
        if (! $user) {
            return $next($request);
        }

        // 2. Excepciones: Rutas permitidas
        if ($request->routeIs('legal.show_pending') ||
            $request->routeIs('legal.accept') ||
            $request->routeIs('logout') ||
            $request->is('admin/legal*')) {
            return $next($request);
        }

        // 3. Verificación Rápida
        $tienePendientes = $this->checkUserPendingDocs($user);

        if ($tienePendientes) {
            return redirect()->route('legal.show_pending');
        }

        return $next($request);
    }

    /**
     * Verifica si el usuario tiene documentos obligatorios pendientes de aceptar.
     *
     * @param Usuario $user
     * @return bool
     */
    private function checkUserPendingDocs(Usuario $user): bool
    {
        $roleIds = $user->roles->pluck('id')->toArray();
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');

        $docs = Documento::where('obligatorio', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $roleIds))
            ->whereHas('versionActual', fn ($q) => $q->where('cat_status', $idPublicado))
            ->with(['versionActual'])
            ->get();

        foreach ($docs as $doc) {
            /** @var Documento $doc */
            $versionVigente = $doc->versionActual;
            if ($versionVigente) {
                $aceptado = DocumentoAceptacion::where('usuario_id', $user->id)
                    ->where('documento_version_id', $versionVigente->id)
                    ->exists();

                if (! $aceptado) {
                    return true;
                }
            }
        }

        return false;
    }
}