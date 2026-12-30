<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Models\AuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionUsuario;
use App\Jobs\ExportUserDataJob;
use Illuminate\Support\Facades\Storage;
use App\Models\Usuario;


class DataExportController extends Controller
{
    /**
     * Solicitar exportación asíncrona (protegido por password.confirm)
     */
    public function requestExport(): RedirectResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        // Despachar job a la cola
        ExportUserDataJob::dispatch($user)->onQueue('default');

        return redirect()->route('profile.edit')
            ->with('success', 'La solicitud de exportación ha comenzado. Recibirás un correo electrónico con el enlace de descarga cuando el archivo esté listo.');
    }

    /**
     * Descargar archivo usando token (desde S3 a través de Laravel)
     */
    public function downloadFile(Request $request, string $token): StreamedResponse
    {
        // 1. Obtener datos del token desde cache (mixed)
        $data = Cache::get('export_token_' . $token);
        
        // Validamos que sea un array. Si es null o algo raro, 404.
        if (! is_array($data)) {
            abort(404, 'El enlace ha expirado o no es válido.');
        }

        // TRUCO NIVEL 9: "Shape definition"
        // Le decimos a PHPStan: "Ya validé que es array, ahora créeme: tiene esta estructura".
        /** @var array{user_id: int, path: string, filename: string} $data */
        $exportData = $data;

        // 2. Validar que el usuario autenticado sea el dueño del archivo
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        // PHPStan ya sabe que $exportData['user_id'] es int.
        if ($exportData['user_id'] !== $user->id) {
            abort(403, 'No tienes permiso para descargar este archivo.');
        }

        // 3. Verificar que el archivo existe en S3
        // PHPStan ya sabe que $exportData['path'] es string.
        $path = $exportData['path'];
        
        if (!Storage::disk('s3')->exists($path)) {
            abort(404, 'El archivo ya no existe o ha expirado.');
        }

        // 5. Descargar desde S3 y servir al usuario
        return Storage::disk('s3')->download(
            $path,
            $exportData['filename'], // PHPStan sabe que es string
            [
                'Content-Type' => 'application/json',
                // Concatenación segura porque filename es string garantizado
                'Content-Disposition' => 'attachment; filename="' . $exportData['filename'] . '"'
            ]
        );
    }

    /**
     * Descarga directa síncrona (sin cola, sin correo)
     * Útil para testing o necesidades inmediatas
     */
    public function download(Request $request): StreamedResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        $timestamp = now()->format('Y-m-d_His');
        $filename = "my_data_{$user->usuario}_{$timestamp}.json";

        // Recolectar datos
        $exportData = $this->collectUserData($user);

        // Retornar descarga directa
        return response()->streamDownload(function () use ($exportData) {
            echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Recolectar datos del usuario (método privado para descarga síncrona)
     * @param Usuario $user
     * @return array<string, mixed>
     */
    private function collectUserData($user): array
    {
        // 1. Datos de Cuenta
        $accountData = $user->only([
            'nombres', 
            'apellido_paterno', 
            'apellido_materno', 
            'usuario', 
            'correo', 
            'created_at'
        ]);
        
        $accountData['estatus'] = $user->estatus->etiqueta ?? 'Desconocido';

        // 2. Datos de Perfil
        $profileData = [];
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        
        if ($idActivo !== null) {
            $configs = $user->configuraciones()
                ->where('cat_status', $idActivo)
                ->get();

            foreach ($configs as $config) {
                $profileData[$config->clave] = $user->getConfig($config->clave);
            }
        }

        // 3. Historial Legal
        $legalData = $user->aceptaciones()
            ->with('version.documento')
            ->get()
            ->map(function ($aceptacion) {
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
                    'metodo' => $log->metodo ?? null,
                    'url' => $log->url ?? null,
                    'ip' => $log->ip,
                    'detalles' => $log->payload
                ];
            });

        return [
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
    }
}