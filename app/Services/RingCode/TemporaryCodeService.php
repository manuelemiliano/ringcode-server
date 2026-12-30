<?php

declare(strict_types=1);

namespace App\Services\RingCode;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Gestiona códigos temporales y tokens efímeros con TTL en Redis/Cache:
 *  - Verificación de correo (6 dígitos, 15 min)
 *  - Recuperación de contraseña (6 dígitos, 15 min)
 *  - Invitación a timbre (8 dígitos, 15 min, un solo uso)
 *  - Visitor token de llamada pública (2 horas)
 */
class TemporaryCodeService
{
    public function issueEmailVerificationCode(string $email): string
    {
        $code = $this->generateNumericCode(6);
        $rawTtl = config('ringcode.ttl.email_verification_seconds', 900);
        $ttl = max(60, is_numeric($rawTtl) ? (int) $rawTtl : 900);

        Cache::put($this->emailVerificationKey($email), hash('sha256', $code), $ttl);

        return $code;
    }

    public function verifyEmailVerificationCode(string $email, string $code): bool
    {
        $key = $this->emailVerificationKey($email);
        $stored = Cache::get($key);

        if (! is_string($stored) || ! hash_equals($stored, hash('sha256', trim($code)))) {
            return false;
        }

        Cache::forget($key);

        return true;
    }

    public function issuePasswordResetCode(string $email): string
    {
        $code = $this->generateNumericCode(6);
        $rawTtl = config('ringcode.ttl.password_reset_seconds', 900);
        $ttl = max(60, is_numeric($rawTtl) ? (int) $rawTtl : 900);

        Cache::put($this->passwordResetKey($email), hash('sha256', $code), $ttl);

        return $code;
    }

    public function verifyPasswordResetCode(string $email, string $code): bool
    {
        $key = $this->passwordResetKey($email);
        $stored = Cache::get($key);

        if (! is_string($stored) || ! hash_equals($stored, hash('sha256', trim($code)))) {
            return false;
        }

        Cache::forget($key);

        return true;
    }

    /**
     * @return array{code: string, expires_at: CarbonImmutable}
     */
    public function issueDoorbellInviteCode(int $doorbellId, int $inviterId): array
    {
        $rawTtl = config('ringcode.ttl.invite_code_seconds', 900);
        $ttl = max(60, is_numeric($rawTtl) ? (int) $rawTtl : 900);
        $expiresAt = CarbonImmutable::now()->addSeconds($ttl);

        $code = '';
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = $this->generateNumericCode(8);
            $key = $this->inviteCodeKey($candidate);

            if (Cache::add($key, [
                'doorbell_id' => $doorbellId,
                'inviter_id' => $inviterId,
                'expires_at' => $expiresAt->toIso8601String(),
            ], $ttl)) {
                $code = $candidate;
                break;
            }
        }

        if ($code === '') {
            throw new \RuntimeException('No se pudo generar un código de invitación único.');
        }

        return [
            'code' => $code,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Consume atómicamente un código de invitación de 8 dígitos (un solo uso).
     *
     * @return array{doorbell_id: int, inviter_id: int, expires_at: string}|null
     */
    public function consumeDoorbellInviteCode(string $code): ?array
    {
        $normalized = trim($code);
        if ($normalized === '') {
            return null;
        }

        $key = $this->inviteCodeKey($normalized);
        $lock = Cache::lock("ringcode:lock:invite:{$normalized}", 5);

        if (! $lock->get()) {
            return null;
        }

        try {
            $payload = Cache::pull($key);
        } finally {
            $lock->release();
        }

        if (! is_array($payload) || ! isset($payload['doorbell_id'], $payload['inviter_id'])) {
            return null;
        }

        $doorbellId = is_numeric($payload['doorbell_id']) ? (int) $payload['doorbell_id'] : 0;
        $inviterId = is_numeric($payload['inviter_id']) ? (int) $payload['inviter_id'] : 0;
        $expiresAt = is_string($payload['expires_at'] ?? null) ? $payload['expires_at'] : '';

        if ($doorbellId <= 0 || $inviterId <= 0) {
            return null;
        }

        return [
            'doorbell_id' => $doorbellId,
            'inviter_id' => $inviterId,
            'expires_at' => $expiresAt,
        ];
    }

    public function issueVisitorToken(string $callUuid): string
    {
        $token = Str::random(64);
        $rawTtl = config('ringcode.ttl.visitor_token_seconds', 7200);
        $ttl = max(300, is_numeric($rawTtl) ? (int) $rawTtl : 7200);

        Cache::put($this->visitorTokenKey($callUuid), hash('sha256', $token), $ttl);

        return $token;
    }

    public function validateVisitorToken(string $callUuid, ?string $token): bool
    {
        if ($token === null || trim($token) === '') {
            return false;
        }

        $stored = Cache::get($this->visitorTokenKey($callUuid));

        return is_string($stored) && hash_equals($stored, hash('sha256', trim($token)));
    }

    public function revokeVisitorToken(string $callUuid): void
    {
        Cache::forget($this->visitorTokenKey($callUuid));
    }

    private function generateNumericCode(int $digits): string
    {
        $max = (10 ** $digits) - 1;

        return str_pad((string) random_int(0, $max), $digits, '0', STR_PAD_LEFT);
    }

    private function normalizeEmail(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    private function emailVerificationKey(string $email): string
    {
        return 'ringcode:verify_email:'.$this->normalizeEmail($email);
    }

    private function passwordResetKey(string $email): string
    {
        return 'ringcode:reset_password:'.$this->normalizeEmail($email);
    }

    private function inviteCodeKey(string $code): string
    {
        return 'ringcode:invite_code:'.$code;
    }

    private function visitorTokenKey(string $callUuid): string
    {
        return 'ringcode:visitor_token:'.$callUuid;
    }
}
