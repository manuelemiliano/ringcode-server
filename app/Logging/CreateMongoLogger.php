<?php

namespace App\Logging;

use Monolog\Logger;
use Monolog\Handler\MongoDBHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\FallbackGroupHandler;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use MongoDB\Client;
use Monolog\LogRecord;

class CreateMongoLogger
{
    /**
     * Create a custom Monolog instance.
     *
     * @param  array<string, mixed>  $config
     * @return \Monolog\Logger
     */
    public function __invoke(array $config)
    {
        // 1. Obtener la instancia del cliente de MongoDB existente.
        // Asumimos que tu conexión en config/database.php se llama 'mongodb'.
        // Si usas el paquete mongodb/laravel-mongodb, esto obtiene el driver bajo nivel.
        $connection = DB::connection('mongodb');
        
        // Obtenemos el cliente nativo (MongoDB\Client) y el nombre de la BD.
        /** @var \MongoDB\Laravel\Connection $connection */
        $client = $connection->getClient();
        if (! $client) {
            throw new \RuntimeException('No se pudo obtener la instancia del cliente MongoDB.');
        }



        $databaseName = $connection->getDatabaseName();
        $collectionName = 'system_errors';

        // 2. Configurar el Handler Principal (MongoDB)
        $mongoHandler = new MongoDBHandler(
            $client,
            $databaseName,
            $collectionName
        );

        // 3. Configurar el Handler de Respaldo (Local Daily)
        // Si Mongo falla, guardaremos en storage/logs/laravel-YYYY-MM-DD.log
        $fallbackFileHandler = new RotatingFileHandler(
            storage_path('logs/laravel.log'),
            14, // Retener 14 días localmente si hay fallos
            Logger::DEBUG
        );

        // 4. Implementar FallbackGroupHandler
        // Intenta el primero (Mongo). Si lanza excepción, usa el segundo (Archivo).
        $handler = new FallbackGroupHandler([
            $mongoHandler,
            $fallbackFileHandler
        ]);

        // 5. Instanciar el Logger
        $logger = new Logger('mongo_custom');
        $logger->pushHandler($handler);

        // 6. Agregar Procesador para Contexto Extra (Environment)
        $logger->pushProcessor(function (LogRecord $record) {
            // En Monolog 3, $record es un Objeto Inmutable.
            // No podemos hacer $record['extra']['x'] = y.
            // Debemos devolver una copia nueva usando ->with().
            
            $extra = [
                'env' => App::environment(),
                'server_ip' => request()->server('SERVER_ADDR') ?? 'cli',
            ];

            $correlationId = Context::get('correlation_id');
            if (is_string($correlationId) && $correlationId !== '') {
                $extra['correlation_id'] = $correlationId;
            }

            return $record->with(extra: array_merge($record->extra, $extra));
        });

        return $logger;
    }
}