<?php

declare(strict_types=1);

namespace App\Services\RingCode;

/**
 * Genera credenciales efímeras compatibles con Coturn REST API (static-auth-secret)
 * para negociación WebRTC (STUN/TURN).
 */
class IceServerService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function generateIceServers(string $identifier = 'ringcode'): array
    {
        $servers = [];

        /** @var mixed $stunUrls */
        $stunUrls = config('ringcode.turn.stun_urls', []);
        if (is_array($stunUrls)) {
            $cleanStun = array_values(array_filter($stunUrls, static fn (mixed $u): bool => is_string($u) && trim($u) !== ''));
            if ($cleanStun !== []) {
                $servers[] = [
                    'urls' => $cleanStun,
                ];
            }
        }

        /** @var mixed $turnUrls */
        $turnUrls = config('ringcode.turn.turn_urls', []);
        $secret = config('ringcode.turn.static_auth_secret', '');

        if (is_array($turnUrls) && is_string($secret) && trim($secret) !== '') {
            $cleanTurn = array_values(array_filter($turnUrls, static fn (mixed $u): bool => is_string($u) && trim($u) !== ''));

            if ($cleanTurn !== []) {
                $rawTtl = config('ringcode.turn.ttl_seconds', 3600);
                $ttl = max(60, is_numeric($rawTtl) ? (int) $rawTtl : 3600);
                $expiry = time() + $ttl;
                $safeId = preg_replace('/[^a-zA-Z0-9_\-.]/', '', $identifier) ?: 'ringcode';
                $username = "{$expiry}:{$safeId}";
                $credential = base64_encode(hash_hmac('sha1', $username, $secret, true));

                $servers[] = [
                    'urls' => $cleanTurn,
                    'username' => $username,
                    'credential' => $credential,
                ];
            }
        }

        return $servers;
    }
}
