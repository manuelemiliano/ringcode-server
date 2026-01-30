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

    // Tiempo máximo de ejecución del script Python (ej. 2 minutos)
    public $timeout = 120;

    protected $search;

    public function __construct($search = null)
    {
        $this->search = $search;
    }

    public function handle(): void
    {
        $pythonBin = base_path('python/venv/bin/python3');
        $scriptPath = base_path('python/scripts/full_flow_mapper.py');
        $projectPath = base_path();
        
        // Ejecutamos Python pasando la ruta base del proyecto
        $command = "{$pythonBin} {$scriptPath} {$projectPath} " . escapeshellarg($this->search);
        $result = Process::run($command);


        if ($result->successful()) {
            $data = json_decode($result->output(), true);
            
            // Notificamos a la UI que la imagen está lista
            if (isset($data['image_url'])) {
                event(new ArchitectureMapGenerated($data['image_url']));
            }
        }
    }
}