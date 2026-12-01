<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Calcula el diff estructurado (`antes`, `despues`, `campos_modificados`) exclusivamente
 * en segundo plano dentro del worker `ProcessAuditLog` de Horizon.
 */
class AuditDiffCalculator
{
    /**
     * Procesa los cambios crudos capturados en memoria (`raw_changes`) y/o snapshots manuales
     * (`antes` / `despues`), aplicando filtrado y redacción de PII según la política efectiva.
     *
     * @param list<array<string, mixed>> $rawChanges
     * @param array<string, mixed>|null $manualBefore
     * @param array<string, mixed>|null $manualAfter
     */
    public function calculate(
        array $rawChanges,
        ?array $manualBefore,
        ?array $manualAfter,
        ResolvedAuditPolicy $policy,
        AuditSanitizer $sanitizer,
    ): AuditDiffResult {
        $mergedBefore = [];
        $mergedAfter = [];
        $entidades = [];

        if ($rawChanges !== []) {
            $grouped = $this->groupAndCollapseChanges($rawChanges);
            $multipleEntities = count($grouped) > 1;

            foreach ($grouped as $group) {
                $entidades[] = [
                    'tipo' => $group['entity'],
                    'id' => $group['entity_id'],
                    'evento' => $group['event'],
                ];

                $prefix = $multipleEntities
                    ? $this->buildEntityPrefix($group['entity'], $group['entity_id'])
                    : '';

                $allKeys = array_values(array_unique(array_merge(
                    array_keys($group['before']),
                    array_keys($group['after']),
                )));

                foreach ($allKeys as $attr) {
                    $hasBefore = array_key_exists($attr, $group['before']);
                    $hasAfter = array_key_exists($attr, $group['after']);

                    $beforeVal = $hasBefore ? $group['before'][$attr] : null;
                    $afterVal = $hasAfter ? $group['after'][$attr] : null;

                    if ($hasBefore && $hasAfter && $this->valuesAreEquivalent($beforeVal, $afterVal)) {
                        continue;
                    }

                    $targetKey = $prefix === '' ? $attr : "{$prefix}.{$attr}";

                    if ($hasBefore) {
                        $mergedBefore[$targetKey] = $beforeVal;
                    }
                    if ($hasAfter) {
                        $mergedAfter[$targetKey] = $afterVal;
                    }
                }
            }
        }

        // Fusionar snapshots manuales si se proveyeron explícitamente en el evento de dominio
        if ($manualBefore !== null || $manualAfter !== null) {
            $beforeSrc = $manualBefore ?? [];
            $afterSrc = $manualAfter ?? [];
            $manualKeys = array_values(array_unique(array_merge(
                array_keys($beforeSrc),
                array_keys($afterSrc),
            )));

            foreach ($manualKeys as $key) {
                $hasBefore = array_key_exists($key, $beforeSrc);
                $hasAfter = array_key_exists($key, $afterSrc);

                $beforeVal = $hasBefore ? $beforeSrc[$key] : null;
                $afterVal = $hasAfter ? $afterSrc[$key] : null;

                if ($hasBefore && $hasAfter && $this->valuesAreEquivalent($beforeVal, $afterVal)) {
                    continue;
                }

                if ($hasBefore) {
                    $mergedBefore[$key] = $beforeVal;
                }
                if ($hasAfter) {
                    $mergedAfter[$key] = $afterVal;
                }
            }
        }

        if ($mergedBefore === [] && $mergedAfter === []) {
            return new AuditDiffResult(entidades: $entidades);
        }

        $sanitizedBefore = $sanitizer->sanitizeSnapshot($mergedBefore, $policy);
        $sanitizedAfter = $sanitizer->sanitizeSnapshot($mergedAfter, $policy);

        $beforeData = $sanitizedBefore->data;
        $afterData = $sanitizedAfter->data;

        $modifiedFields = array_values(array_unique(array_merge(
            array_keys($beforeData),
            array_keys($afterData),
        )));

        // Eliminar campos que tras sanitización/exclusión no estén presentes en ninguno de los dos lados
        $finalBefore = [];
        $finalAfter = [];
        $finalModified = [];

        foreach ($modifiedFields as $field) {
            $inBefore = array_key_exists($field, $beforeData);
            $inAfter = array_key_exists($field, $afterData);

            if ($inBefore && $inAfter && $this->valuesAreEquivalent($beforeData[$field], $afterData[$field])) {
                // Si ambos quedaron idénticos tras enmascaramiento (p. ej. cambio en dígitos enmascarados),
                // aún conservamos el campo si existía diferencia real antes de enmascarar.
                $rawBeforeVal = $mergedBefore[$field] ?? null;
                $rawAfterVal = $mergedAfter[$field] ?? null;
                if ($this->valuesAreEquivalent($rawBeforeVal, $rawAfterVal)) {
                    continue;
                }
            }

            if ($inBefore) {
                $finalBefore[$field] = $beforeData[$field];
            }
            if ($inAfter) {
                $finalAfter[$field] = $afterData[$field];
            }
            $finalModified[] = $field;
        }

        $redactedFields = array_values(array_unique(array_merge(
            $sanitizedBefore->redactedFields,
            $sanitizedAfter->redactedFields,
        )));

        return new AuditDiffResult(
            antes: $finalBefore,
            despues: $finalAfter,
            camposModificados: $finalModified,
            redactedFields: $redactedFields,
            entidades: $entidades,
        );
    }

