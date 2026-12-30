<?php

declare(strict_types=1);

namespace App\Services\Audit;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Gestiona el identificador de correlación transversal (`correlation_id`)
 * usando Laravel Context para propagación automática hacia logs y colas de Horizon.
 */
class CorrelationContext
{
    public const CONTEXT_KEY = 'correlation_id';

    private const MAX_LENGTH = 128;

    /**
     * Obtiene el correlation_id activo en el contexto actual, o null si no existe.
     */
    public function current(): ?string
    {
        $value = Context::get(self::CONTEXT_KEY);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Establece un correlation_id en el contexto actual (propagable a logs y jobs).
     */
    public function set(string $correlationId): string
    {
        $sanitized = $this->sanitizeIncoming($correlationId) ?? $this->generate();
        Context::add(self::CONTEXT_KEY, $sanitized);

        return $sanitized;
    }

    /**
     * Retorna el correlation_id activo o genera y registra uno nuevo.
     */
    public function ensure(?string $incoming = null): string
    {
        $sanitized = $this->sanitizeIncoming($incoming);
        if ($sanitized !== null) {
            Context::add(self::CONTEXT_KEY, $sanitized);

            return $sanitized;
        }

        $existing = $this->current();
        if ($existing !== null) {
            return $existing;
        }

        $generated = $this->generate();
        Context::add(self::CONTEXT_KEY, $generated);

        return $generated;
    }

    /**
     * Genera un identificador determinísticamente único y legible.
     */
    public function generate(): string
    {
        return 'req-' . now()->utc()->format('Ymd') . '-' . Str::uuid()->toString();
    }

    /**
     * Limpia el correlation_id del contexto actual.
     */
    public function clear(): void
    {
        Context::forget(self::CONTEXT_KEY);
    }

    /**
     * Cabecera HTTP estándar para propagación entrante/saliente.
     */
    public function headerName(): string
    {
        $raw = config('audit.correlation.header', 'X-Correlation-Id');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : 'X-Correlation-Id';
    }

    /**
     * Cabeceras listas para propagar en peticiones HTTP salientes / webhooks / IPC.
     *
     * @return array<string, string>
     */
    public function outgoingHeaders(): array
    {
        return [
            $this->headerName() => $this->ensure(),
        ];
    }

    /**
     * Sanitiza un correlation_id entrante evitando header injection o log forging.
     */
    public function sanitizeIncoming(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_LENGTH) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9._\-:]+$/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }
}
