<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\AuditLog;
use App\Models\Catalogo;

class DataExportController extends Controller
{
    public function download(Request $request)
    {
        $user = Auth::user();
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "my_data_{$user->usuario}_{$timestamp}.json";

        // 1. Datos de Cuenta (Core)
        $accountData = $user->only(['nombres', 'apellido_paterno', 'apellido_materno', 'usuario', 'correo', 'created_at']);
        $accountData['estatus'] = $user->estatus?->etiqueta ?? 'Desconocido';

        // 2. Datos de Perfil Extendido (EAV - Desencriptado)
        // Usamos el helper getConfig() para asegurar que si hay datos cifrados (celular), se exporten legibles.
        $profileData = [];
        $configs = $user->configuraciones()
                        ->where('cat_status', Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id'))
                        ->get();

        foreach ($configs as $config) {
            // Reutilizamos el método getConfig del modelo Usuario que ya maneja la desencriptación automática
            $profileData[$config->clave] = $user->getConfig($config->clave);
        }

        // 3. Historial Legal (Consentimiento)
        $legalData = $user->aceptaciones()->with('version.documento')->get()->map(function ($aceptacion) {
            return [
                'documento' => $aceptacion->version->documento->nombre,
                'version_aceptada' => $aceptacion->version->version,
                'fecha_aceptacion' => $aceptacion->aceptado_en,
                'ip' => $aceptacion->ip_address,
                'user_agent' => $aceptacion->user_agent
            ];
        });

        // 4. Logs de Actividad (MongoDB - Últimos 1000 eventos)
        // Limitamos para no saturar la memoria PHP en una descarga sincrónica.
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

        // Retornar descarga stream (para no cargar todo el string en memoria)
        return response()->streamDownload(function () use ($exportData) {
            echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename);
    }
}