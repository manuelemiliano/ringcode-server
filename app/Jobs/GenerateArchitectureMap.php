<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Process;

class GenerateArchitectureMap implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $pythonBin = base_path('python/venv/bin/python3');
        $scriptPath = base_path('python/scripts/recursive_mapper.py');
        
        $result = Process::run("{$pythonBin} {$scriptPath} " . base_path());

        if ($result->successful()) {
            $data = json_decode($result->output(), true);
            // Aquí lanzamos un evento de WebSocket para la UI
            event(new ArchitectureMapGenerated($data['image_url']));
        }
    }
}