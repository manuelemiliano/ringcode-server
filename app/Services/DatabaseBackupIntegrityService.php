<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use MongoDB\Laravel\Connection as MongoConnection;
use RuntimeException;
use Symfony\Component\Process\Process;

class DatabaseBackupIntegrityService
{
    public const STATUS_PASSED = 'passed';
    public const STATUS_WARNING = 'warning';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        private readonly DatabaseBackupService $backups,
    ) {}

    /**
     * Analiza las dependencias referenciales del respaldo contra el esquema destino.
     *
     * @return array<string, mixed>
     */
    public function validate(string $backupId): array
    {
        $manifest = $this->backups->readManifest($backupId);
        $selection = is_array($manifest['selection'] ?? null)
            ? $manifest['selection']
            : [];

        $isFull = (bool) ($selection['full'] ?? false);
        $selectedTables = $this->selectedSqlTables($manifest);
        $dependencies = $isFull
            ? []
            : $this->findSqlDependencies($selectedTables);
        $dependencies = array_merge($dependencies, $this->findMongoDependencies($manifest));
        $deepCheck = $this->runTemporarySqlImport($manifest);
        if (($deepCheck['status'] ?? null) === self::STATUS_FAILED) {
            $dependencies[] = [
                'type' => 'temporary_sql_import',
                'severity' => 'critical',
                'message' => is_string($deepCheck['message'] ?? null)
                    ? $deepCheck['message']
                    : 'La validación profunda falló.',
            ];
        }

        $criticalCount = count(array_filter(
            $dependencies,
            static fn (array $dependency): bool => ($dependency['severity'] ?? null) === 'critical'
        ));
        $warningCount = count(array_filter(
            $dependencies,
            static fn (array $dependency): bool => ($dependency['severity'] ?? null) === 'warning'
        ));

        $status = $criticalCount > 0
            ? self::STATUS_BLOCKED
            : ($warningCount > 0 ? self::STATUS_WARNING : self::STATUS_PASSED);

        $result = [
            'status' => $status,
            'can_restore' => $status !== self::STATUS_BLOCKED,
            'requires_confirmation' => $status === self::STATUS_WARNING,
            'checked_at' => now()->toISOString(),
            'database' => (string) DB::connection()->getDatabaseName(),
            'is_full_backup' => $isFull,
            'selected_sql_tables' => $selectedTables,
            'scope' => [
                'sql_foreign_keys' => true,
                'sql_temporary_import' => $deepCheck['status'] !== 'skipped',
                'mongodb_logical_references' => config('database_backups.integrity.mongodb_relations', []) !== [],
            ],
            'dependencies' => $dependencies,
            'deep_check' => $deepCheck,
            'summary' => [
                'critical' => $criticalCount,
                'warnings' => $warningCount,
                'checked' => count($dependencies),
            ],
            'recommendations' => $this->buildRecommendations($dependencies),
            'notes' => [
                ...($deepCheck['status'] === 'skipped'
                    ? ['La importación temporal SQL está desactivada; activa DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE para habilitarla.']
                    : []),
                ...(config('database_backups.integrity.mongodb_relations', []) === []
                    ? ['Las referencias lógicas entre colecciones MongoDB requieren declararse en config/database_backups.php.']
                    : []),
            ],
        ];

        $manifest['integrity_check'] = $result;
        $manifest['updated_at'] = now()->toISOString();
        $this->backups->updateManifest($manifest);

        return $result;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return list<string>
     */
    private function selectedSqlTables(array $manifest): array
    {
        $tables = [];

        foreach ((array) ($manifest['components'] ?? []) as $component) {
            if (! is_array($component) || ($component['type'] ?? null) !== 'sql') {
                continue;
            }

            foreach ((array) ($component['tables'] ?? []) as $table) {
                if (is_string($table) && $table !== '') {
                    $tables[] = $this->normalizeTableName($table);
                }
            }
        }

        if ($tables === []) {
            $selection = is_array($manifest['selection'] ?? null)
                ? $manifest['selection']
                : [];

            foreach ((array) ($selection['sql_tables'] ?? []) as $table) {
                if (is_string($table) && $table !== '') {
                    $tables[] = $this->normalizeTableName($table);
                }
            }
        }

        $tables = array_values(array_unique(array_filter($tables)));
        sort($tables);

        return $tables;
    }

    /**
     * @param list<string> $selectedTables
     * @return list<array<string, mixed>>
     */
    private function findSqlDependencies(array $selectedTables): array
    {
        if ($selectedTables === []) {
            return [];
        }

        $database = (string) DB::connection()->getDatabaseName();
        if ($database === '') {
            throw new RuntimeException('No se pudo identificar la base de datos SQL destino.');
        }

        $placeholders = implode(',', array_fill(0, count($selectedTables), '?'));
        $rows = DB::select(
            <<<SQL
            SELECT
                TABLE_NAME AS child_table,
                COLUMN_NAME AS child_column,
                REFERENCED_TABLE_NAME AS parent_table,
                REFERENCED_COLUMN_NAME AS parent_column
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ?
              AND REFERENCED_TABLE_NAME IS NOT NULL
              AND TABLE_NAME IN ($placeholders)
            ORDER BY TABLE_NAME, REFERENCED_TABLE_NAME, COLUMN_NAME
            SQL,
            [$database, ...$selectedTables]
        );

        $selectedLookup = array_fill_keys($selectedTables, true);
        $dependencies = [];

        foreach ($rows as $row) {
            $childTable = $this->normalizeTableName((string) $row->child_table);
            $parentTable = $this->normalizeTableName((string) $row->parent_table);
            $parentIncluded = isset($selectedLookup[$parentTable]);
            $parentExists = $this->tableExists($parentTable);

            $dependencies[] = [
                'type' => 'sql_foreign_key',
                'child_table' => $childTable,
                'child_column' => (string) $row->child_column,
                'parent_table' => $parentTable,
                'parent_column' => (string) $row->parent_column,
                'included' => $parentIncluded,
                'exists_in_destination' => $parentExists,
                'severity' => $parentIncluded
                    ? 'info'
                    : ($parentExists ? 'warning' : 'critical'),
            ];
        }

        return $dependencies;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return list<array<string, mixed>>
     */
    private function findMongoDependencies(array $manifest): array
    {
        $relations = config('database_backups.integrity.mongodb_relations', []);
        if (! is_array($relations) || $relations === []) {
            return [];
        }

        $selection = is_array($manifest['selection'] ?? null) ? $manifest['selection'] : [];
        $selected = [];
        foreach ((array) ($selection['mongo_collections'] ?? []) as $collection) {
            if (is_string($collection) && $collection !== '') {
                $selected[$collection] = true;
            }
        }
        foreach ((array) ($manifest['components'] ?? []) as $component) {
            if (! is_array($component) || ($component['type'] ?? null) !== 'mongo') {
                continue;
            }
            if (is_string($component['collection'] ?? null) && $component['collection'] !== '') {
                $selected[$component['collection']] = true;
            }
        }

        if ((bool) ($selection['full'] ?? false)) {
            return [];
        }

        $available = [];
        try {
            $connection = DB::connection('mongodb');
            if (! $connection instanceof MongoConnection) {
                throw new RuntimeException('La conexión mongodb no utiliza el driver MongoDB esperado.');
            }

            foreach ($connection->getDatabase()->listCollections() as $collection) {
                $available[$collection->getName()] = true;
            }
        } catch (\Throwable) {
            return [[
                'type' => 'mongodb_relation_catalog',
                'severity' => 'warning',
                'message' => 'No fue posible consultar las colecciones MongoDB para validar referencias lógicas.',
            ]];
        }

        $dependencies = [];
        foreach ($relations as $relation) {
            if (! is_array($relation)) {
                continue;
            }

            $from = $relation['from_collection'] ?? null;
            $to = $relation['to_collection'] ?? null;
            if (! is_string($from) || ! is_string($to) || ! isset($selected[$from])) {
                continue;
            }

            $included = isset($selected[$to]);
            $fromField = is_string($relation['from_field'] ?? null) ? $relation['from_field'] : '';
            $toField = is_string($relation['to_field'] ?? null) ? $relation['to_field'] : '';
            $dependencies[] = [
                'type' => 'mongodb_logical_reference',
                'child_table' => $from,
                'child_column' => $fromField,
                'parent_table' => $to,
                'parent_column' => $toField,
                'included' => $included,
                'exists_in_destination' => isset($available[$to]),
                'severity' => $included
                    ? 'info'
                    : (isset($available[$to]) ? 'warning' : 'critical'),
            ];
        }

        return $dependencies;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array<string, mixed>
     */
    private function runTemporarySqlImport(array $manifest): array
    {
        if (! (bool) config('database_backups.integrity.temporary_database.enabled', false)) {
            return ['status' => 'skipped'];
        }

        $component = collect((array) ($manifest['components'] ?? []))->first(
            static fn (mixed $item): bool => is_array($item) && ($item['type'] ?? null) === 'sql'
        );
        if (! is_array($component) || ! is_string($component['path'] ?? null)) {
            return ['status' => 'skipped', 'message' => 'El respaldo no contiene un componente SQL.'];
        }

        $backupId = is_string($manifest['id'] ?? null) ? $manifest['id'] : '';
        $temporaryDatabase = $this->temporaryDatabaseName($backupId);
        $tempDir = storage_path('app/backup-temp/preflight-'.($backupId !== '' ? $backupId : 'unknown'));
        $localDump = $tempDir.'/database.sql';
        $created = false;
        $input = null;

        if (! is_dir($tempDir) && ! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            return ['status' => self::STATUS_FAILED, 'message' => 'No se pudo preparar el directorio temporal del preflight.'];
        }

        try {
            $source = Storage::disk($this->backups->diskName())->readStream($component['path']);
            if (! is_resource($source)) {
                throw new RuntimeException('No se pudo leer el dump SQL desde MinIO.');
            }
            $target = fopen($localDump, 'wb');
            if ($target === false) {
                fclose($source);
                throw new RuntimeException('No se pudo crear el dump temporal.');
            }
            stream_copy_to_stream($source, $target);
            fclose($source);
            fclose($target);

            $this->runMysql(['-e', 'CREATE DATABASE `'.$this->escapeIdentifier($temporaryDatabase).'`']);
            $created = true;
            $input = fopen($localDump, 'rb');
            if ($input === false) {
                throw new RuntimeException('No se pudo abrir el dump para la importación temporal.');
            }
            $this->runMysql([$temporaryDatabase], $input);
            fclose($input);
            $input = null;

            return [
                'status' => self::STATUS_PASSED,
                'type' => 'temporary_sql_import',
                'database' => $temporaryDatabase,
                'message' => 'El dump SQL se importó correctamente en una base temporal.',
            ];
        } catch (\Throwable $exception) {
            return [
                'status' => self::STATUS_FAILED,
                'type' => 'temporary_sql_import',
                'message' => mb_substr($exception->getMessage(), 0, 900),
            ];
        } finally {
            try {
                if ($input !== null && is_resource($input)) {
                    fclose($input);
                }
                if ($created) {
                    $this->runMysql(['-e', 'DROP DATABASE IF EXISTS `'.$this->escapeIdentifier($temporaryDatabase).'`']);
                }
            } catch (\Throwable) {
                // El error original del preflight es más útil para el usuario.
            }
            $this->removeDirectory($tempDir);
        }
    }

    private function temporaryDatabaseName(string $backupId): string
    {
        $prefixValue = config('database_backups.integrity.temporary_database.prefix', 'backup_preflight_');
        $prefix = is_string($prefixValue) ? $prefixValue : 'backup_preflight_';
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'backup_preflight_';
        $suffix = preg_replace('/[^A-Za-z0-9]/', '', $backupId) ?: bin2hex(random_bytes(6));

        return substr($prefix.$suffix, 0, 60);
    }

    private function escapeIdentifier(string $identifier): string
    {
        return str_replace('`', '``', $identifier);
    }

    /** @param list<string> $arguments */
    private function runMysql(array $arguments, mixed $input = null): void
    {
        $connection = $this->configString('database.default', 'mysql');
        $host = $this->configString("database.connections.$connection.host", '127.0.0.1');
        $port = $this->configString("database.connections.$connection.port", '3306');
        $username = $this->configString("database.connections.$connection.username", 'root');
        $password = config("database.connections.$connection.password", '');
        $process = new Process([
            $this->configString('database_backups.mysql_binary', 'mysql'),
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            ...$arguments,
        ], null, ['MYSQL_PWD' => is_scalar($password) ? (string) $password : '']);
        if ($input !== null && ! is_string($input) && ! is_resource($input) && ! $input instanceof \Traversable) {
            throw new RuntimeException('La entrada de la importación SQL tiene un tipo inválido.');
        }
        $process->setInput($input);
        $process->setTimeout($this->configInt('database_backups.process_timeout', 3600));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('La importación SQL temporal falló: '.trim($process->getErrorOutput()));
        }
    }

    private function tableExists(string $table): bool
    {
        return DB::connection()->table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->exists();
    }

    private function normalizeTableName(string $table): string
    {
        return trim($table, "` \t\n\r\0\x0B");
    }

    /**
     * @param list<array<string, mixed>> $dependencies
     * @return list<string>
     */
    private function buildRecommendations(array $dependencies): array
    {
        $recommendations = [];

        foreach ($dependencies as $dependency) {
            if (is_string($dependency['message'] ?? null) && $dependency['message'] !== '') {
                $recommendations[] = $dependency['message'];
                continue;
            }

            if (($dependency['severity'] ?? null) === 'critical') {
                $parentTable = is_string($dependency['parent_table'] ?? null) ? $dependency['parent_table'] : 'la tabla referenciada';
                $childTable = is_string($dependency['child_table'] ?? null) ? $dependency['child_table'] : 'la tabla dependiente';
                $recommendations[] = sprintf(
                    'Incluye la tabla %s antes de restaurar %s; no existe en el respaldo ni en la base destino.',
                    $parentTable,
                    $childTable
                );
            } elseif (($dependency['severity'] ?? null) === 'warning') {
                $parentTable = is_string($dependency['parent_table'] ?? null) ? $dependency['parent_table'] : 'la tabla referenciada';
                $childTable = is_string($dependency['child_table'] ?? null) ? $dependency['child_table'] : 'la tabla dependiente';
                $recommendations[] = sprintf(
                    'Verifica que la tabla destino %s tenga los datos compatibles con %s.',
                    $parentTable,
                    $childTable
                );
            }
        }

        return array_values(array_unique($recommendations));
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
