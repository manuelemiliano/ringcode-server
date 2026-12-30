<?php

namespace App\Http\Controllers;

use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LegalAcceptanceController extends Controller
{
    /**
     * Muestra el siguiente documento pendiente (Uno por uno).
     *
     * @return View|RedirectResponse
     */
    public function show(): View|RedirectResponse
    {
        $documentoPendiente = $this->getNextPendingDocument();

        if (! $documentoPendiente) {
            // Si no hay pendientes, lo mandamos al dashboard
            return redirect()->route('administracion.index');
        }

        // Parsear Markdown a HTML para lectura
        $Parsedown = new \Parsedown;
        /** @var \App\Models\DocumentoVersion $versionActual */
        $versionActual = $documentoPendiente->versionActual;
        $htmlContent = $Parsedown->text($versionActual->contenido);

        return view('auth.legal-acceptance', [
            'documento' => $documentoPendiente,
            'version' => $versionActual,
            'htmlContent' => $htmlContent,
            'pageTitle' => 'Aceptar documento',
        ]);
    }

    /**
     * Procesa la aceptación.
     *
     * @param Request $request
     * @param int|string $documentoId
     * @return RedirectResponse
     */
    public function accept(Request $request, $documentoId): RedirectResponse
    {
        $documento = Documento::findOrFail($documentoId);
        $versionPublicada = $documento->versionActual;

        if (! $versionPublicada) {
            return back()->with('error', 'El documento no tiene versión vigente.');
        }

        // Guardar la firma
        DocumentoAceptacion::create([
            'usuario_id' => Auth::id(),
            'documento_version_id' => $versionPublicada->id,
            'aceptado_en' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        // Verificar si hay más
        if ($this->getNextPendingDocument()) {
            return redirect()->route('legal.show_pending')
                ->with('success', 'Documento aceptado. Quedan documentos pendientes.');
        }

        return redirect()->route('administracion.index')
            ->with('success', 'Has aceptado todos los términos y condiciones.');
    }

    /**
     * Lógica central: Busca qué debe firmar el usuario.
     *
     * @return Documento|null
     */
    private function getNextPendingDocument(): ?Documento
    {
        /** @var Usuario|null $user */
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        // 1. Obtener los roles del usuario
        $roleIds = $user->roles->pluck('id')->toArray();

        // 2. ID del estatus PUBLICADO
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');

        // 3. Buscar candidatos
        $candidatos = Documento::where('obligatorio', true)
            ->whereHas('roles', function ($q) use ($roleIds) {
                $q->whereIn('roles.id', $roleIds);
            })
            ->whereHas('versionActual', function ($q) use ($idPublicado) {
                $q->where('cat_status', $idPublicado);
            })
            ->with(['versionActual'])
            ->get();

        // 4. Filtrar uno por uno
        /** @var Documento $doc */
        foreach ($candidatos as $doc) {
            $versionVigente = $doc->versionActual;

            if (! $versionVigente) {
                continue;
            }

            $yaFirmado = DocumentoAceptacion::where('usuario_id', $user->id)
                ->where('documento_version_id', $versionVigente->id)
                ->exists();

            if (! $yaFirmado) {
                return $doc;
            }
        }

        return null;
    }
}