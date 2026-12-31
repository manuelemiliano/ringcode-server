<?php

declare(strict_types=1);

namespace RingCode\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RingCodeSecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $rawPrefix = config('ringcode.public_qr_prefix', 'q');
        $qrPrefix = trim(is_string($rawPrefix) ? $rawPrefix : 'q', '/');
        if ($qrPrefix === '') {
            $qrPrefix = 'q';
        }

        if ($request->is($qrPrefix.'/*')) {
            $response->headers->set('Permissions-Policy', 'geolocation=(self), microphone=(self), camera=(self)');
        }

        if (! (bool) config('ringcode.security.hsts_enabled', true)) {
            $response->headers->remove('Strict-Transport-Security');
        }

        return $response;
    }
}
