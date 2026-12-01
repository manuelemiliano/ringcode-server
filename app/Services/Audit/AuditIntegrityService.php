<?php

declare(strict_types=1);

namespace App\Services\Audit;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;

/**
 * Servicio de integridad criptográfica encadenada (HMAC-SHA256) para documentos de auditoría.
 *
 * Cada registro enlaza su firma con el `hash` del registro inmediatamente anterior (`prev_hash`),
 * permitiendo detectar alteraciones, inserciones fraudulentas o borrados no autorizados.
 */
class AuditIntegrityService
{
    public const GENESIS_HASH = 'GENESIS';

    public const ALGORITHM = 'HMAC-SHA256';

    private const LAST_HASH_CACHE_KEY = 'audit_integrity_last_hash';

    private const CHAIN_LOCK_KEY = 'audit_integrity_chain_lock';

    /**
     * Campos excluidos del cálculo canónico porque son generados por MongoDB o forman parte de la firma.
     *
     * @var list<string>
     */
    private const EXCLUDED_CANONICAL_KEYS = [
        '_id',
        'id',
        'integridad',
        'updated_at',
    ];

    /**
     * Indica si el firmado HMAC está habilitado por configuración.
     */
    public function isEnabled(): bool
    {
        return (bool) config('audit.integrity.enabled', true);
    }