    /**
     * Agrupa múltiples saves sobre la misma entidad durante una misma petición,
     * preservando el primer `before` y el último `after` por atributo.
     *
     * @param list<array<string, mixed>> $rawChanges
     * @return list<array{
     *     entity: string,
     *     entity_id: int|string|null,
     *     event: string,
     *     before: array<string, mixed>,
     *     after: array<string, mixed>
     * }>
     */
    private function groupAndCollapseChanges(array $rawChanges): array
    {
        /** @var array<string, array{entity: string, entity_id: int|string|null, event: string, before: array<string, mixed>, after: array<string, mixed>}> $groups */
        $groups = [];

        foreach ($rawChanges as $entry) {
            $entity = is_string($entry['entity'] ?? null) && $entry['entity'] !== ''
                ? $entry['entity']
                : 'Entity';

            $rawId = $entry['entity_id'] ?? null;
            $entityId = (is_int($rawId) || is_string($rawId)) ? $rawId : null;

            $event = is_string($entry['event'] ?? null) && $entry['event'] !== ''
                ? $entry['event']
                : 'updated';

            $before = is_array($entry['before'] ?? null) ? $entry['before'] : [];
            $after = is_array($entry['after'] ?? null) ? $entry['after'] : [];

            $groupKey = $entity . ':' . ($entityId !== null ? (string) $entityId : spl_object_id((object) []));

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'entity' => $entity,
                    'entity_id' => $entityId,
                    'event' => $event,
                    'before' => [],
                    'after' => [],
                ];
            } else {
                // Si primero fue 'created' y luego 'updated', conservamos 'created'; si termina en 'deleted', actualizamos
                if ($event === 'deleted') {
                    $groups[$groupKey]['event'] = 'deleted';
                }
            }

            foreach ($before as $attr => $val) {
                $attrKey = (string) $attr;
                // Solo guardamos el primer valor original (antes de la primera mutación)
                if (! array_key_exists($attrKey, $groups[$groupKey]['before']) && ! array_key_exists($attrKey, $groups[$groupKey]['after'])) {
                    $groups[$groupKey]['before'][$attrKey] = $val;
                }
            }

            foreach ($after as $attr => $val) {
                $attrKey = (string) $attr;
                $groups[$groupKey]['after'][$attrKey] = $val;
            }
        }

        return array_values($groups);
    }

    private function buildEntityPrefix(string $entity, int|string|null $entityId): string
    {
        $slug = strtolower($entity);

        return $entityId !== null ? "{$slug}#{$entityId}" : $slug;
    }

    /**
     * Compara equivalencia semántica evitando falsos diffs por diferencias de tipo entre int/string numérico.
     */
    private function valuesAreEquivalent(mixed $before, mixed $after): bool
    {
        if ($before === $after) {
            return true;
        }

        if ($before === null || $after === null) {
            return false;
        }

        if (is_bool($before) || is_bool($after)) {
            return (bool) $before === (bool) $after
                && (is_bool($before) || in_array($before, [0, 1, '0', '1'], true))
                && (is_bool($after) || in_array($after, [0, 1, '0', '1'], true));
        }

        if (is_numeric($before) && is_numeric($after)) {
            return (string) $before === (string) $after;
        }

        return false;
    }
}
