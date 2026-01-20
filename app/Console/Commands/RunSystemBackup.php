<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ConfiguracionSistema;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use RuntimeException;

class RunSystemBackup extends Command
{
    /** @var string */
    protected $signature = 'system:backup';

    /** @var string */
    protected $description = 'Ejecuta el respaldo completo (SQL + Mongo) y lo envía al servidor remoto configurado.';

    /**
     * Ejecuta el comando.
     * @return int
     */
    public function handle(): int
    {
        $this->info('Iniciando protocolo de respaldo...');

        // 1. Validar si está activo (Type Narrowing explícito)
        $isEnabled = (bool) ConfiguracionSistema::getValor('backup_enabled', false);
        
        if (!$isEnabled) {
            $this->warn('Respaldos desactivados en configuración. Abortando.');
            return Command::SUCCESS;
        }

        // 2. Configurar el Disco SFTP (Valida tipos antes de configurar)
        $this->configureRemoteDisk();

        $mongoDumpPath = null;

        try {
            // 3. Dump de MongoDB (NoSQL)
            // Asignamos a variable externa para poder limpiarla en finally
            $mongoDumpPath = $this->dumpMongoDB();

            // 4. Configurar Spatie para incluir el dump de Mongo
            Config::set('backup.backup.source.files.include', [
                $mongoDumpPath,
            ]);

            // Decirle a Spatie que use nuestro disco dinámico
            Config::set('backup.backup.destination.disks', ['sftp_dynamic']);

            // 5. Ejecutar Spatie Backup
            $this->info('Ejecutando Spatie Backup...');
            
            // run() devuelve int, validamos éxito
            $exitCode = $this->call('backup:run', ['--only-db' => false]);

            if ($exitCode !== Command::SUCCESS) {
                throw new RuntimeException("El comando backup:run falló con código $exitCode");
            }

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

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Error en respaldo: ' . $e->getMessage());
            
            // Log seguro: No loguear trazas completas si contienen credenciales
            Log::error('Backup Failed: ' . $e->getMessage());
            
            return Command::FAILURE;

        } finally {
            // 6. Limpieza segura (Nivel 8: Verificar nulidad y existencia)
            if (is_string($mongoDumpPath) && file_exists($mongoDumpPath)) {
                unlink($mongoDumpPath);
                $this->info('Archivos temporales eliminados.');
            }
        }
    }

    /**
     * Configura el disco remoto en tiempo de ejecución.
     * @return void
     */
    private function configureRemoteDisk(): void
    {
        // Casting explícito para evitar 'mixed' o 'null' en la configuración del driver
        // Esto satisface Larastan Nivel 8 y evita errores de conexión silenciosos
        $config = [
            'driver' => 'sftp',
            'host' => (string) ConfiguracionSistema::getValor('backup_remote_host', ''),
            'username' => (string) ConfiguracionSistema::getValor('backup_remote_username', ''),
            'password' => (string) ConfiguracionSistema::getValor('backup_remote_password', ''),
            'root' => (string) ConfiguracionSistema::getValor('backup_remote_path', '/'),
            'visibility' => 'private',
            'directory_visibility' => 'private',
            'timeout' => 30,
        ];

        Config::set('filesystems.disks.sftp_dynamic', $config);
    }

    /**
     * Genera el dump de MongoDB usando procesos seguros.
     * @return string Ruta del archivo generado
     * @throws ProcessFailedException
     */
    private function dumpMongoDB(): string
    {
        $this->info('Generando Dump de MongoDB...');
        
        // Uso de config() en lugar de env() para estabilidad en producción
        $dbName = (string) config('database.connections.mongodb.database', 'auditoria_db');
        $host = (string) config('database.connections.mongodb.host', '127.0.0.1');
        $port = (string) config('database.connections.mongodb.port', '27017');
        
        $fileName = 'mongo-dump-' . date('Y-m-d-His') . '.gz';
        $fullPath = storage_path('app/backup-temp/' . $fileName);
        $directory = dirname($fullPath);

        // Validación de directorio (Nivel 8)
        if (!is_dir($directory)) {
            if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Directory "%s" was not created', $directory));
            }
        }

        // SEGURIDAD ISO 27001: Usar array para evitar inyección de comandos
        // Process escapará automáticamente los argumentos
        $process = new Process([
            'mongodump',
            '--host', $host,
            '--port', $port,
            '--db', $dbName,
            '--archive=' . $fullPath,
            '--gzip'
        ]);

        $process->setTimeout(300); // 5 minutos máximo
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        $this->info("MongoDB exportado a: $fullPath");
        
        return $fullPath;
    }
}