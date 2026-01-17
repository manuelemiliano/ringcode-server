<?php

namespace App\Http\Middleware;

use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPendingDocuments
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        // 1. Si no hay usuario, pasa (lo atrapa el auth middleware)
        if (! $user) {
            return $next($request);
        }

        // 2. Excepciones: Rutas permitidas
        // (Logout, Rutas de Legal, y Rutas de Admin Legal para que el admin no se bloquee a sí mismo editando)
        if ($request->routeIs('legal.show_pending') ||
            $request->routeIs('legal.accept') ||
            $request->routeIs('logout') ||
            $request->is('admin/legal*')) { // Opcional: permitir al admin entrar al módulo legal
            return $next($request);
        }

        // 3. Verificación Rápida (Optimización)
        // Usamos la misma lógica del controlador pero simplificada para solo detectar existencia
        // Idealmente: Cachear este resultado por request o session para no saturar DB

        $tienePendientes = $this->checkUserPendingDocs($user);

        if ($tienePendientes) {
            return redirect()->route('legal.show_pending');
        }

        return $next($request);
    }

    private function checkUserPendingDocs($user)
    {
        // Lógica replicada del controlador (podrías moverla a un Service para no repetir)
        $roleIds = $user->roles->pluck('id')->toArray();
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');

        $docs = Documento::where('obligatorio', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $roleIds))
            ->whereHas('versionActual', fn ($q) => $q->where('cat_status', $idPublicado))
            ->with(['versionActual'])
            ->get();

        foreach ($docs as $doc) {
            $versionVigente = $doc->versionActual;
            if ($versionVigente) {
                $aceptado = DocumentoAceptacion::where('usuario_id', $user->id)
                    ->where('documento_version_id', $versionVigente->id)
                    ->exists();

                if (! $aceptado) {
                    return true;
                } // Encontró uno pendiente
            }
        }

        return false;
    }
}
