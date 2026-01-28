<?php

namespace App\Logging;

use Monolog\Logger;
use Monolog\Handler\MongoDBHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\FallbackGroupHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\App;
use MongoDB\Client;

class CreateMongoLogger
{
    /**
     * Create a custom Monolog instance.
     *
     * @param  array  $config
     * @return \Monolog\Logger
     */
    public function __invoke(array $config)
    {
        // 1. Obtener la instancia del cliente de MongoDB existente.
        // Asumimos que tu conexión en config/database.php se llama 'mongodb'.
        // Si usas el paquete mongodb/laravel-mongodb, esto obtiene el driver bajo nivel.
        $connection = DB::connection('mongodb');
        
        // Obtenemos el cliente nativo (MongoDB\Client) y el nombre de la BD.
        /** @var \MongoDB\Client $client */
        $client = $connection->getClient();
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
        $logger->pushProcessor(function ($record) {
            // Monolog 3 (Laravel 10/11/12) usa objetos LogRecord o arrays dependiendo de la versión interna,
            // pero el método pushProcessor suele permitir modificar el array 'extra'.
            
            $record['extra']['env'] = App::environment();
            $record['extra']['server_ip'] = request()->server('SERVER_ADDR') ?? 'cli';
            
            return $record;
        });

        return $logger;
    }
}