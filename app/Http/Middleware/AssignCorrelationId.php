<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Correlation\CorrelationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignCorrelationId
{
    public function __construct(
        private readonly CorrelationContext $correlationContext,
    ) {}

    /**
     * Makes a validated correlation ID available during the HTTP request and echoes it on the response.
     *
     * The context is cleared in a finally block so a long-running PHP process cannot leak the
     * previous request identifier into later work.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $this->resolveCorrelationId($request);

        $this->correlationContext->setCorrelationId($correlationId);
        $request->attributes->set('correlationId', $correlationId);

        try {
            $response = $next($request);
            $response->headers->set('X-Correlation-Id', $correlationId);

            return $response;
        } finally {
            $this->correlationContext->clear();
        }
    }

    /**
     * Reuses a trusted inbound header when possible and falls back to a new application-generated ULID.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resolveCorrelationId(Request $request): string
    {
        $headerCorrelationId = $request->headers->get('X-Correlation-Id');

        if (is_string($headerCorrelationId) && $this->isValidCorrelationId($headerCorrelationId)) {
            return $headerCorrelationId;
        }

        return (string) Str::ulid();
    }

    /**
     * Allows compact log-safe identifiers while rejecting empty, oversized, or path-like header values.
     */
    private function isValidCorrelationId(string $correlationId): bool
    {
        return preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $correlationId) === 1;
    }
}
