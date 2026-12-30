<?php

declare(strict_types=1);

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;

class AuditMongoIndexManager
{
    /**
     * Definición canónica de índices para la colección de auditoría en MongoDB.
     *
     * @return array<string, array{keys: array<string, int>, options: array<string, mixed>}>
     */
    public function indexDefinitions(): array
    {
        return [
            'idx_audit_correlation_id' => [
                'keys' => ['correlation_id' => 1],
                'options' => ['sparse' => true],
            ],
            'idx_audit_accion_permiso_created_at' => [
                'keys' => ['accion.permiso' => 1, 'created_at' => -1],
                'options' => [],
            ],
            'idx_audit_accion_modulo_created_at' => [
                'keys' => ['accion.modulo' => 1, 'created_at' => -1],
                'options' => [],
            ],
            'idx_audit_retencion_hasta_legal_hold' => [
                'keys' => ['retencion_hasta' => 1, 'legal_hold' => 1],
                'options' => ['sparse' => true],
            ],
            'idx_audit_created_at_desc' => [
                'keys' => ['created_at' => -1],
                'options' => [],
            ],
            'idx_audit_actor_usuario_created_at' => [
                'keys' => ['actor.usuario_id' => 1, 'created_at' => -1],
                'options' => ['sparse' => true],
            ],
            'idx_audit_legacy_usuario_created_at' => [
                'keys' => ['usuario_id' => 1, 'created_at' => -1],
                'options' => ['sparse' => true],
            ],
        ];
    }

    /**
     * Crea o asegura de forma idempotente todos los índices administrados en MongoDB.
     *
     * @return list<string> Nombres de índices creados/asegurados.
     */
    public function ensureIndexes(?Collection $collection = null): array
    {
        $targetCollection = $collection ?? $this->resolveCollection();
        $created = [];

        foreach ($this->indexDefinitions() as $indexName => $definition) {
            $options = array_merge($definition['options'], ['name' => $indexName]);
            $targetCollection->createIndex($definition['keys'], $options);
            $created[] = $indexName;
        }

        return $created;
    }

    /**
     * Elimina únicamente los índices administrados por este servicio si existen.
     *
     * @return list<string> Nombres de índices eliminados.
     */
    public function dropManagedIndexes(?Collection $collection = null): array
    {
        $targetCollection = $collection ?? $this->resolveCollection();
        $existingNames = $this->existingIndexNames($targetCollection);
        $dropped = [];

        foreach (array_keys($this->indexDefinitions()) as $indexName) {
            if (in_array($indexName, $existingNames, true)) {
                $targetCollection->dropIndex($indexName);
                $dropped[] = $indexName;
            }
        }

        return $dropped;
    }

    /**
     * Lista los nombres de todos los índices actualmente presentes en la colección.
     *
     * @return list<string>
     */
    public function existingIndexNames(?Collection $collection = null): array
    {
        $targetCollection = $collection ?? $this->resolveCollection();
        $names = [];

        foreach ($targetCollection->listIndexes() as $indexInfo) {
            $names[] = $indexInfo->getName();
        }

        return $names;
    }

    /**
     * Nombre configurado de la colección de auditoría en MongoDB.
     */
    public function collectionName(): string
    {
        $raw = config('audit.mongodb.collection', 'audit_logs');

        return is_string($raw) && $raw !== '' ? $raw : 'audit_logs';
    }

    /**
     * Nombre configurado de la conexión MongoDB.
     */
    public function connectionName(): string
    {
        $raw = config('audit.mongodb.connection', 'mongodb');

        return is_string($raw) && $raw !== '' ? $raw : 'mongodb';
    }

    private function resolveCollection(): Collection
    {
        $connection = DB::connection($this->connectionName());

        if (! $connection instanceof Connection) {
            throw new \RuntimeException(
                sprintf('La conexión "%s" no es una conexión válida de MongoDB.', $this->connectionName()),
            );
        }

        return $connection->getDatabase()->selectCollection($this->collectionName());
    }
}
