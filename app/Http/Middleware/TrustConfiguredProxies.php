<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Security\HttpRequestTrustConfiguration;
use Illuminate\Http\Middleware\TrustProxies;

/**
 * Apply deployment-owned proxy ranges only after Laravel configuration is available.
 */
class TrustConfiguredProxies extends TrustProxies
{
    public function __construct(
        private readonly HttpRequestTrustConfiguration $requestTrust,
    ) {}

    /**
     * Resolve validated IP/CIDR entries for the immediate CDN or load balancer.
     *
     * @return list<string>
     */
    protected function proxies(): array
    {
        return $this->requestTrust->trustedProxies();
    }

    /**
     * Resolve the explicitly selected forwarded-header convention.
     */
    protected function headers(): int
    {
        return $this->requestTrust->trustedProxyHeaders();
    }
}
