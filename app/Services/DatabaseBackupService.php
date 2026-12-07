<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use MongoDB\Laravel\Connection as MongoConnection;
use RuntimeException;
use Symfony\Component\Process\Process;

class DatabaseBackupService
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RESTORING = 'restoring';
    public const STATUS_RESTORED = 'restored';

    public function diskName(): string
    {
        $disk = config('database_backups.disk', 's3');

        return is_string($disk) && $disk !== '' ? $disk : 's3';
    }

    public function prefix(): string
    {
        $prefix = config('database_backups.prefix', 'database-backups');

        return trim(is_string($prefix) && $prefix !== '' ? $prefix : 'database-backups', '/');
    }

    /** @return array{sql_tables: list<string>, mongo_collections: list<string>} */
    public function sourceCatalog(): array
    {
        $tables = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (! is_string($table) || $table === '') {
                continue;
            }

            $table = $this->normalizeSqlTableName($table);
            if ($table !== '' && Schema::hasTable($table)) {
                $tables[] = $table;
            }
        }
        $tables = array_values(array_unique($tables));
        sort($tables);

        $collections = [];
        try {
            $connection = DB::connection('mongodb');
            if (! $connection instanceof MongoConnection) {
                throw new RuntimeException('La conexión mongodb no utiliza el driver MongoDB esperado.');
            }

            $cursor = $connection->getDatabase()->listCollections();
            foreach ($cursor as $collection) {
                $name = $collection->getName();
                if ($name !== '') {
                    $collections[] = $name;
                }
            }
        } catch (\Throwable) {
            // Mongo es opcional para instalaciones que solo respaldan SQL.
        }
        sort($collections);

        return ['sql_tables' => $tables, 'mongo_collections' => array_values(array_unique($collections))];
    }

    /** @return list<array<string, mixed>> */
    public function listBackups(): array
    {
        $disk = Storage::disk($this->diskName());
        $manifests = [];

        foreach ($disk->allFiles($this->prefix()) as $path) {
            if (! str_ends_with($path, '/manifest.json')) {
                continue;
            }

            try {
                $contents = $disk->get($path);
                if (! is_string($contents)) {
                    continue;
                }
                $payload = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($payload) && isset($payload['id'], $payload['status'])) {
                    $manifests[] = $payload;
                }
            } catch (\Throwable) {
                // Ignorar manifiestos incompletos/corruptos sin romper el panel.
            }
        }

        usort($manifests, static fn (array $a, array $b): int => strcmp(
            (string) ($b['created_at'] ?? ''),
            (string) ($a['created_at'] ?? '')
        ));

        return $manifests;
    }

    /**
     * @param array<string, mixed> $selection
     * @return array<string, mixed>
     */
    public function createPendingManifest(string $id, array $selection, ?int $requestedBy): array
    {
        $this->ensurePrefix();
        $manifest = [
            'id' => $id,
            'reference' => 'DB-'.strtoupper(substr(str_replace('-', '', $id), 0, 8)),
            'status' => self::STATUS_PENDING,
            'created_at' => now()->toISOString(),
            'queued_at' => now()->toISOString(),
            'updated_at' => now()->toISOString(),
            'requested_by' => $requestedBy,
            'queue' => [
                'connection' => $this->configString('database_backups.queue_connection', 'redis'),
                'name' => $this->configString('database_backups.queue', 'default'),
            ],
            'selection' => $selection,
            'components' => [],
            'total_bytes' => 0,
            'total_records' => 0,
            'error' => null,
            'storage' => [
                'prefix' => $this->remotePath($id, ''),
                'manifest' => $this->manifestPath($id),
                'components' => [],
            ],
        ];
        $this->writeManifest($manifest);

        return $manifest;
    }

    public function runCreate(string $id): void
    {
        $manifest = $this->readManifest($id);
        $manifest['status'] = self::STATUS_RUNNING;
        $manifest['started_at'] = now()->toISOString();
        $manifest['updated_at'] = now()->toISOString();
        $this->writeManifest($manifest);

        $tempDir = storage_path('app/backup-temp/'.$id);
        if (! is_dir($tempDir) && ! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            throw new RuntimeException('No se pudo crear el directorio temporal del respaldo.');
        }

        try {
            $selection = is_array($manifest['selection'] ?? null) ? $manifest['selection'] : [];
            $catalog = $this->sourceCatalog();
            $full = (bool) ($selection['full'] ?? false);
            $tables = $this->normalizeSelection($selection['sql_tables'] ?? [], $catalog['sql_tables'], $full, true);
            $collections = $this->normalizeSelection($selection['mongo_collections'] ?? [], $catalog['mongo_collections'], $full);
            $components = [];

            if ($tables !== []) {
                $sqlFile = $tempDir.'/database.sql';
                $this->runSqlDump($sqlFile, $tables);
                $remote = $this->remotePath($id, 'database.sql');
                $this->uploadFile($sqlFile, $remote);
                $components[] = [
                    'type' => 'sql',
                    'path' => $remote,
                    'tables' => $tables,
                    'records' => $this->countSqlRecords($tables),
                    'bytes' => filesize($sqlFile) ?: 0,
                ];
            }

            foreach ($collections as $collection) {
                $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $collection) ?: 'collection';
                $mongoFile = $tempDir.'/mongo-'.$safeName.'.archive.gz';
                $this->runMongoDump($mongoFile, $collection);
                $remote = $this->remotePath($id, 'mongo-'.$safeName.'.archive.gz');
                $this->uploadFile($mongoFile, $remote);
                $components[] = [
                    'type' => 'mongo',
                    'path' => $remote,
                    'collection' => $collection,
                    'records' => $this->countMongoRecords($collection),
                    'bytes' => filesize($mongoFile) ?: 0,
                ];
            }

            $manifest['status'] = self::STATUS_SUCCEEDED;
            $manifest['components'] = $components;
            $manifest['total_bytes'] = array_sum(array_map(fn (array $item): int => $this->componentInt($item, 'bytes'), $components));
            $manifest['total_records'] = array_sum(array_map(fn (array $item): int => $this->componentInt($item, 'records'), $components));
            $manifest['completed_at'] = now()->toISOString();
            $storage = is_array($manifest['storage'] ?? null) ? $manifest['storage'] : [];
            $storage['components'] = array_map(
                fn (array $item): string => $this->componentString($item, 'path'),
                $components
            );
            $manifest['storage'] = $storage;
            $manifest['updated_at'] = now()->toISOString();
            $this->writeManifest($manifest);
        } catch (\Throwable $exception) {
            $manifest['status'] = self::STATUS_FAILED;
            $manifest['error'] = mb_substr($exception->getMessage(), 0, 1000);
            $manifest['updated_at'] = now()->toISOString();
            $this->writeManifest($manifest);
            throw $exception;
        } finally {
            $this->removeDirectory($tempDir);
        }
    }

    public function runRestore(string $id): void
    {
        $lock = Cache::lock('database-backup:restore:'.$id, $this->configInt('database_backups.process_timeout', 3600));
        if (! $lock->get()) {
            throw new RuntimeException('Ya existe una restauración en curso para este respaldo.');
        }

        try {
            $this->runRestoreInternal($id);
        } finally {
            $lock->release();
        }
    }

    private function runRestoreInternal(string $id): void
    {
        $manifest = $this->readManifest($id);
        $manifest['status'] = self::STATUS_RESTORING;
        $manifest['updated_at'] = now()->toISOString();
        $this->writeManifest($manifest);
        $tempDir = storage_path('app/backup-temp/restore-'.$id);

        if (! is_dir($tempDir) && ! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            throw new RuntimeException('No se pudo crear el directorio temporal de restauración.');
        }

        try {
            $components = is_array($manifest['components'] ?? null) ? $manifest['components'] : [];
            foreach ($components as $component) {
                if (! is_array($component) || ! is_string($component['path'] ?? null)) {
                    continue;
                }
                $local = $tempDir.'/'.basename($component['path']);
                $source = Storage::disk($this->diskName())->readStream($component['path']);
                if (! is_resource($source)) {
                    throw new RuntimeException('No se pudo leer el componente del respaldo desde MinIO.');
                }
                $stream = fopen($local, 'wb');
                if ($stream === false) {
                    fclose($source);
                    throw new RuntimeException('No se pudo preparar el archivo de restauración.');
                }
                stream_copy_to_stream($source, $stream);
                fclose($source);
                fclose($stream);

                if (($component['type'] ?? null) === 'sql') {
                    $this->restoreSql($local);
                } elseif (($component['type'] ?? null) === 'mongo') {
                    $collection = is_string($component['collection'] ?? null) ? $component['collection'] : '';
                    $this->restoreMongo($local, $collection);
                }
            }

            $manifest['status'] = self::STATUS_RESTORED;
            $manifest['error'] = null;
            $manifest['updated_at'] = now()->toISOString();
            $manifest['restored_at'] = now()->toISOString();
            $this->writeManifest($manifest);
        } catch (\Throwable $exception) {
            $manifest['status'] = self::STATUS_FAILED;
            $manifest['error'] = 'Restauración fallida: '.mb_substr($exception->getMessage(), 0, 900);
            $manifest['updated_at'] = now()->toISOString();
            $this->writeManifest($manifest);
            throw $exception;
        } finally {
            $this->removeDirectory($tempDir);
        }
    }

    /** @return array<string, mixed> */
    public function readManifest(string $id): array
    {
        if (! preg_match('/\A[a-f0-9-]{36}\z/i', $id)) {
            throw new RuntimeException('Identificador de respaldo inválido.');
        }
        $path = $this->manifestPath($id);
        $contents = Storage::disk($this->diskName())->get($path);
        if (! is_string($contents)) {
            throw new RuntimeException('Manifiesto de respaldo vacío.');
        }
        $payload = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($payload) || ($payload['id'] ?? null) !== $id) {
            throw new RuntimeException('Manifiesto de respaldo inválido.');
        }

        return $payload;
    }

    public function deleteBackup(string $id): void
    {
        $this->readManifest($id);
        $disk = Storage::disk($this->diskName());
        $prefix = trim($this->remotePath($id, ''), '/');
        $paths = $disk->allFiles($prefix);

        if ($paths !== []) {
            $disk->delete($paths);
        }

        // El manifest.json forma parte del mismo conjunto de objetos eliminado.
    }

    /** @param array<string, mixed> $manifest */
    public function updateManifest(array $manifest): void
    {
        if (! isset($manifest['id']) || ! is_string($manifest['id'])) {
            throw new RuntimeException('No se puede actualizar un manifiesto sin identificador.');
        }

        $this->writeManifest($manifest);
    }

    private function ensurePrefix(): void
    {
        Storage::disk($this->diskName())->put($this->prefix().'/.keep', 'Database backups are private and managed by Laravel.');
    }

    /** @param array<string, mixed> $manifest */
    private function writeManifest(array $manifest): void
    {
        $id = $manifest['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('No se puede escribir un manifiesto sin identificador.');
        }

        Storage::disk($this->diskName())->put(
            $this->manifestPath($id),
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
    }

    private function manifestPath(string $id): string
    {
        return $this->prefix().'/'.$id.'/manifest.json';
    }

    private function remotePath(string $id, string $filename): string
    {
        return $this->prefix().'/'.$id.'/'.$filename;
    }

    private function uploadFile(string $local, string $remote): void
    {
        $stream = fopen($local, 'rb');
        if ($stream === false || ! Storage::disk($this->diskName())->put($remote, $stream)) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            throw new RuntimeException('No se pudo subir el componente del respaldo a MinIO.');
        }
        fclose($stream);
    }

    /**
     * @param list<string> $allowed
     * @return list<string>
     */
    private function normalizeSelection(mixed $selected, array $allowed, bool $full, bool $sql = false): array
    {
        if ($full) {
            return $allowed;
        }
        $selected = is_array($selected) ? $selected : [];
        $selected = array_values(array_filter(array_map(
            fn (mixed $value): string => is_string($value) ? ($sql ? $this->normalizeSqlTableName($value) : $value) : '',
            $selected
        ), static fn (string $value): bool => $value !== ''));

        $normalized = [];
        foreach ($selected as $value) {
            if (in_array($value, $allowed, true)) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }

    private function normalizeSqlTableName(string $table): string
    {
        $table = trim($table, "` \t\n\r\0\x0B");
        $database = (string) DB::connection()->getDatabaseName();
        $qualifiedPrefix = $database !== '' ? $database.'.' : '';

        if ($qualifiedPrefix !== '' && str_starts_with($table, $qualifiedPrefix)) {
            $table = substr($table, strlen($qualifiedPrefix));
        }

        return trim($table, "` \t\n\r\0\x0B");
    }

    /** @param list<string> $tables */
    private function runSqlDump(string $output, array $tables): void
    {
        $connection = $this->configString('database.default', 'mysql');
        $database = $this->configString("database.connections.$connection.database");
        $host = $this->configString("database.connections.$connection.host", '127.0.0.1');
        $port = $this->configString("database.connections.$connection.port", '3306');
        $username = $this->configString("database.connections.$connection.username", 'root');
        $password = config("database.connections.$connection.password", '');
        if (! in_array($connection, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('El respaldo SQL interactivo requiere una conexión MySQL/MariaDB.');
        }
        $command = [$this->configString('database_backups.mysql_dump_binary', 'mysqldump'), '--single-transaction', '--quick', '--routines', '--triggers', '--host='.$host, '--port='.$port, '--user='.$username, $database, ...$tables];
        $process = new Process($command, null, ['MYSQL_PWD' => is_scalar($password) ? (string) $password : '']);
        $process->setTimeout($this->configInt('database_backups.process_timeout', 3600));
        $stream = fopen($output, 'wb');
        if ($stream === false) {
            throw new RuntimeException('No se pudo preparar el archivo SQL temporal.');
        }
        $process->run(static function (string $type, string $buffer) use ($stream): void {
            if ($type === Process::OUT) {
                fwrite($stream, $buffer);
            }
        });
        fclose($stream);
        if (! $process->isSuccessful()) {
            throw new RuntimeException('El dump SQL falló: '.trim($process->getErrorOutput()));
        }
    }

    private function runMongoDump(string $output, string $collection): void
    {
        $db = $this->configString('database.connections.mongodb.database', 'framedev_logs');
        $host = $this->configString('database.connections.mongodb.host', '127.0.0.1');
        $port = $this->configString('database.connections.mongodb.port', '27017');
        $command = [$this->configString('database_backups.mongodb_dump_binary', 'mongodump'), '--host', $host, '--port', $port, '--db', $db, '--collection', $collection, '--archive='.$output, '--gzip'];
        $process = new Process($command);
        $process->setTimeout($this->configInt('database_backups.process_timeout', 3600));
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('El dump MongoDB falló: '.trim($process->getErrorOutput()));
        }
    }

    /** @param list<string> $tables */
    private function countSqlRecords(array $tables): int
    {
        return array_sum(array_map(static function (string $table): int {
            try {
                return (int) DB::table($table)->count();
            } catch (\Throwable) {
                return 0;
            }
        }, $tables));
    }

    private function countMongoRecords(string $collection): int
    {
        try {
            return (int) DB::connection('mongodb')->table($collection)->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    private function restoreSql(string $file): void
    {
        $connection = $this->configString('database.default', 'mysql');
        $database = $this->configString("database.connections.$connection.database");
        $host = $this->configString("database.connections.$connection.host", '127.0.0.1');
        $port = $this->configString("database.connections.$connection.port", '3306');
        $username = $this->configString("database.connections.$connection.username", 'root');
        $password = config("database.connections.$connection.password", '');
        $process = new Process([$this->configString('database_backups.mysql_binary', 'mysql'), '--host='.$host, '--port='.$port, '--user='.$username, $database], null, ['MYSQL_PWD' => is_scalar($password) ? (string) $password : '']);
        $stream = fopen($file, 'rb');
        if ($stream === false) {
            throw new RuntimeException('No se pudo leer el dump SQL.');
        }
        $process->setInput($stream);
        $process->setTimeout($this->configInt('database_backups.process_timeout', 3600));
        $process->run();
        fclose($stream);
        if (! $process->isSuccessful()) {
            throw new RuntimeException('La restauración SQL falló: '.trim($process->getErrorOutput()));
        }
    }

    private function restoreMongo(string $file, string $collection): void
    {
        $db = $this->configString('database.connections.mongodb.database', 'framedev_logs');
        $host = $this->configString('database.connections.mongodb.host', '127.0.0.1');
        $port = $this->configString('database.connections.mongodb.port', '27017');
        $process = new Process([$this->configString('database_backups.mongodb_restore_binary', 'mongorestore'), '--host', $host, '--port', $port, '--db', $db, '--collection', $collection, '--archive='.$file, '--gzip', '--drop']);
        $process->setTimeout($this->configInt('database_backups.process_timeout', 3600));
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('La restauración MongoDB falló: '.trim($process->getErrorOutput()));
        }
    }

    private function configString(string $key, string $default = ''): string
    {
        $value = config($key);

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function configInt(string $key, int $default = 0): int
    {
        $value = config($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    /** @param array<string, mixed> $component */
    private function componentInt(array $component, string $key): int
    {
        $value = $component[$key] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param array<string, mixed> $component */
    private function componentString(array $component, string $key): string
    {
        $value = $component[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory.'/'.$entry;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
