<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Colector ligero en memoria (request-scoped) de cambios de modelos Eloquent y EAV.
 *
 * Solo acumula snapshots cuando está activo (`start()`), manteniendo overhead cero
 * en rutas que no requieren `diff_antes_despues` ni `full_sanitized`.
 */
class AuditChangeCollector
{
    private bool $recording = false;

    private bool $paused = false;

    /**
     * @var list<array{
     *     entity: string,
     *     entity_id: int|string|null,
     *     event: string,
     *     before: array<string, mixed>,
     *     after: array<string, mixed>
     * }>
     */
    private array $changes = [];

    /**
     * Inicia la grabación de cambios limpiando cualquier estado previo.
     */
    public function start(): void
    {
        $this->changes = [];
        $this->paused = false;
        $this->recording = true;
    }

    /**
     * Indica si el colector está activamente capturando cambios en este instante.
     */
    public function isRecording(): bool
    {
        return $this->recording && ! $this->paused;
    }

    /**
     * Registra un cambio crudo (before/after) de una entidad Eloquent o EAV en memoria.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public function record(
        string $entity,
        int|string|null $entityId,
        string $event,
        array $before,
        array $after,
    ): void {
        if (! $this->isRecording()) {
            return;
        }

        if ($before === [] && $after === []) {
            return;
        }

        $this->changes[] = [
            'entity' => $entity,
            'entity_id' => $entityId,
            'event' => $event,
            'before' => $before,
            'after' => $after,
        ];
    }

    /**
     * Atajo para registrar el cambio de un atributo puntual (p. ej. EAV o relaciones pivote).
     */
    public function recordAttributeChange(
        string $entity,
        int|string|null $entityId,
        string $attribute,
        mixed $before,
        mixed $after,
        string $event = 'updated',
    ): void {
        if (! $this->isRecording()) {
            return;
        }

        $this->record(
            entity: $entity,
            entityId: $entityId,
            event: $event,
            before: [$attribute => $before],
            after: [$attribute => $after],
        );
    }

    /**
     * Ejecuta un callback pausando temporalmente la captura (evita duplicados en versionado EAV).
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public function withoutRecording(\Closure $callback): mixed
    {
        $wasPaused = $this->paused;
        $this->paused = true;

        try {
            return $callback();
        } finally {
            $this->paused = $wasPaused;
        }
    }

    /**
     * Ejecuta un callback grabando todos los cambios producidos en su interior (útil para Jobs/CLI).
     *
     * @template T
     * @param \Closure(): T $callback
     * @return array{
     *     result: T,
     *     changes: list<array{
     *         entity: string,
     *         entity_id: int|string|null,
     *         event: string,
     *         before: array<string, mixed>,
     *         after: array<string, mixed>
     *     }>
     * }
     */
    public function recordDuring(\Closure $callback): array
    {
        $this->start();

        try {
            $result = $callback();
            $changes = $this->flushAndStop();

            return [
                'result' => $result,
                'changes' => $changes,
            ];
        } catch (\Throwable $e) {
            $this->reset();

            throw $e;
        }
    }

    /**
     * Devuelve los cambios capturados y detiene/limpia el estado interno.
     *
     * @return list<array{
     *     entity: string,
     *     entity_id: int|string|null,
     *     event: string,
     *     before: array<string, mixed>,
     *     after: array<string, mixed>
     * }>
     */
    public function flushAndStop(): array
    {
        $captured = $this->changes;
        $this->reset();

        return $captured;
    }

    /**
     * Limpia el buffer y detiene la captura (seguro para bloques finally / Octane / Horizon).
     */
    public function reset(): void
    {
        $this->changes = [];
        $this->recording = false;
        $this->paused = false;
    }
}
