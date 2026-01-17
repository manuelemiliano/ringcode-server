<?php

namespace App\Http\Controllers;

use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LegalAcceptanceController extends Controller
{
    /**
     * Muestra el siguiente documento pendiente (Uno por uno)
     */
    public function show()
    {
        $documentoPendiente = $this->getNextPendingDocument();

        if (! $documentoPendiente) {
            // Si no hay pendientes, lo mandamos al dashboard
            return redirect()->route('administracion.index');
        }

        // Parsear Markdown a HTML para lectura
        $Parsedown = new \Parsedown;
        $htmlContent = $Parsedown->text($documentoPendiente->versionActual->contenido);

        return view('auth.legal-acceptance', [
            'documento' => $documentoPendiente,
            'version' => $documentoPendiente->versionActual,
            'htmlContent' => $htmlContent,
            'pageTitle' => 'Aceptar documento',
        ]);
    }

    /**
     * Procesa la aceptación
     */
    public function accept(Request $request, $documentoId)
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
     * Lógica central: Busca qué debe firmar el usuario
     */
    /**
     * Lógica central: Busca qué debe firmar el usuario
     * (Sincronizada con la lógica del Middleware para evitar bucles)
     */
    private function getNextPendingDocument()
    {
        $user = Auth::user();

        // 1. Obtener los roles del usuario
        $roleIds = $user->roles->pluck('id')->toArray();

        // 2. ID del estatus PUBLICADO
        $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');

        // 3. Buscar candidatos: Documentos obligatorios para mi rol con versión publicada
        $candidatos = Documento::where('obligatorio', true)
            ->whereHas('roles', function ($q) use ($roleIds) {
                $q->whereIn('roles.id', $roleIds);
            })
            ->whereHas('versionActual', function ($q) use ($idPublicado) {
                $q->where('cat_status', $idPublicado);
            })
            ->with(['versionActual']) // Eager loading vital
            ->get();

        // 4. Filtrar uno por uno (Lógica infalible)
        foreach ($candidatos as $doc) {
            $versionVigente = $doc->versionActual;

            // Si por alguna razón no tiene versión vigente cargada, saltar
            if (! $versionVigente) {
                continue;
            }

            // Verificar si existe la firma EXACTA para esta versión
            $yaFirmado = DocumentoAceptacion::where('usuario_id', $user->id)
                ->where('documento_version_id', $versionVigente->id)
                ->exists();

            // Si NO está firmado, este es el ganador. Retornarlo inmediatamente.
            if (! $yaFirmado) {
                return $doc;
            }
        }

        // Si pasamos el bucle, no hay pendientes.
        return null;
    }
}
