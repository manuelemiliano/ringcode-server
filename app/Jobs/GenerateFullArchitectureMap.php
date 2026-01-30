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
            

            $stream = fopen($localPath, 'r+');

            // FIX NIVEL 9: Validar que el archivo se abrió correctamente
            if ($stream === false) {
                throw new \RuntimeException("Error crítico: No se pudo abrir el archivo de arquitectura en $localPath");
            }

            $uploaded = Storage::disk('s3')->put(
                'architecture/full_flow_map.svg', 
                $stream, // Ahora PHPStan sabe que esto es un resource 100% real
                'public'
            );

            // Buena práctica: cerrar el recurso explícitamente si sigue abierto
            if (is_resource($stream)) {
                fclose($stream);
            }

            \Log::info($uploaded ? "¡Subida exitosa a S3!" : "Fallo en la subida a S3.");
        } else {
            \Log::error("El archivo local NO se creó en: $localPath");
        }
    }
}