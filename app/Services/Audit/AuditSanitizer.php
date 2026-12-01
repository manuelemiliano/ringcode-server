<?php

declare(strict_types=1);

namespace App\Services\Audit;

class AuditSanitizer
{
    public const REDACTED_PLACEHOLDER = '[REDACTED]';

    private const MAX_DEPTH_PLACEHOLDER = '[MAX_DEPTH_TRUNCATED]';

    /**
     * Claves que implican secretos o tokens cuando aparecen en payloads o query strings.
     *
     * @var list<string>
     */
    private const DEFAULT_SECRET_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        '_token',
        '_method',
        'secret',
        'client_secret',
        'api_secret',
        'private_key',
        'passphrase',
        'cvv',
        'cvc',
        'pin',
    ];

    /**
     * Claves heurísticas de tokens/credenciales que deben redactarse por completo si sobreviven al filtrado.
     *
     * @var list<string>
     */
    private const TOKEN_FIELD_KEYS = [
        'token',
        'access_token',
        'refresh_token',
        'id_token',
        'api_key',
        'apikey',
        'authorization',
        'proxy-authorization',
        'bearer',
        'jwt',
        'cookie',
        'set-cookie',
        'session_id',
        'x-api-key',
        'x-auth-token',
        'x-csrf-token',
        'x-xsrf-token',
        'x-sso-secret',
        'x-webhook-signature',
    ];

    /**
     * Claves heurísticas de teléfonos para enmascaramiento parcial (****1234).
     *
     * @var list<string>
     */
    private const PHONE_FIELD_KEYS = [
        'telefono',
        'telefono_movil',
        'telefono_fijo',
        'celular',
        'movil',
        'phone',
        'mobile',
        'whatsapp',
        'tel',
    ];

    /**
     * Patrón estricto para CURP mexicana (18 caracteres).
     */
    private const REGEX_CURP = '/\b[A-Z]{4}\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])[HM][A-Z]{5}[A-Z0-9]\d\b/iu';

    /**
     * Patrón estricto para RFC mexicano (persona moral 12 / persona física 13 caracteres).
     */
    private const REGEX_RFC = '/\b[A-ZÑ&]{3,4}\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])[A-Z0-9]{3}\b/iu';

    /**
     * Patrón de correo electrónico.
     */
    private const REGEX_EMAIL = '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/iu';

    /**
     * Patrón de encabezado/cadena Bearer token.
     */
    private const REGEX_BEARER = '/\bBearer\s+[A-Za-z0-9\-._~+\/]+=*/i';

    /**
     * Patrón de JWT de tres segmentos (header.payload.signature).
     */
    private const REGEX_JWT = '/\beyJ[A-Za-z0-9_\-]{6,}\.[A-Za-z0-9_\-]{6,}\.[A-Za-z0-9_\-]{6,}\b/';

    /**
     * Sanitiza un payload de entrada aplicando el modo de captura, allowlist, denylist
     * y redacción recursiva de PII y secretos.
     *
     * @param array<mixed, mixed> $payload
     */
    public function sanitizePayload(array $payload, ResolvedAuditPolicy $policy): SanitizationResult
    {
        if (! $policy->capturesPayload()) {
            return new SanitizationResult(data: [], redactedFields: [], excludedFields: []);
        }

        return $this->sanitizeStructure($payload, $policy, applyAllowlist: true);
    }

    /**
     * Sanitiza un snapshot de entidad (antes / después) omitiendo secretos y enmascarando PII.
     *
     * @param array<mixed, mixed> $snapshot
     */
    public function sanitizeSnapshot(array $snapshot, ResolvedAuditPolicy $policy): SanitizationResult
    {
        return $this->sanitizeStructure($snapshot, $policy, applyAllowlist: true);
    }

    /**
     * Sanitiza una URL completa: credenciales embebidas y parámetros de query string.
     *
     * @return array{url: string, redacted_fields: list<string>}
     */
    public function sanitizeUrl(string $url, ResolvedAuditPolicy $policy): array
    {
        if ($url === '' || ! str_contains($url, '?') && ! str_contains($url, '@')) {
            return ['url' => $url, 'redacted_fields' => []];
        }

        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return ['url' => $this->maskStringValue($url, 'url', false), 'redacted_fields' => []];
        }

        $redactedFields = [];

        // 1. Enmascarar credenciales user:pass@ en la URL si existieran
        if (isset($parsed['user']) || isset($parsed['pass'])) {
            $parsed['user'] = '***';
            if (isset($parsed['pass'])) {
                $parsed['pass'] = '***';
            }
            $redactedFields[] = 'url.credentials';
        }

        // 2. Sanitizar parámetros del query string
        if (isset($parsed['query']) && $parsed['query'] !== '') {
            $queryParams = [];
            parse_str($parsed['query'], $queryParams);

            $sanitizedQuery = $this->sanitizeStructure($queryParams, $policy, applyAllowlist: false);

            foreach ($sanitizedQuery->excludedFields as $field) {
                $redactedFields[] = 'query.' . $field;
            }
            foreach ($sanitizedQuery->redactedFields as $field) {
                $redactedFields[] = 'query.' . $field;
            }

            $parsed['query'] = http_build_query($sanitizedQuery->data, '', '&', PHP_QUERY_RFC3986);
        }

        return [
            'url' => $this->rebuildUrl($parsed),
            'redacted_fields' => array_values(array_unique($redactedFields)),
        ];
    }

    /**
     * Sanitiza cabeceras HTTP ocultando tokens de autenticación, cookies y secretos.
     *
     * @param array<string, mixed> $headers
     */
    public function sanitizeHeaders(array $headers, ResolvedAuditPolicy $policy): SanitizationResult
    {
        $sensitiveHeaders = $this->configuredLowerList('audit.sanitizer.sensitive_headers', self::TOKEN_FIELD_KEYS);
        $denylist = $this->buildEffectiveDenylist($policy);
        $maskedFields = $this->normalizeLowerList($policy->maskedFields);

        $clean = [];
        $redacted = [];

        foreach ($headers as $headerName => $headerValue) {
            $normalizedName = strtolower(trim($headerName));

            if (
                in_array($normalizedName, $sensitiveHeaders, true)
                || in_array($normalizedName, $denylist, true)
                || in_array($normalizedName, self::TOKEN_FIELD_KEYS, true)
            ) {
                $clean[$headerName] = self::REDACTED_PLACEHOLDER;
                $redacted[] = 'header.' . $normalizedName;

                continue;
            }

            $shouldMask = in_array($normalizedName, $maskedFields, true);

            if (is_array($headerValue)) {
                $cleanValues = [];
                foreach ($headerValue as $item) {
                    if (is_string($item)) {
                        $masked = $this->maskStringValue($item, $normalizedName, $shouldMask);
                        if ($masked !== $item) {
                            $redacted[] = 'header.' . $normalizedName;
                        }
                        $cleanValues[] = $masked;
                    } elseif (is_scalar($item) || $item === null) {
                        $cleanValues[] = $item;
                    }
                }
                $clean[$headerName] = $cleanValues;
            } elseif (is_string($headerValue)) {
                $masked = $this->maskStringValue($headerValue, $normalizedName, $shouldMask);
                if ($masked !== $headerValue) {
                    $redacted[] = 'header.' . $normalizedName;
                }
                $clean[$headerName] = $masked;
            } elseif (is_scalar($headerValue) || $headerValue === null) {
                $clean[$headerName] = $headerValue;
            }
        }

        return new SanitizationResult(
            data: $clean,
            redactedFields: array_values(array_unique($redacted)),
            excludedFields: [],
        );
    }

    /**
     * Ejecuta filtrado recursivo (allowlist + denylist) y redacción de PII.
     *
     * @param array<mixed, mixed> $data
     */
    private function sanitizeStructure(
        array $data,
        ResolvedAuditPolicy $policy,
        bool $applyAllowlist,
    ): SanitizationResult {
        $allowlist = $applyAllowlist ? $this->normalizeLowerList($policy->allowlist) : [];
        $denylist = $this->buildEffectiveDenylist($policy);
        $maskedFields = $this->normalizeLowerList($policy->maskedFields);
        $maxDepth = $this->maxDepth();

        $redactedFields = [];
        $excludedFields = [];

        $filtered = $allowlist !== []
            ? $this->applyAllowlistRecursive($data, $allowlist, '', $maxDepth, 0)
            : $data;

        $sanitized = $this->sanitizeRecursive(
            data: $filtered,
            denylist: $denylist,
            maskedFields: $maskedFields,
            prefix: '',
            depth: 0,
            maxDepth: $maxDepth,
            redactedFields: $redactedFields,
            excludedFields: $excludedFields,
        );

        /** @var array<string, mixed> $typedData */
        $typedData = $sanitized;

        return new SanitizationResult(
            data: $typedData,
            redactedFields: array_values(array_unique($redactedFields)),
            excludedFields: array_values(array_unique($excludedFields)),
        );
    }

    /**
     * Filtra recursivamente conservando solo rutas o claves autorizadas en la allowlist.
     *
     * @param array<mixed, mixed> $data
     * @param list<string> $allowlist
     * @return array<mixed, mixed>
     */
    private function applyAllowlistRecursive(
        array $data,
        array $allowlist,
        string $prefix,
        int $maxDepth,
        int $depth,
    ): array {
        if ($depth >= $maxDepth) {
            return [];
        }

        $result = [];

        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            $keyLower = strtolower($keyStr);
            $path = $prefix === '' ? $keyLower : "{$prefix}.{$keyLower}";

            // Si es lista indexada (ej. items.0), propagamos el wildcard '*' y el prefijo
            if (is_int($key)) {
                $wildcardPath = $prefix === '' ? '*' : "{$prefix}.*";
                if (is_array($value)) {
                    $nested = $this->applyAllowlistRecursive($value, $allowlist, $wildcardPath, $maxDepth, $depth + 1);
                    if ($nested !== []) {
                        $result[$key] = $nested;
                    }
                } elseif ($this->matchesAnyPattern($wildcardPath, $keyLower, $allowlist)) {
                    $result[$key] = $value;
                }

                continue;
            }

            if ($this->matchesAnyPattern($path, $this->extractLeafKey($keyLower), $allowlist)) {
                $result[$key] = $value;

                continue;
            }

            if (is_array($value) && $this->hasDescendantAllowlistMatch($path, $allowlist)) {
                $nested = $this->applyAllowlistRecursive($value, $allowlist, $path, $maxDepth, $depth + 1);
                if ($nested !== []) {
                    $result[$key] = $nested;
                }
            }
        }

        return $result;
    }

    /**
     * Aplica denylist y enmascaramiento profundo de manera recursiva.
     *
     * @param array<mixed, mixed> $data
     * @param list<string> $denylist
     * @param list<string> $maskedFields
     * @param list<string> $redactedFields
     * @param list<string> $excludedFields
     * @return array<mixed, mixed>
     */
    private function sanitizeRecursive(
        array $data,
        array $denylist,
        array $maskedFields,
        string $prefix,
        int $depth,
        int $maxDepth,
        array &$redactedFields,
        array &$excludedFields,
    ): array {
        if ($depth >= $maxDepth) {
            return ['_truncated' => self::MAX_DEPTH_PLACEHOLDER];
        }

        $result = [];

        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            $keyLower = strtolower($keyStr);
            $leafKeyLower = $this->extractLeafKey($keyLower);
            $path = $prefix === '' ? $keyLower : "{$prefix}.{$keyLower}";
            $displayPath = $prefix === '' ? $keyStr : "{$prefix}.{$keyStr}";

            // 1. Denylist siempre tiene precedencia (excluye la clave completa)
            if (! is_int($key) && $this->matchesAnyPattern($path, $leafKeyLower, $denylist)) {
                $excludedFields[] = $displayPath;
                $redactedFields[] = $displayPath;

                continue;
            }

            // 2. Claves de tokens/credenciales que deben redactarse por completo
            if (! is_int($key) && in_array($leafKeyLower, self::TOKEN_FIELD_KEYS, true)) {
                $result[$key] = self::REDACTED_PLACEHOLDER;
                $redactedFields[] = $displayPath;

                continue;
            }

            // 3. Arreglos anidados
            if (is_array($value)) {
                $nextPrefix = is_int($key)
                    ? ($prefix === '' ? '*' : "{$prefix}.*")
                    : $displayPath;

                $result[$key] = $this->sanitizeRecursive(
                    data: $value,
                    denylist: $denylist,
                    maskedFields: $maskedFields,
                    prefix: $nextPrefix,
                    depth: $depth + 1,
                    maxDepth: $maxDepth,
                    redactedFields: $redactedFields,
                    excludedFields: $excludedFields,
                );

                continue;
            }

            $explicitlyMasked = ! is_int($key) && $this->matchesAnyPattern($path, $leafKeyLower, $maskedFields);

            // 4. Cadenas: detectar JSON embebido o aplicar enmascaramiento de PII/patrones
            if (is_string($value)) {
                $decodedJson = $this->tryDecodeEmbeddedJson($value);
                if ($decodedJson !== null) {
                    $sanitizedJson = $this->sanitizeRecursive(
                        data: $decodedJson,
                        denylist: $denylist,
                        maskedFields: $maskedFields,
                        prefix: $displayPath,
                        depth: $depth + 1,
                        maxDepth: $maxDepth,
                        redactedFields: $redactedFields,
                        excludedFields: $excludedFields,
                    );

                    $encoded = json_encode($sanitizedJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $result[$key] = is_string($encoded) ? $encoded : self::REDACTED_PLACEHOLDER;

                    continue;
                }

                $maskedValue = $this->maskStringValue($value, $leafKeyLower, $explicitlyMasked);
                if ($maskedValue !== $value) {
                    $redactedFields[] = $displayPath;
                }
                $result[$key] = $maskedValue;

                continue;
            }

            // 5. Escalares numéricos/booleanos marcados explícitamente como PII
            if ($explicitlyMasked && $value !== null) {
                $stringified = is_scalar($value) ? (string) $value : '';
                $result[$key] = $this->maskGenericSecret($stringified, $leafKeyLower);
                $redactedFields[] = $displayPath;

                continue;
            }

            // 6. Otros valores escalares o nulos
            if (is_scalar($value) || $value === null) {
                $result[$key] = $value;

                continue;
            }

            // 7. Objetos no serializables directamente
            $result[$key] = is_object($value) ? ('[object:' . $value::class . ']') : '[unsupported]';
        }

        return $result;
    }

    /**
     * Aplica enmascaramiento semántico (correo, teléfono, CURP, RFC, Bearer/JWT o genérico).
     */
    private function maskStringValue(string $value, string $fieldKeyLower, bool $explicitlyMasked): string
    {
        if ($value === '') {
            return '';
        }

        // Siempre redactar Bearer tokens y JWTs en cualquier cadena
        $masked = preg_replace(self::REGEX_BEARER, 'Bearer ' . self::REDACTED_PLACEHOLDER, $value);
        $current = is_string($masked) ? $masked : $value;

        $maskedJwt = preg_replace(self::REGEX_JWT, '[REDACTED_JWT]', $current);
        $current = is_string($maskedJwt) ? $maskedJwt : $current;

        // Si el campo está explícitamente en masked_fields o es un campo de teléfono
        if ($explicitlyMasked || in_array($fieldKeyLower, self::PHONE_FIELD_KEYS, true)) {
            if ($this->looksLikeEmail($current)) {
                return $this->maskEmail($current);
            }

            if (in_array($fieldKeyLower, self::PHONE_FIELD_KEYS, true) || $this->looksLikePhone($current)) {
                return $this->maskPhone($current);
            }

            if (preg_match(self::REGEX_CURP, $current) === 1) {
                return $this->maskCurp($current);
            }

            if (preg_match(self::REGEX_RFC, $current) === 1) {
                return $this->maskRfc($current);
            }

            return $this->maskGenericSecret($current, $fieldKeyLower);
        }

        // Redacción automática por patrones embebidos (CURP, RFC, correos) en cualquier texto libre
        $afterCurp = preg_replace_callback(
            self::REGEX_CURP,
            fn (array $matches): string => $this->maskCurp($matches[0]),
            $current,
        );
        $current = is_string($afterCurp) ? $afterCurp : $current;

        $afterRfc = preg_replace_callback(
            self::REGEX_RFC,
            fn (array $matches): string => $this->maskRfc($matches[0]),
            $current,
        );
        $current = is_string($afterRfc) ? $afterRfc : $current;

        $afterEmail = preg_replace_callback(
            self::REGEX_EMAIL,
            fn (array $matches): string => $this->maskEmail($matches[0]),
            $current,
        );

        return is_string($afterEmail) ? $afterEmail : $current;
    }

    private function looksLikeEmail(string $value): bool
    {
        return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
    }

    private function looksLikePhone(string $value): bool
    {
        $digits = preg_replace('/\D+/', '', $value);

        return is_string($digits)
            && strlen($digits) >= 7
            && strlen($digits) <= 15
            && preg_match('/^[\d\s+\-().]+$/', trim($value)) === 1;
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);
        if (count($parts) !== 2) {
            return '***';
        }

        [$local, $domain] = $parts;
        $firstChar = mb_substr($local, 0, 1);

        return $firstChar . '***@' . $domain;
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! is_string($digits) || strlen($digits) <= 4) {
            return '****';
        }

        return '****' . substr($digits, -4);
    }

    private function maskCurp(string $curp): string
    {
        $trimmed = trim($curp);
        $length = mb_strlen($trimmed);

        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return mb_substr($trimmed, 0, 4) . str_repeat('*', $length - 6) . mb_substr($trimmed, -2);
    }

    private function maskRfc(string $rfc): string
    {
        $trimmed = trim($rfc);
        $length = mb_strlen($trimmed);

        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return mb_substr($trimmed, 0, 4) . str_repeat('*', $length - 6) . mb_substr($trimmed, -2);
    }

    private function maskGenericSecret(string $value, string $fieldKeyLower): string
    {
        if (in_array($fieldKeyLower, self::PHONE_FIELD_KEYS, true)) {
            return $this->maskPhone($value);
        }

        $trimmed = trim($value);
        $length = mb_strlen($trimmed);

        if ($length === 0) {
            return '';
        }

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return '****' . mb_substr($trimmed, -4);
    }

    /**
     * Intenta decodificar JSON embebido dentro de un campo string.
     *
     * @return array<mixed, mixed>|null
     */
    private function tryDecodeEmbeddedJson(string $value): ?array
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $first = $trimmed[0];
        $last = $trimmed[strlen($trimmed) - 1];

        $looksLikeJsonObject = ($first === '{' && $last === '}');
        $looksLikeJsonArray = ($first === '[' && $last === ']');

        if (! $looksLikeJsonObject && ! $looksLikeJsonArray) {
            return null;
        }

        $maxBytes = $this->maxJsonBytes();
        if (strlen($trimmed) > $maxBytes) {
            return null;
        }

        try {
            $decoded = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Extrae el segmento final de una clave potencialmente prefijada (ej. `eav.celular` -> `celular`).
     */
    private function extractLeafKey(string $keyLower): string
    {
        $lastDot = strrpos($keyLower, '.');

        return $lastDot === false ? $keyLower : substr($keyLower, $lastDot + 1);
    }

    /**
     * @param list<string> $patterns
     */
    private function matchesAnyPattern(string $path, string $keyLower, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern === $keyLower || $pattern === $path) {
                return true;
            }

            if (str_contains($pattern, '*')) {
                $regex = '/^' . str_replace('\*', '[^.]+', preg_quote($pattern, '/')) . '$/i';
                if (preg_match($regex, $path) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Verifica si existe alguna regla en allowlist bajo un prefijo dado (ej. `usuario.nombre` para prefijo `usuario`).
     *
     * @param list<string> $allowlist
     */
    private function hasDescendantAllowlistMatch(string $path, array $allowlist): bool
    {
        $prefix = $path . '.';

        foreach ($allowlist as $pattern) {
            if (str_starts_with($pattern, $prefix)) {
                return true;
            }

            if (str_contains($pattern, '*')) {
                $patternParts = explode('.', $pattern);
                $pathParts = explode('.', $path);
                if (count($patternParts) > count($pathParts)) {
                    $matchesPrefix = true;
                    foreach ($pathParts as $index => $segment) {
                        $patSegment = $patternParts[$index];
                        if ($patSegment !== '*' && $patSegment !== $segment) {
                            $matchesPrefix = false;

                            break;
                        }
                    }

                    if ($matchesPrefix) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Reconstruye una URL a partir de parse_url().
     *
     * @param array<string, int|string> $parts
     */
    private function rebuildUrl(array $parts): string
    {
        $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
        $user = isset($parts['user']) ? (string) $parts['user'] : '';
        $pass = isset($parts['pass']) ? ':' . $parts['pass'] : '';
        $auth = ($user !== '' || $pass !== '') ? "{$user}{$pass}@" : '';
        $host = isset($parts['host']) ? (string) $parts['host'] : '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        $query = (isset($parts['query']) && $parts['query'] !== '') ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return "{$scheme}{$auth}{$host}{$port}{$path}{$query}{$fragment}";
    }

    /**
     * Combina la denylist de la política con secretos obligatorios configurados.
     *
     * @return list<string>
     */
    private function buildEffectiveDenylist(ResolvedAuditPolicy $policy): array
    {
        $mandatory = $this->configuredLowerList('audit.sanitizer.mandatory_secrets', self::DEFAULT_SECRET_KEYS);
        $policyDeny = $this->normalizeLowerList($policy->denylist);

        return array_values(array_unique(array_merge($mandatory, $policyDeny)));
    }

    /**
     * @param list<string> $fallback
     * @return list<string>
     */
    private function configuredLowerList(string $configKey, array $fallback): array
    {
        $raw = config($configKey, $fallback);

        return $this->normalizeLowerList(ResolvedAuditPolicy::normalizeStringList($raw));
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function normalizeLowerList(array $values): array
    {
        $normalized = [];
        foreach ($values as $value) {
            $lower = strtolower(trim($value));
            if ($lower !== '') {
                $normalized[] = $lower;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function maxDepth(): int
    {
        $raw = config('audit.sanitizer.max_depth', 12);

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : 12;
    }

    private function maxJsonBytes(): int
    {
        $raw = config('audit.sanitizer.max_json_bytes', 65536);

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : 65536;
    }
}
