<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Audit\CorrelationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inyecta y propaga `correlation_id` desde el ingreso de cada petición HTTP
 * hacia atributos del request, Laravel Context (logs y jobs en colas) y encabezados de respuesta.
 */
class CorrelationIdMiddleware
{
    public function __construct(
        private readonly CorrelationContext $correlationContext,
    ) {}

    /**
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $headerName = $this->correlationContext->headerName();
        $incoming = $request->header($headerName) ?? $request->header('X-Request-Id');

        $correlationId = $this->correlationContext->ensure(is_string($incoming) ? $incoming : null);
        $request->attributes->set(CorrelationContext::CONTEXT_KEY, $correlationId);

        $response = $next($request);
        $response->headers->set($headerName, $correlationId);

        return $response;
    }
}
