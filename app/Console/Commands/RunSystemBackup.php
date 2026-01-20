<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ConfiguracionSistema;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;

class RunSystemBackup extends Command
{
    protected $signature = 'system:backup';
    protected $description = 'Ejecuta el respaldo completo (SQL + Mongo) y lo envía al servidor remoto configurado.';

    public function handle()
    {
        $this->info('Iniciando protocolo de respaldo...');

        // 1. Validar si está activo
        if (ConfiguracionSistema::getValor('backup_enabled') !== true) {
            $this->warn('Respaldos desactivados en configuración. Abortando.');
            return 0;
        }

        // 2. Configurar el Disco SFTP Dinámicamente
        $this->configureRemoteDisk();

        // 3. Dump de MongoDB (NoSQL)
        $mongoDumpPath = $this->dumpMongoDB();

        // 4. Configurar Spatie para incluir el dump de Mongo
        // Spatie por defecto respalda la BD Relacional (MariaDB) definida en .env
        // Le decimos que incluya el archivo de Mongo como si fuera un archivo más del sistema.
        Config::set('backup.backup.source.files.include', [
            $mongoDumpPath, // El archivo .gz de Mongo
            // base_path('storage/app/public'), // Descomentar si quieres respaldar imágenes subidas
        ]);

        // Decirle a Spatie que use nuestro disco dinámico
        Config::set('backup.backup.destination.disks', ['sftp_dynamic']);

        try {
            // 5. Ejecutar Spatie Backup
            $this->info('Ejecutando Spatie Backup...');
            $this->call('backup:run', ['--only-db' => false]); // --only-db false para que incluya archivos (el dump de mongo)

            $this->info('Respaldo enviado exitosamente al servidor remoto.');
            
            // Log de Auditoría Exitoso
            \App\Jobs\ProcessAuditLog::dispatch([
                'usuario_id' => null,
                'usuario_nombre' => 'SYSTEM',
                'permiso' => 'system.backup',
                'url' => 'CLI',
                'metodo' => 'CRON',
                'ip' => '127.0.0.1',
                'status' => 200,
                'payload' => ['destination' => 'SFTP', 'includes' => ['MariaDB', 'MongoDB']],
                'created_at' => now(),
            ]);

        } catch (\Exception $e) {
            $this->error('Error en respaldo: ' . $e->getMessage());
            Log::error('Backup Failed: ' . $e->getMessage());
        } finally {
            // 6. Limpieza
            if (file_exists($mongoDumpPath)) {
                unlink($mongoDumpPath);
                $this->info('Archivos temporales eliminados.');
            }
        }
    }

    private function configureRemoteDisk()
    {
        $config = [
            'driver' => 'sftp',
            'host' => ConfiguracionSistema::getValor('backup_remote_host'),
            'username' => ConfiguracionSistema::getValor('backup_remote_username'),
            'password' => ConfiguracionSistema::getValor('backup_remote_password'),
            'root' => ConfiguracionSistema::getValor('backup_remote_path'),
            // 'privateKey' => '/path/to/key', // Opcional si usas llaves en vez de password
            'visibility' => 'private',
            'directory_visibility' => 'private',
            'timeout' => 30,
        ];

        // Inyectamos la configuración en tiempo de ejecución
        Config::set('filesystems.disks.sftp_dynamic', $config);
    }

    private function dumpMongoDB()
    {
        $this->info('Generando Dump de MongoDB...');
        
        $dbName = env('DB_MONGO_DATABASE', 'auditoria_db');
        $host = env('DB_MONGO_HOST', '127.0.0.1');
        $port = env('DB_MONGO_PORT', 27017);
        $filename = storage_path('app/backup-temp/mongo-dump-' . date('Y-m-d-His') . '.gz');

        // Asegurar directorio
        if (!file_exists(dirname($filename))) {
            mkdir(dirname($filename), 0755, true);
        }

        // Comando mongodump (requiere mongo-tools instalado en el servidor)
        // --archive comprime todo en un solo archivo
        $command = "mongodump --host=\"$host\" --port=\"$port\" --db=\"$dbName\" --archive=\"$filename\" --gzip";

        // Ejecutar proceso
        $process = Process::fromShellCommandline($command);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        $this->info("MongoDB exportado a: $filename");
        return $filename;
    }
}