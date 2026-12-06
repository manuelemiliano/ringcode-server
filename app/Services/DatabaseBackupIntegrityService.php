<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseBackupIntegrityService
{
    public const STATUS_PASSED = 'passed';
    public const STATUS_WARNING = 'warning';
    public const STATUS_BLOCKED = 'blocked';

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
                'mongodb_logical_references' => false,
            ],
            'dependencies' => $dependencies,
            'summary' => [
                'critical' => $criticalCount,
                'warnings' => $warningCount,
                'checked' => count($dependencies),
            ],
            'recommendations' => $this->buildRecommendations($dependencies),
            'notes' => [
                'Las referencias lógicas entre colecciones MongoDB no se analizan en esta etapa.',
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
            if (($dependency['severity'] ?? null) === 'critical') {
                $recommendations[] = sprintf(
                    'Incluye la tabla %s antes de restaurar %s; no existe en el respaldo ni en la base destino.',
                    $dependency['parent_table'],
                    $dependency['child_table']
                );
            } elseif (($dependency['severity'] ?? null) === 'warning') {
                $recommendations[] = sprintf(
                    'Verifica que la tabla destino %s tenga los datos compatibles con %s.',
                    $dependency['parent_table'],
                    $dependency['child_table']
                );
            }
        }

        return array_values(array_unique($recommendations));
    }
}
