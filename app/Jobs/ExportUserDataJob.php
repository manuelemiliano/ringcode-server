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
use Illuminate\Support\Facades\Storage; // <--- Importamos la Fachada aquí
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use App\Mail\UserDataExportReady;

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $user;
    public $timeout = 1200;

    public function __construct(Usuario $user)
    {
        $this->user = $user;
    }

    public function handle(): void
    {
        $timestamp = now()->format('Y-m-d_His');
        $filename = "data_export_{$this->user->id}_{$timestamp}.json";
        $path = "private/exports/{$filename}";

        // 1. Recopilar Datos Relacionales
        $coreData = [
            'meta' => [
                'generated_at' => now()->toDateTimeString(),
                'user_id' => $this->user->id
            ],
            'cuenta' => $this->user->toArray(),
            'perfil' => $this->getProfileData(),
            'legal'  => $this->getLegalData(),
            'auditoria' => []
        ];

        // 2. Guardar estructura inicial (Usando disco LOCAL explícitamente)
        Storage::disk('local')->put($path, json_encode($coreData, JSON_PRETTY_PRINT)); 
        
        // 3. Recopilar Logs de Auditoría (Mongo)
        $logs = [];
        // Traemos los últimos 2000 registros para no saturar memoria
        AuditLog::where('usuario_id', (int)$this->user->id)
                ->orderBy('created_at', 'desc')
                ->limit(2000)
                ->get() // Usamos get() simple para evitar problemas de cursores en Jobs serializados
                ->each(function ($log) use (&$logs) {
                    $logs[] = [
                        'fecha' => $log->created_at->toDateTimeString(),
                        'accion' => $log->permiso,
                        'ip' => $log->ip,
                        'detalles' => $log->payload
                    ];
                });

        $coreData['auditoria'] = $logs;
        
        // 4. Sobrescribir con datos completos (Disco LOCAL)
        Storage::disk('local')->put($path, json_encode($coreData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // 5. Generar URL Firmada
        $downloadUrl = URL::temporarySignedRoute(
            'profile.export_download',
            now()->addHours(24),
            ['filename' => $filename]
        );

        // 6. Enviar Correo
        Mail::to($this->user->correo)->send(new UserDataExportReady($this->user, $downloadUrl));
    }

    private function getProfileData()
    {
        $data = [];
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        
        if ($idActivo) {
            $configs = $this->user->configuraciones()->where('cat_status', $idActivo)->get();
            foreach ($configs as $cfg) {
                $data[$cfg->clave] = $this->user->getConfig($cfg->clave);
            }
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