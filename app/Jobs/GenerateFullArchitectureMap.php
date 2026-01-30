<?php
namespace App\Jobs;

use App\Events\ArchitectureMapGenerated;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Process;

class GenerateFullArchitectureMap implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // FIX NIVEL 9: Tipado estricto para propiedad pública
    public int $timeout = 120;

    // FIX NIVEL 9: Tipado estricto (string o null)
    protected ?string $search;

    // FIX NIVEL 9: Tipado en constructor
    public function __construct(?string $search = null)
    {
        $this->search = $search;
    }

    public function handle(): void
    {
        $pythonBin = base_path('python/venv/bin/python3');
        $scriptPath = base_path('python/scripts/full_flow_mapper.py');
        $projectPath = base_path();
        
        // Convertimos null a string vacío de forma segura para escapeshellarg
        $searchArg = (string) ($this->search ?? '');

        // Ejecutamos Python pasando la ruta base del proyecto
        $command = "{$pythonBin} {$scriptPath} {$projectPath} " . escapeshellarg($searchArg);
        $result = Process::run($command);

        if ($result->successful()) {
            // FIX NIVEL 9: json_decode devuelve mixed
            $data = json_decode($result->output(), true);
            
            // 1. Validamos que el resultado sea un array
            if (is_array($data) && isset($data['image_url'])) {
                
                // 2. Extraemos y validamos que la URL sea string antes de pasarla al Evento
                $url = $data['image_url'];
                
                if (is_string($url)) {
                    event(new ArchitectureMapGenerated($url));
                }
            }
        }
    }
}