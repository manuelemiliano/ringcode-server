<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Respaldo cifrado en disco (AES-256 via Laravel Crypt) para eventos de auditoría
 * ante indisponibilidad temporal de MongoDB.
 */
class AuditFallbackStorage
{
    private const FILE_SUFFIX = '.audit.enc';

    private const DATETIME_MARKER = '__audit_datetime';

    public function isEnabled(): bool
    {
        return (bool) config('audit.fallback.enabled', true);
    }

    public function directory(): string
    {
        $raw = config('audit.fallback.path', storage_path('app/private/audit-fallback'));

        return is_string($raw) && trim($raw) !== '' ? rtrim(trim($raw), DIRECTORY_SEPARATOR) : storage_path('app/private/audit-fallback');
    }

    /**
     * Cifra y guarda un documento de auditoría en disco de forma atómica.
     *
     * @param array<string, mixed> $document
     * @return string Ruta absoluta del archivo cifrado generado.
     */
    public function store(array $document, ?string $reason = null): string
    {
        $dir = $this->directory();
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        $envelope = [
            'stored_at' => now()->utc()->toIso8601String(),
            'reason' => $reason,
            'document' => $this->deflateForJson($document),
        ];

        $json = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encrypted = Crypt::encryptString($json);

        $eventUuid = is_string($document['event_uuid'] ?? null) && $document['event_uuid'] !== ''
            ? preg_replace('/[^A-Za-z0-9\-]/', '', $document['event_uuid'])
            : Str::uuid()->toString();
        $safeUuid = is_string($eventUuid) && $eventUuid !== '' ? $eventUuid : Str::uuid()->toString();

        $timestamp = now()->utc()->format('YmdHisu');
        $finalPath = $dir . DIRECTORY_SEPARATOR . "{$timestamp}_{$safeUuid}" . self::FILE_SUFFIX;
        $tempPath = $finalPath . '.tmp';

        if (file_put_contents($tempPath, $encrypted, LOCK_EX) === false) {
            throw new \RuntimeException("No se pudo escribir archivo de respaldo de auditoría en {$tempPath}.");
        }

        rename($tempPath, $finalPath);

        return $finalPath;
    }

    /**
     * Lista archivos de respaldo pendientes ordenados cronológicamente (más antiguos primero).
     *
     * @return list<string>
     */
    public function listPendingFiles(): array
    {
        $dir = $this->directory();
        if (! is_dir($dir)) {
            return [];
        }

        $matches = glob($dir . DIRECTORY_SEPARATOR . '*' . self::FILE_SUFFIX);
        if ($matches === false) {
            return [];
        }

        sort($matches, SORT_STRING);

        return $matches;
    }

    /**
     * Cantidad de eventos cifrados pendientes de re-inyección a MongoDB.
     */
    public function countPending(): int
    {
        return count($this->listPendingFiles());
    }

    /**
     * Descifra y rehidrata un archivo de respaldo individual.
     *
     * @return array<string, mixed>
     */
    public function readDocument(string $filePath): array
    {
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new \RuntimeException("No se pudo leer el archivo de respaldo {$filePath}.");
        }

        $decrypted = Crypt::decryptString($raw);
        $envelope = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($envelope) || ! is_array($envelope['document'] ?? null)) {
            throw new \RuntimeException("Formato inválido en archivo de respaldo {$filePath}.");
        }

        $inflated = $this->inflateFromJson($envelope['document']);
        if (! is_array($inflated)) {
            throw new \RuntimeException("Documento corrupto en archivo de respaldo {$filePath}.");
        }

        /** @var array<string, mixed> $typed */
        $typed = $inflated;

        return $typed;
    }

    /**
     * Re-inyecta documentos pendientes hacia MongoDB eliminando el archivo únicamente tras éxito.
     *
     * @param (\Closure(array<string, mixed>): void)|null $persister Callback opcional para pruebas.
     * @return array{replayed: int, failed: int, remaining: int}
     */
    public function replayPending(int $limit = 500, ?\Closure $persister = null): array
    {
        $files = $this->listPendingFiles();
        if ($limit > 0) {
            $files = array_slice($files, 0, $limit);
        }

        $persist = $persister ?? static function (array $document): void {
            AuditLog::create($document);
        };

        $replayed = 0;
        $failed = 0;

        foreach ($files as $filePath) {
            try {
                $document = $this->readDocument($filePath);
                $persist($document);
                @unlink($filePath);
                $replayed++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        return [
            'replayed' => $replayed,
            'failed' => $failed,
            'remaining' => $this->countPending(),
        ];
    }

    /**
     * Convierte recursivamente instancias DateTimeInterface en marcadores serializables.
     *
     * @param array<mixed, mixed> $data
     * @return array<mixed, mixed>
     */
    private function deflateForJson(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $out[$key] = [
                    self::DATETIME_MARKER => \DateTimeImmutable::createFromInterface($value)
                        ->setTimezone(new \DateTimeZone('UTC'))
                        ->format('Y-m-d\TH:i:s.u\Z'),
                ];
            } elseif (is_array($value)) {
                $out[$key] = $this->deflateForJson($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Restaura marcadores de fecha a instancias Carbon UTC.
     */
    private function inflateFromJson(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (count($value) === 1 && isset($value[self::DATETIME_MARKER]) && is_string($value[self::DATETIME_MARKER])) {
            return Carbon::parse($value[self::DATETIME_MARKER])->utc();
        }

        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = $this->inflateFromJson($item);
        }

        return $out;
    }
}
