<?php

declare(strict_types=1);

namespace App\Traits;

use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\ResolvedAuditPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Trait ligero para capturar cambios Antes/Después en memoria (`getOriginal()` vs `getDirty()`)
 * sin disparar consultas SQL adicionales ni N+1.
 *
 * El cálculo final de `diff` y la redacción de PII ocurren exclusivamente en el worker
 * `ProcessAuditLog` de Horizon.
 */
trait TracksAuditChanges
{
    /**
     * Snapshot temporal previo al commit SQL (evita falsos positivos si falla la transacción/UPDATE).
     *
     * @var array{before: array<string, mixed>, after: array<string, mixed>}|null
     */
    protected ?array $pendingAuditUpdateSnapshot = null;

    /**
     * Snapshot temporal previo a eliminación SQL.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $pendingAuditDeleteSnapshot = null;

    /**
     * Bandera para evitar emitir un evento `updated` redundante durante `SoftDeletes::restore()`.
     */
    protected bool $isAuditRestoring = false;

    /**
     * Valor original de deleted_at antes de restaurar.
     */
    protected mixed $pendingAuditRestoreDeletedAt = null;

    /**
     * Registra listeners Eloquent de ciclo de vida del modelo.
     */
    public static function bootTracksAuditChanges(): void
    {
        static::created(static function (Model $model): void {
            /** @var self&Model $model */
            $collector = app(AuditChangeCollector::class);
            if (! $collector->isRecording()) {
                return;
            }

            $after = $model->filterAuditableAttributes($model->getAttributes());
            if ($after === []) {
                return;
            }

            $collector->record(
                entity: $model->auditEntityName(),
                entityId: $model->resolveAuditEntityId(),
                event: 'created',
                before: [],
                after: $after,
            );
        });

        static::updating(static function (Model $model): void {
            /** @var self&Model $model */
            $model->pendingAuditUpdateSnapshot = null;

            if ($model->isAuditRestoring) {
                return;
            }

            $collector = app(AuditChangeCollector::class);
            if (! $collector->isRecording()) {
                return;
            }

            $dirty = $model->getDirty();
            if ($dirty === []) {
                return;
            }

            $excluded = $model->resolveAuditExcludedAttributes();
            $before = [];
            $after = [];

            foreach ($dirty as $attribute => $newValue) {
                if (in_array(strtolower($attribute), $excluded, true)) {
                    continue;
                }

                $before[$attribute] = $model->normalizeAuditSnapshotValue($model->getRawOriginal($attribute));
                $after[$attribute] = $model->normalizeAuditSnapshotValue($newValue);
            }

            if ($before !== [] || $after !== []) {
                $model->pendingAuditUpdateSnapshot = [
                    'before' => $before,
                    'after' => $after,
                ];
            }
        });

        static::updated(static function (Model $model): void {
            /** @var self&Model $model */
            $pending = $model->pendingAuditUpdateSnapshot;
            $model->pendingAuditUpdateSnapshot = null;

            if ($pending === null) {
                return;
            }

            $collector = app(AuditChangeCollector::class);
            if (! $collector->isRecording()) {
                return;
            }

            $collector->record(
                entity: $model->auditEntityName(),
                entityId: $model->resolveAuditEntityId(),
                event: 'updated',
                before: $pending['before'],
                after: $pending['after'],
            );
        });

        static::deleting(static function (Model $model): void {
            /** @var self&Model $model */
            $model->pendingAuditDeleteSnapshot = null;

            $collector = app(AuditChangeCollector::class);
            if (! $collector->isRecording()) {
                return;
            }

            /** @var array<string, mixed> $original */
            $original = $model->getRawOriginal();
            $model->pendingAuditDeleteSnapshot = $model->filterAuditableAttributes($original);
        });

        static::deleted(static function (Model $model): void {
            /** @var self&Model $model */
            $pending = $model->pendingAuditDeleteSnapshot;
            $model->pendingAuditDeleteSnapshot = null;

            if ($pending === null || $pending === []) {
                return;
            }

            $collector = app(AuditChangeCollector::class);
            if (! $collector->isRecording()) {
                return;
            }

            $collector->record(
                entity: $model->auditEntityName(),
                entityId: $model->resolveAuditEntityId(),
                event: 'deleted',
                before: $pending,
                after: [],
            );
        });

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('restoring', static function (Model $model): void {
                /** @var self&Model $model */
                $model->isAuditRestoring = true;
                $model->pendingAuditRestoreDeletedAt = $model->normalizeAuditSnapshotValue($model->getRawOriginal('deleted_at'));
            });

            static::registerModelEvent('restored', static function (Model $model): void {
                /** @var self&Model $model */
                $previousDeletedAt = $model->pendingAuditRestoreDeletedAt;
                $model->isAuditRestoring = false;
                $model->pendingAuditRestoreDeletedAt = null;

                $collector = app(AuditChangeCollector::class);
                if (! $collector->isRecording()) {
                    return;
                }

                $collector->record(
                    entity: $model->auditEntityName(),
                    entityId: $model->resolveAuditEntityId(),
                    event: 'restored',
                    before: ['deleted_at' => $previousDeletedAt],
                    after: ['deleted_at' => null],
                );
            });
        }
    }

    /**
     * Nombre lógico de la entidad para agrupar cambios en el diff.
     */
    public function auditEntityName(): string
    {
        return class_basename($this);
    }

    /**
     * Atributos adicionales que el modelo concreto desea excluir de la captura Antes/Después.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return [];
    }

    /**
     * @return int|string|null
     */
    protected function resolveAuditEntityId(): int|string|null
    {
        $key = $this->getKey();

        return (is_int($key) || is_string($key)) ? $key : null;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected function filterAuditableAttributes(array $attributes): array
    {
        $excluded = $this->resolveAuditExcludedAttributes();
        $filtered = [];

        foreach ($attributes as $attribute => $value) {
            if (in_array(strtolower($attribute), $excluded, true)) {
                continue;
            }

            $filtered[$attribute] = $this->normalizeAuditSnapshotValue($value);
        }

        return $filtered;
    }

    /**
     * Combina atributos ignorados globales, secretos excluidos y exclusiones propias del modelo.
     *
     * @return list<string>
     */
    protected function resolveAuditExcludedAttributes(): array
    {
        $ignored = ResolvedAuditPolicy::normalizeStringList(config('audit.diff.ignored_attributes', [
            'updated_at',
            'created_at',
            'remember_token',
        ]));
        $secrets = ResolvedAuditPolicy::normalizeStringList(config('audit.diff.excluded_secrets', [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'access_token',
            'refresh_token',
        ]));

        $combined = array_merge($ignored, $secrets, $this->auditExcludedAttributes());

        return array_values(array_unique(array_map(
            static fn (string $attr): string => strtolower($attr),
            $combined,
        )));
    }

    /**
     * Normaliza valores en memoria para serialización limpia y ligera hacia Redis.
     */
    protected function normalizeAuditSnapshotValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }

        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $k => $v) {
                $normalized[$k] = $this->normalizeAuditSnapshotValue($v);
            }

            return $normalized;
        }

        if (is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        return '[non-scalar]';
    }
}
