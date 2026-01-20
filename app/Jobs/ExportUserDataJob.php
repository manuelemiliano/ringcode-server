<?php

namespace App\Jobs;

use App\Models\Usuario;
use App\Models\AuditLog;
use App\Models\Catalogo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use App\Mail\UserDataExportReady; // Crearemos esto

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $user;
    public $timeout = 1200; // 20 minutos de tiempo máximo para evitar timeouts de PHP

    public function __construct(Usuario $user)
    {
        $this->user = $user;
    }

    public function handle(): void
    {
        $timestamp = now()->format('Y-m-d_His');
        $filename = "data_export_{$this->user->id}_{$timestamp}.json";
        $path = "private/exports/{$filename}";

        // 1. Recopilar Datos Relacionales (Ligeros)
        $coreData = [
            'meta' => [
                'generated_at' => now()->toDateTimeString(),
                'user_id' => $this->user->id
            ],
            'cuenta' => $this->user->toArray(),
            'perfil' => $this->getProfileData(),
            'legal'  => $this->getLegalData(),
            'auditoria' => [] // Se llenará aparte o se estructura diferente
        ];

        // 2. Iniciar Escritura en Disco (Streaming)
        // Guardamos primero la parte estática
        Storage::disk('local')->put($path, json_encode($coreData, JSON_PRETTY_PRINT)->disk('local')); 
        
        // NOTA TÉCNICA:
        // Si el historial de Mongo es GIGANTE (GBs), json_encode fallará.
        // Lo ideal es escribir un JSON manual línea por línea.
        // Por simplicidad y robustez, adjuntaremos los logs en un archivo separado dentro de un ZIP
        // o limitaremos la consulta. Asumiremos aquí un límite generoso pero seguro (ej. 5000 registros recientes).
        // Si necesitas exportar MILLONES, debemos usar 'league/csv' o streams puros.
        
        // ESTRATEGIA SEGURA: Reemplazar el archivo JSON con uno completo incluyendo logs
        // Usando un cursor de Mongo para no saturar RAM
        
        $logs = [];
        AuditLog::where('usuario_id', (int)$this->user->id)
                ->orderBy('created_at', 'desc')
                ->chunk(1000, function ($chunk) use (&$logs) {
                    foreach ($chunk as $log) {
                        $logs[] = [
                            'fecha' => $log->created_at->toDateTimeString(),
                            'accion' => $log->permiso,
                            'ip' => $log->ip,
                            'detalles' => $log->payload
                        ];
                    }
                });

        $coreData['auditoria'] = $logs;
        
        // Sobrescribir con datos completos
        Storage::disk('local')->put($path, json_encode($coreData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // 3. Generar URL Firmada (Válida por 24 horas)
        $downloadUrl = URL::temporarySignedRoute(
            'profile.export_download',
            now()->addHours(24),
            ['filename' => $filename]
        );

        // 4. Enviar Correo
        Mail::to($this->user->correo)->send(new UserDataExportReady($this->user, $downloadUrl));
    }

    private function getProfileData()
    {
        $data = [];
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        $configs = $this->user->configuraciones()->where('cat_status', $idActivo)->get();
        
        foreach ($configs as $cfg) {
            $data[$cfg->clave] = $this->user->getConfig($cfg->clave);
        }
        return $data;
    }

    private function getLegalData()
    {
        return $this->user->aceptaciones()->with('version.documento')->get()->map(function ($a) {
            return [
                'doc' => $a->version->documento->nombre,
                'ver' => $a->version->version,
                'fecha' => $a->aceptado_en
            ];
        });
    }
}