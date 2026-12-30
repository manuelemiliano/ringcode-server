<?php

namespace App\Jobs;

use App\Models\Usuario;
use App\Models\AuditLog;
use App\Models\Catalogo;
use App\Models\ConfiguracionUsuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use App\Mail\UserDataExportReady;

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // 1. Tipado Estricto de Propiedades
    public Usuario $user;
    public int $timeout = 1200;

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

        // 2. Guardar estructura inicial
        // CORRECCIÓN: Agregamos JSON_THROW_ON_ERROR para garantizar retorno 'string'
        Storage::disk('local')->put(
            $path, 
            json_encode($coreData, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        ); 
        
        // 3. Recopilar Logs de Auditoría (Mongo)
        $logs = [];
        
        AuditLog::where('usuario_id', (int)$this->user->id)
                ->orderBy('created_at', 'desc')
                ->limit(2000)
                ->get() 
                ->each(function ($log) use (&$logs) {
                    $logs[] = [
                        'fecha' => $log->created_at->toDateTimeString(),
                        'accion' => $log->permiso,
                        'ip' => $log->ip,
                        'detalles' => $log->payload
                    ];
                });

        $coreData['auditoria'] = $logs;
        
        // CARGA LOCAL PARA ARQUITECTURA MONOLITICA
        /*Storage::disk('local')->put(
            $path, 
            json_encode($coreData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );

        // 5. Generar URL Firmada
        $downloadUrl = URL::temporarySignedRoute(
            'profile.export_download',
            now()->addHours(24),
            ['filename' => $filename]
        );
        Si se activa esta opcion el sistema esta preparado para la descarga local
        */

        // CARGA S3 PARA ARQUITECTURA DISTRIBUIDA
        Storage::disk('s3')->put(
            $path, 
            json_encode($coreData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ['mimetype' => 'application/json']
        );

        // Generar URL directa de MinIO (NO usa el controlador de Laravel)
        $downloadUrl = Storage::disk('s3')->temporaryUrl(
            $path,
            now()->addHours(24),
            [
                'ResponseContentDisposition' => 'attachment; filename="' . $filename . '"'
            ]
        );

        // 6. Enviar Correo
        Mail::to($this->user->correo)->send(new UserDataExportReady($this->user, $downloadUrl));
    }

    /**
     * Obtiene datos de perfil dinámicos.
     * @return array<string, mixed>
     */
    private function getProfileData(): array
    {
        $data = [];
        $idActivo = Catalogo::where('catalogo', 'CFG_ACTIVO')->value('id');
        
        if ($idActivo !== null) {
            $configs = $this->user->configuraciones()->where('cat_status', $idActivo)->get();
            
            foreach ($configs as $cfg) {
                /** @var ConfiguracionUsuario $cfg */
                $data[$cfg->clave] = $this->user->getConfig($cfg->clave);
            }
        }
        
        return $data;
    }

    /**
     * Obtiene historial legal (Shape Array para Nivel 8/9).
     * @return array<int, array{doc: mixed, ver: mixed, fecha: mixed}>
     */
    private function getLegalData(): array
    {
        $coleccion = $this->user->aceptaciones()
            ->with('version.documento')
            ->get()
            ->map(function ($a) {
                // CORRECCIÓN NIVEL 9:
                // Eliminamos los operadores NullSafe (?->).
                // PHPStan confía en que las relaciones existen sí o sí.
                return [
                    'doc' => $a->version->documento->nombre,
                    'ver' => $a->version->version,
                    'fecha' => $a->aceptado_en
                ];
            });

        $datos = $coleccion->values()->all();

        /** @var array<int, array{doc: mixed, ver: mixed, fecha: mixed}> $datos */
        return $datos;
    }
}