    /**
     * Calcula el hash HMAC-SHA256 determinista para un documento dado un `prev_hash`.
     *
     * @param array<string, mixed> $document
     */
    public function computeHash(array $document, string $prevHash): string
    {
        $canonical = $this->canonicalize($document);
        $encoded = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $prevHash . '|' . $encoded, $this->resolveHmacKey());
    }

    /**
     * Adjunta el bloque `integridad` (`prev_hash`, `hash`, `algoritmo`) a un documento.
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function signDocument(array $document, ?string $prevHash = null): array
    {
        $resolvedPrevHash = ($prevHash !== null && $prevHash !== '')
            ? $prevHash
            : self::GENESIS_HASH;

        $hash = $this->computeHash($document, $resolvedPrevHash);

        $document['integridad'] = [
            'prev_hash' => $resolvedPrevHash,
            'hash' => $hash,
            'algoritmo' => self::ALGORITHM,
        ];

        return $document;
    }

    /**
     * Firma y persiste un documento de forma secuencial bajo lock distribuido para evitar
     * bifurcaciones de cadena cuando múltiples workers de Horizon procesan en paralelo.
     *
     * @param array<string, mixed> $document
     * @param \Closure(array<string, mixed>): void $persistCallback
     * @return array<string, mixed> Documento firmado efectivamente
     */
    public function signAndPersist(array $document, \Closure $persistCallback): array
    {
        if (! $this->isEnabled()) {
            $persistCallback($document);

            return $document;
        }

        $lockSeconds = max(1, $this->intConfig('audit.integrity.lock_seconds', 5));
        $waitSeconds = max(1, $this->intConfig('audit.integrity.lock_wait_seconds', 3));

        $execute = function () use ($document, $persistCallback): array {
            $prevHash = $this->resolveLastHash();
            $signed = $this->signDocument($document, $prevHash);

            $persistCallback($signed);

            /** @var array<string, mixed> $integridad */
            $integridad = $signed['integridad'];
            $newHash = is_string($integridad['hash'] ?? null) ? $integridad['hash'] : null;
            if ($newHash !== null) {
                $this->rememberLastHash($newHash);
            }

            return $signed;
        };

        try {
            /** @var array<string, mixed> $result */
            $result = Cache::lock(self::CHAIN_LOCK_KEY, $lockSeconds)->block($waitSeconds, $execute);

            return $result;
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // Si el lock expira bajo alta contención, firmamos sin perder el evento
            return $execute();
        }
    }

    /**
     * Verifica la firma HMAC de un documento individual.
     *
     * @param array<string, mixed> $document
     */
    public function verifyDocument(array $document): bool
    {
        $integridad = $document['integridad'] ?? null;
        if (! is_array($integridad)) {
            return false;
        }

        $prevHash = $integridad['prev_hash'] ?? null;
        $storedHash = $integridad['hash'] ?? null;
        if (! is_string($prevHash) || $prevHash === '' || ! is_string($storedHash) || $storedHash === '') {
            return false;
        }

        $expectedHash = $this->computeHash($document, $prevHash);

        return hash_equals($expectedHash, $storedHash);
    }

    /**
     * Verifica una secuencia cronológica de documentos comprobando tanto la firma HMAC
     * individual como el enlace continuo `prev_hash -> hash anterior`.
     *
     * @param iterable<int, array<string, mixed>> $documents
     * @return array{
     *     valid: bool,
     *     checked: int,
     *     signed_count: int,
     *     unsigned_count: int,
     *     invalid_hashes: list<string>,
     *     broken_links: list<string>
     * }
     */
    public function verifyChain(iterable $documents): array
    {
        $checked = 0;
        $signedCount = 0;
        $unsignedCount = 0;
        $invalidHashes = [];
        $brokenLinks = [];
        $expectedPrevHash = null;

        foreach ($documents as $doc) {
            $checked++;
            $docId = $this->extractDocumentIdentifier($doc, $checked);

            $integridad = $doc['integridad'] ?? null;
            if (! is_array($integridad)) {
                $unsignedCount++;

                continue;
            }

            $signedCount++;
            $prevHash = is_string($integridad['prev_hash'] ?? null) ? $integridad['prev_hash'] : '';
            $storedHash = is_string($integridad['hash'] ?? null) ? $integridad['hash'] : '';

            if (! $this->verifyDocument($doc)) {
                $invalidHashes[] = $docId;
            }

            if ($expectedPrevHash !== null && ! hash_equals($expectedPrevHash, $prevHash)) {
                $brokenLinks[] = $docId;
            }

            if ($storedHash !== '') {
                $expectedPrevHash = $storedHash;
            }
        }

        return [
            'valid' => $invalidHashes === [] && $brokenLinks === [],
            'checked' => $checked,
            'signed_count' => $signedCount,
            'unsigned_count' => $unsignedCount,
            'invalid_hashes' => $invalidHashes,
            'broken_links' => $brokenLinks,
        ];
    }

    /**
     * Obtiene el último hash conocido desde Redis (o desde MongoDB si la caché está fría).
     */
    public function resolveLastHash(?Collection $collection = null): string
    {
        $cached = Cache::get(self::LAST_HASH_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $fromDb = $this->fetchLastHashFromMongo($collection);
        if ($fromDb !== null) {
            $this->rememberLastHash($fromDb);

            return $fromDb;
        }

        return self::GENESIS_HASH;
    }

    /**
     * Almacena en caché el último hash confirmado para evitar lecturas en cada inserción.
     */
    public function rememberLastHash(string $hash): void
    {
        Cache::forever(self::LAST_HASH_CACHE_KEY, $hash);
    }

    /**
     * Limpia el hash en caché (útil tras replay o pruebas).
     */
    public function forgetCachedLastHash(): void
    {
        Cache::forget(self::LAST_HASH_CACHE_KEY);
    }

    /**
     * Verifica la cadena directamente en MongoDB (en orden ascendente de creación).
     *
     * @return array{
     *     valid: bool,
     *     checked: int,
     *     signed_count: int,
     *     unsigned_count: int,
     *     invalid_hashes: list<string>,
     *     broken_links: list<string>
     * }
     */
    public function verifyMongoCollection(int $limit = 1000, ?Collection $collection = null): array
    {
        $target = $collection ?? $this->resolveCollection();
        $options = [
            'sort' => ['created_at' => 1, '_id' => 1],
        ];
        if ($limit > 0) {
            $options['limit'] = $limit;
        }

        $cursor = $target->find([], $options);
        $documents = [];

        foreach ($cursor as $rawDoc) {
            $documents[] = $this->normalizeMongoDocument($rawDoc);
        }

        return $this->verifyChain($documents);
    }

    /**
     * Genera representación canónica recursiva con claves ordenadas y fechas ISO-8601 UTC.
     *
     * @param array<mixed, mixed> $data
     * @return array<mixed, mixed>
     */
    private function canonicalize(array $data, bool $isRoot = true): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if ($isRoot && is_string($key) && in_array($key, self::EXCLUDED_CANONICAL_KEYS, true)) {
                continue;
            }

            $normalized[$key] = $this->canonicalizeValue($value);
        }

        if (! array_is_list($normalized)) {
            ksort($normalized);
        }

        return $normalized;
    }

    private function canonicalizeValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof UTCDateTime) {
            return $value->toDateTime()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        }

        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.u\Z');
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \MongoDB\Model\BSONDocument || $value instanceof \MongoDB\Model\BSONArray) {
            return $this->canonicalize($value->getArrayCopy(), false);
        }

        if (is_array($value)) {
            return $this->canonicalize($value, false);
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            $asArray = $value->toArray();

            return is_array($asArray) ? $this->canonicalize($asArray, false) : (string) json_encode($asArray);
        }

        if (is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        return null;
    }

    private function fetchLastHashFromMongo(?Collection $collection = null): ?string
    {
        try {
            $target = $collection ?? $this->resolveCollection();
            $last = $target->findOne(
                ['integridad.hash' => ['$exists' => true]],
                [
                    'sort' => ['created_at' => -1, '_id' => -1],
                    'projection' => ['integridad.hash' => 1],
                ],
            );

            if ($last === null) {
                return null;
            }

            $normalized = $this->normalizeMongoDocument($last);
            $integridad = $normalized['integridad'] ?? null;
            if (is_array($integridad) && is_string($integridad['hash'] ?? null) && $integridad['hash'] !== '') {
                return $integridad['hash'];
            }
        } catch (\Throwable) {
            // Si MongoDB no está disponible temporalmente, permitimos continuar con GENESIS para fallback
            return null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeMongoDocument(mixed $raw): array
    {
        if ($raw instanceof \MongoDB\Model\BSONDocument) {
            /** @var array<string, mixed> $copy */
            $copy = $raw->getArrayCopy();

            return $copy;
        }

        if (is_array($raw)) {
            /** @var array<string, mixed> $raw */
            return $raw;
        }

        if (is_object($raw)) {
            /** @var array<string, mixed> $cast */
            $cast = get_object_vars($raw);

            return $cast;
        }

        return [];
    }

    /**
     * @param array<string, mixed> $doc
     */
    private function extractDocumentIdentifier(array $doc, int $position): string
    {
        if (is_string($doc['event_uuid'] ?? null) && $doc['event_uuid'] !== '') {
            return $doc['event_uuid'];
        }

        $rawId = $doc['_id'] ?? null;
        if (is_scalar($rawId) || (is_object($rawId) && method_exists($rawId, '__toString'))) {
            return (string) $rawId;
        }

        return '#' . $position;
    }

    private function resolveHmacKey(): string
    {
        $configured = config('audit.integrity.hmac_key');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $appKey = config('app.key');
        $base = is_string($appKey) && $appKey !== '' ? $appKey : 'manuti-default-audit-key';

        return hash('sha256', 'manuti-audit-hmac:' . $base);
    }

    private function resolveCollection(): Collection
    {
        $connRaw = config('audit.mongodb.connection', 'mongodb');
        $connName = is_string($connRaw) && $connRaw !== '' ? $connRaw : 'mongodb';

        $colRaw = config('audit.mongodb.collection', 'audit_logs');
        $colName = is_string($colRaw) && $colRaw !== '' ? $colRaw : 'audit_logs';

        $connection = DB::connection($connName);
        if (! $connection instanceof Connection) {
            throw new \RuntimeException(sprintf('La conexión "%s" no es una conexión válida de MongoDB.', $connName));
        }

        return $connection->getDatabase()->selectCollection($colName);
    }

    private function intConfig(string $key, int $default): int
    {
        $raw = config($key, $default);

        return is_numeric($raw) ? (int) $raw : $default;
    }
}
