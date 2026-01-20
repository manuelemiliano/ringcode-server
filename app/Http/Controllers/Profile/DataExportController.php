<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Models\AuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionUsuario;
use App\Jobs\ExportUserDataJob;

class DataExportController extends Controller
{

    /**
     * Inicia la solicitud (Protegido por password.confirm)
     * @return RedirectResponse
     */
    public function requestExport(): RedirectResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        // Despachar el trabajo a la cola (Horizon)
        ExportUserDataJob::dispatch($user)->onQueue('default');

        // Redirección inmediata al perfil
        return redirect()->route('profile.edit')
            ->with('success', 'La solicitud de exportación ha comenzado. Recibirás un correo electrónico con el enlace de descarga cuando el archivo esté listo.');
    }

    /**
     * Método para servir el archivo (Protegido por URL firmada)
     * @param Request $request
     * @param string $filename
     * @return StreamedResponse
     */
    public function downloadFile(Request $request, string $filename): StreamedResponse
    {
        // Verificar firma (Seguridad extra)
        if (! $request->hasValidSignature()) {
            abort(403, 'El enlace ha expirado o no es válido.');
        }

        // Sanitización básica aunque Laravel protege el routing
        $path = 'private/exports/' . basename($filename);

        // 1. Verificar en disco LOCAL
        if (! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            abort(404, 'El archivo ya no existe o ha expirado.');
        }

        // 2. Descargar del disco LOCAL (Retorna StreamedResponse)
        return \Illuminate\Support\Facades\Storage::disk('local')->download($path);
    }

    /**
     * Descarga directa síncrona (Método alternativo)
     * @param Request $request
     * @return StreamedResponse
     */
    public function download(Request $request): StreamedResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "my_data_{$user->usuario}_{$timestamp}.json";

        // 1. Datos de Cuenta (Core)
        $accountData = $user->only(['nombres', 'apellido_paterno', 'apellido_materno', 'usuario', 'correo', 'created_at']);
        
        // Null safe operator para evitar errores si la relación no está cargada
        $accountData['estatus'] = $user->estatus->etiqueta ?? 'Desconocido';

        // 2. Datos de Perfil Extendido
        $profileData = [];
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        
        if ($idActivo !== null) {
            $configs = $user->configuraciones()
                            ->where('cat_status', $idActivo)
                            ->get();

            foreach ($configs as $config) {
                /** @var ConfiguracionUsuario $config */
                $profileData[$config->clave] = $user->getConfig($config->clave);
            }
        }

        // 3. Historial Legal
        $legalData = $user->aceptaciones()->with('version.documento')->get()->map(function ($aceptacion) {
            return [
                'documento' => $aceptacion->version->documento->nombre ?? 'Desconocido',
                'version_aceptada' => $aceptacion->version->version,
                'fecha_aceptacion' => $aceptacion->aceptado_en,
                'ip' => $aceptacion->ip_address,
                'user_agent' => $aceptacion->user_agent
            ];
        });

        // 4. Logs de Actividad
        $auditData = AuditLog::where('usuario_id', (int)$user->id)
                             ->orderBy('created_at', 'desc')
                             ->limit(1000)
                             ->get()
                             ->map(function ($log) {
                                 return [
                                     'fecha' => $log->created_at->toDateTimeString(),
                                     'accion' => $log->permiso,
                                     'metodo' => $log->metodo,
                                     'url' => $log->url,
                                     'ip' => $log->ip,
                                     'detalles' => $log->payload
                                 ];
                             });

        // Estructura Final del JSON
        $exportData = [
            'meta' => [
                'generated_at' => now()->toDateTimeString(),
                'generator' => config('app.name'),
                'user_id' => $user->id
            ],
            'cuenta' => $accountData,
            'perfil' => $profileData,
            'consentimientos_legales' => $legalData,
            'historial_actividad_reciente' => $auditData
        ];

        // Retornar descarga stream
        return response()->streamDownload(function () use ($exportData) {
            echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename);
    }
}