<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\CreateMongoLogger;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Mockery;
use MongoDB\Client;
use MongoDB\Laravel\Connection;
use Monolog\Handler\FallbackGroupHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreateMongoLoggerTest extends TestCase
{
    #[Test]
    public function construye_logger_monolog_con_fallback_y_procesador_de_contexto(): void
    {
        Context::add('correlation_id', 'req-log-test-123');

        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getCollection')
            ->once()
            ->with('framedev_test', 'system_errors')
            ->andReturn(Mockery::mock(\MongoDB\Collection::class));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getClient')->once()->andReturn($client);
        $connection->shouldReceive('getDatabaseName')->once()->andReturn('framedev_test');

        DB::shouldReceive('connection')->once()->with('mongodb')->andReturn($connection);

        $factory = new CreateMongoLogger();
        $logger = $factory([]);

        $this->assertInstanceOf(Logger::class, $logger);
        $this->assertSame('mongo_custom', $logger->getName());
        $this->assertCount(1, $logger->getHandlers());
        $this->assertInstanceOf(FallbackGroupHandler::class, $logger->getHandlers()[0]);

        $processors = $logger->getProcessors();
        $this->assertCount(1, $processors);

        $record = new LogRecord(
            datetime: new \DateTimeImmutable(),
            channel: 'mongo_custom',
            level: Level::Error,
            message: 'Error de prueba',
            context: [],
            extra: ['existing' => 1],
        );

        /** @var LogRecord $processed */
        $processed = $processors[0]($record);
        $this->assertSame(1, $processed->extra['existing']);
        $this->assertSame('testing', $processed->extra['env']);
        $this->assertSame('cli', $processed->extra['server_ip']);
        $this->assertSame('req-log-test-123', $processed->extra['correlation_id']);

        Context::forget('correlation_id');
    }

    #[Test]
    public function lanza_runtime_exception_si_el_cliente_mongodb_es_nulo(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getClient')->once()->andReturn(null);

        DB::shouldReceive('connection')->once()->with('mongodb')->andReturn($connection);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('MongoDB');

        (new CreateMongoLogger())([]);
    }
}
