<?php
namespace App\Jobs;

use App\Events\ArchitectureMapGenerated;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class GenerateFullArchitectureMap implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $pythonBin = base_path('python/venv/bin/python3');
        $scriptPath = base_path('python/scripts/full_flow_mapper.py');
        $localPath = storage_path('app/public/full_flow_map.svg');

        // DEBUG: Log antes de empezar
        \Log::info("Iniciando Job. Buscando script en: $scriptPath");

        $process = Process::run("{$pythonBin} {$scriptPath} " . base_path());

        // DEBUG: Log del resultado de Python
        if ($process->failed()) {
            \Log::error("Python falló: " . $process->errorOutput());
            return;
        }

        if (file_exists($localPath)) {
            \Log::info("Archivo encontrado. Intentando subir a MinIO...");
            
            $uploaded = Storage::disk('s3')->put(
                'architecture/full_flow_map.svg', 
                fopen($localPath, 'r+'), 
                'public'
            );

            \Log::info($uploaded ? "¡Subida exitosa a S3!" : "Fallo en la subida a S3.");
        } else {
            \Log::error("El archivo local NO se creó en: $localPath");
        }
    }
}